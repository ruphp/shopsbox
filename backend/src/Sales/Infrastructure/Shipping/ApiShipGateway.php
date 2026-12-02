<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Shipping;

use App\Sales\Application\Contracts\ShippingGateway;
use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use InvalidArgumentException;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final readonly class ApiShipGateway implements ShippingGateway
{
    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    public function demoCredentials(): ShippingCredentials
    {
        $data = $this->request(ShippingMode::Test, 'POST', 'login', null, ['json' => ['login' => 'test', 'password' => 'test']]);
        $token = $data['accessToken'] ?? null;
        if (!is_string($token)) {
            throw $this->invalidResponse();
        }

        return new ShippingCredentials(ShippingMode::Test, $token);
    }

    public function connections(ShippingCredentials $credentials): array
    {
        $rows = $this->request($credentials->mode, 'GET', 'connections', $credentials->token(), ['query' => ['limit' => 100, 'offset' => 0]])['rows'] ?? null;
        if (!is_array($rows)) {
            throw $this->invalidResponse();
        }
        $connections = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !$this->provider($row['providerKey'] ?? null) || !preg_match('/^\d{1,18}$/D', (string) ($row['id'] ?? ''))) {
                continue;
            }
            $connections[] = ['id' => (string) $row['id'], 'provider' => $row['providerKey']];
        }

        return $connections;
    }

    public function calculate(ShippingCredentials $credentials, ShippingRateRequest $request): array
    {
        $payload = [
            'from' => ['countryCode' => 'RU', 'addressString' => $request->fromAddress],
            'to' => ['countryCode' => 'RU', 'addressString' => $request->toAddress],
            'weight' => $request->weightGrams, 'length' => $request->lengthCm,
            'width' => $request->widthCm, 'height' => $request->heightCm,
            'assessedCost' => $request->assessedCostMinor / 100, 'codCost' => 0,
            'includeFees' => true, 'timeout' => 10000,
        ];
        if ($request->places !== []) {
            unset($payload['weight'], $payload['length'], $payload['width'], $payload['height']);
            $payload['places'] = $request->places;
        }
        if ($request->deliveryType !== null) {
            $payload['deliveryTypes'] = [$request->deliveryType];
            $payload['pickupTypes'] = [1];
        }
        if ($request->pointOutId !== null) {
            $payload['pointOutId'] = (int) $request->pointOutId;
        }
        if ($request->providerKey !== null) {
            $payload['providerKeys'] = [$request->providerKey];
        }
        $data = $this->request($credentials->mode, 'POST', 'calculator', $credentials->token(), ['json' => $payload]);
        $rates = [];
        foreach (['deliveryToDoor' => 'До двери', 'deliveryToPoint' => 'В пункт выдачи'] as $group => $label) {
            $groupRows = $data[$group] ?? [];
            if (!is_array($groupRows)) {
                throw $this->invalidResponse();
            }
            foreach ($groupRows as $provider) {
                if (!is_array($provider) || !$this->provider($provider['providerKey'] ?? null)) {
                    continue;
                }
                $tariffs = $provider['tariffs'] ?? [];
                if (!is_array($tariffs)) {
                    throw $this->invalidResponse();
                }
                foreach ($tariffs as $tariff) {
                    if (!is_array($tariff)) {
                        continue;
                    }
                    $price = $this->minor($tariff['deliveryCost'] ?? null);
                    if ($price === null) {
                        continue;
                    }
                    $minimumDays = $this->days($tariff['calendarDaysMin'] ?? null);
                    $maximumDays = $this->days($tariff['calendarDaysMax'] ?? null);
                    if ($minimumDays === 0 && $maximumDays === 0) {
                        $minimumDays = $maximumDays = null;
                    }
                    $rates[] = [
                        'provider' => $provider['providerKey'],
                        'tariffId' => is_scalar($tariff['tariffId'] ?? null) ? (string) $tariff['tariffId'] : '',
                        'name' => is_string($tariff['tariffName'] ?? null) ? mb_substr($tariff['tariffName'], 0, 180) : '',
                        'destination' => $label, 'priceMinor' => $price,
                        'feesIncluded' => ($tariff['feesIncluded'] ?? null) === true,
                        'daysMin' => $minimumDays,
                        'daysMax' => $maximumDays,
                        'deliveryType' => $group === 'deliveryToDoor' ? 1 : 2,
                        'pickupTypes' => array_values(array_filter(is_array($tariff['pickupTypes'] ?? null) ? $tariff['pickupTypes'] : [], static fn (mixed $type): bool => is_int($type) && in_array($type, [1, 2], true))),
                        'pointIds' => array_map('strval', array_values(array_filter(is_array($tariff['pointIds'] ?? null) ? $tariff['pointIds'] : [], static fn (mixed $id): bool => (is_int($id) || is_string($id)) && preg_match('/^\d{1,18}$/D', (string) $id)))),
                    ];
                }
            }
        }
        usort($rates, static fn (array $a, array $b): int => $a['priceMinor'] <=> $b['priceMinor']);
        if (!array_key_exists('deliveryToDoor', $data) && !array_key_exists('deliveryToPoint', $data)) {
            throw $this->invalidResponse();
        }

        return ['rates' => array_slice($rates, 0, 200), 'partial' => !empty($data['errors']) || !empty($data['warnings'])];
    }

    public function points(ShippingCredentials $credentials, string $city, string $provider): array
    {
        if (!preg_match('/^[\p{L}\p{N} .-]{2,100}$/uD', $city) || !$this->provider($provider)) {
            throw new InvalidArgumentException('Укажите название города и код службы из вашего подключения.');
        }
        $data = $this->request($credentials->mode, 'GET', 'lists/points', $credentials->token(), ['query' => [
            'limit' => 50, 'offset' => 0, 'stateCheckOff' => 0,
            'filter' => 'city=' . $city . ';providerKey=' . $provider . ';availableOperation=[2,3]',
        ]]);
        if (!is_array($data['rows'] ?? null)) {
            throw $this->invalidResponse();
        }
        $points = [];
        foreach ($data['rows'] as $point) {
            if (!is_array($point) || !in_array($point['enabled'] ?? false, [true, 1], true) || ($point['providerKey'] ?? '') !== $provider
                || !is_scalar($point['id'] ?? null)) {
                continue;
            }
            $points[] = [
                'id' => (string) ($point['id'] ?? ''),
                'name' => is_string($point['name'] ?? null) ? mb_substr($point['name'], 0, 180) : '',
                'address' => is_string($point['address'] ?? null) ? mb_substr($point['address'], 0, 500) : '',
                'timetable' => is_string($point['timetable'] ?? null) ? mb_substr($point['timetable'], 0, 500) : '',
            ];
        }

        return $points;
    }

    private function request(ShippingMode $mode, string $method, string $path, #[SensitiveParameter] ?string $token, array $options): array
    {
        $base = $mode === ShippingMode::Live ? 'https://api.apiship.ru/v1/' : 'https://api.dev.apiship.ru/v1/';
        try {
            $response = $this->httpClient->request($method, $base . $path, $options + [
                'headers' => ['Accept' => 'application/json'] + ($token === null ? [] : ['Authorization' => $token]),
                'timeout' => 10, 'max_duration' => 20, 'max_redirects' => 0,
                'on_progress' => static function (int $downloaded): void {
                    if ($downloaded > 2000000) {
                        throw new \RuntimeException('Response limit exceeded.');
                    }
                },
            ]);
            $status = $response->getStatusCode();
            if ($status === 401 || $status === 403) {
                $response->cancel();
                throw new ShippingUnavailable('unauthorized', 'ApiShip отклонил доступ. Проверьте токен, контур и права аккаунта.');
            }
            if ($status === 429) {
                $response->cancel();
                throw new ShippingUnavailable('rate_limited', 'ApiShip временно ограничил запросы. Повторите немного позже.');
            }
            if ($status < 200 || $status >= 300) {
                $response->cancel();
                throw new ShippingUnavailable('provider_error', 'ApiShip не смог выполнить запрос. Проверьте параметры или повторите позже.');
            }
            $body = $response->getContent(false);
            if (strlen($body) > 2000000) {
                throw $this->invalidResponse();
            }
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($data) || isset($data['code'])) {
                throw $this->invalidResponse();
            }

            return $data;
        } catch (ShippingUnavailable $exception) {
            throw $exception;
        } catch (Throwable) {
            // Never surface raw transport errors, request headers or provider response bodies.
            throw new ShippingUnavailable('transport_error', 'Не удалось получить ответ ApiShip. Проверьте доступность сервиса и повторите позже.');
        }
    }

    private function provider(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', $key) === 1;
    }

    private function minor(mixed $amount): ?int
    {
        if (!is_int($amount) && !is_float($amount) && !is_string($amount)) {
            return null;
        }
        $value = (string) $amount;
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $value)) {
            return null;
        }
        [$major, $minor] = array_pad(explode('.', $value), 2, '');

        return (int) $major * 100 + (int) str_pad($minor, 2, '0');
    }

    private function days(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/^\d{1,4}$/D', (string) $value) ? (int) $value : null;
    }

    private function invalidResponse(): ShippingUnavailable
    {
        return new ShippingUnavailable('invalid_response', 'ApiShip вернул неполный ответ. Стоимость доставки не определена.');
    }
}
