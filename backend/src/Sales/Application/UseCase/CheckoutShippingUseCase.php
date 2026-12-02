<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CheckoutShippingRepository;
use App\Sales\Application\Contracts\CredentialCipher;
use App\Sales\Application\Contracts\ShippingGateway;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\DeliveryQuote;
use App\Sales\Domain\ShippingMode;
use App\Sales\Application\Service\ShippingParcels;
use App\Sales\Domain\ShippingRateRequest;
use InvalidArgumentException;

final readonly class CheckoutShippingUseCase
{
    public function __construct(private CheckoutShippingRepository $repository, private ShippingGateway $gateway, private CredentialCipher $cipher, private ShippingParcels $parcels)
    {
    }

    public function view(CartView $cart, string $sessionHash): array
    {
        $settings = $this->repository->settings($cart->store->id);
        $connection = $this->repository->connection($cart->store->id);
        $enabled = $settings['enabled'] && $connection !== null && $this->cipher->configured() && $cart->currency === 'RUB';
        $reason = null;
        if ($enabled) {
            try {
                $this->parcels->build($cart, $settings['profiles']);
            } catch (InvalidArgumentException $exception) {
                $reason = $exception->getMessage();
            }
        }
        $offers = [];
        if ($enabled && $reason === null) {
            foreach ($this->repository->offers($cart->store->id, $sessionHash, $cart->signature()) as $offer) {
                if ($offer['settingsRevision'] === $settings['revision'] && $offer['connectionRevision'] === $connection->revision) {
                    $offers[] = $offer;
                }
            }
        }

        usort($offers, static fn (array $a, array $b): int => $a['priceMinor'] <=> $b['priceMinor']);

        return ['enabled' => $enabled, 'reason' => $reason, 'providers' => $enabled ? array_values(array_unique(array_column($connection->providers, 'provider'))) : [], 'offers' => $offers];
    }

    public function points(CartView $cart, string $city, string $provider): array
    {
        [$settings, $connection, $credentials] = $this->ready($cart);
        $this->provider($connection->providers, $provider);
        $this->repository->claimRequest($cart->store->id, $connection->revision);

        return $this->gateway->points($credentials, $city, $provider);
    }

    public function calculate(CartView $cart, string $sessionHash, string $address, string $city, string $provider, string $pointId): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $sessionHash)) {
            throw new InvalidArgumentException('Обновите корзину.');
        }
        [$settings, $connection, $credentials, $parcel] = $this->ready($cart);
        $point = null;
        if ($pointId !== '') {
            $this->provider($connection->providers, $provider);
        }
        $this->repository->claimRequest($cart->store->id, $connection->revision);
        if ($pointId !== '') {
            foreach ($this->gateway->points($credentials, $city, $provider) as $candidate) {
                if ($candidate['id'] === $pointId) {
                    $point = $candidate;
                    break;
                }
            }
            if ($point === null) {
                throw new InvalidArgumentException('Выбранный пункт недоступен. Найдите пункт выдачи заново.');
            }
            $address = $point['address'];
        }
        $first = $parcel['places'][0];
        $request = new ShippingRateRequest($settings['fromAddress'], trim($address), $first['weight'], $first['length'], $first['width'], $first['height'], $parcel['assessedCostMinor'], $parcel['places'], $pointId === '' ? null : $pointId, $pointId === '' ? null : $provider, $pointId === '' ? 1 : 2);
        $result = $this->gateway->calculate($credentials, $request);
        $snapshots = [];
        foreach ($result['rates'] as $rate) {
            if (!$rate['feesIncluded'] || !preg_match('/^\d{1,18}$/D', $rate['tariffId'])
                || !in_array($rate['provider'], array_column($connection->providers, 'provider'), true)
                || ($rate['deliveryType'] ?? null) !== $request->deliveryType
                || !in_array(1, $rate['pickupTypes'] ?? [], true)
                || ($point !== null && ($rate['provider'] !== $provider || (isset($rate['pointIds']) && $rate['pointIds'] !== [] && !in_array($pointId, $rate['pointIds'], true))))) {
                continue;
            }
            $snapshots[] = ['id' => bin2hex(random_bytes(32)), 'provider' => 'apiship', 'carrier' => $rate['provider'],
                'tariffId' => $rate['tariffId'], 'tariffName' => $rate['name'], 'deliveryType' => $request->deliveryType, 'pickupType' => 1,
                'priceMinor' => $rate['priceMinor'], 'currency' => 'RUB', 'daysMin' => $rate['daysMin'], 'daysMax' => $rate['daysMax'],
                'address' => $request->toAddress, 'fromAddress' => $settings['fromAddress'], 'point' => $point, 'places' => $parcel['places'],
                'assessedCostMinor' => $parcel['assessedCostMinor'], 'calculatedAt' => gmdate(DATE_ATOM)];
        }
        $snapshots = array_slice($snapshots, 0, 100);
        $this->repository->saveOffers($cart->store->id, $sessionHash, $cart->signature(), $settings['revision'], $connection->revision, $snapshots);

        return ['offers' => $snapshots, 'partial' => $result['partial']];
    }

    public function resolve(CartView $cart, string $sessionHash, string $offerId): DeliveryQuote
    {
        foreach ($this->view($cart, $sessionHash)['offers'] as $offer) {
            if (hash_equals($offer['id'], $offerId)) {
                return new DeliveryQuote('apiship', 'Доставка ' . $offer['carrier'], $offer['priceMinor'], $offer['address'], $offer['tariffName'], $offer);
            }
        }

        throw new InvalidCheckout('delivery', 'Расчет доставки устарел или недоступен. Рассчитайте доставку заново и выберите тариф.');
    }

    private function ready(CartView $cart): array
    {
        $settings = $this->repository->settings($cart->store->id);
        $connection = $this->repository->connection($cart->store->id);
        if (!$settings['enabled'] || $connection === null || !$this->cipher->configured() || $cart->currency !== 'RUB' || $cart->items === []) {
            throw new ShippingUnavailable('not_available', 'Расчет доставки недоступен. Выберите другой способ получения.');
        }
        $parcel = $this->parcels->build($cart, $settings['profiles']);
        $credentials = new ShippingCredentials(ShippingMode::Live, $this->cipher->decrypt($connection->encryptedToken(), 'shopsbox:shipping:apiship:' . $cart->store->id . ':live'));

        return [$settings, $connection, $credentials, $parcel];
    }

    private function provider(array $providers, string $provider): void
    {
        if (!in_array($provider, array_column($providers, 'provider'), true)) {
            throw new InvalidArgumentException('Эта служба доставки не подключена к магазину.');
        }
    }
}
