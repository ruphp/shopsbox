<?php

declare(strict_types=1);

namespace App\Tests\Sales\Infrastructure\Shipping;

use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use App\Sales\Infrastructure\Shipping\ApiShipGateway;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApiShipGatewayTest extends TestCase
{
    public function testConnectionChecksUseFixedHttpsEndpointAndDropProviderSecrets(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('GET', $method);
            self::assertStringStartsWith('https://api.apiship.ru/v1/connections?', $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertContains('Authorization: secret-live-token', $options['headers']);

            return new MockResponse(json_encode(['rows' => [
                ['id' => 1, 'providerKey' => 'cdek', 'connectParams' => ['password' => 'provider-secret']],
            ]]));
        });
        $result = (new ApiShipGateway($http))->connections(new ShippingCredentials(ShippingMode::Live, 'secret-live-token'));

        self::assertSame([['id' => '1', 'provider' => 'cdek']], $result);
        self::assertStringNotContainsString('provider-secret', json_encode($result));
    }

    public function testPublicDemoLoginUsesOnlySeparateTestEndpoint(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://api.dev.apiship.ru/v1/login', $url);
            self::assertSame(['login' => 'test', 'password' => 'test'], json_decode($options['body'], true));

            return new MockResponse('{"accessToken":"test-sandbox-token"}');
        });

        self::assertSame(ShippingMode::Test, (new ApiShipGateway($http))->demoCredentials()->mode);
    }

    public function testCalculatorPreservesUnknownCostsAndSortsExplicitMoney(): void
    {
        $data = ['deliveryToDoor' => [['providerKey' => 'cdek', 'tariffs' => [
            ['tariffId' => 1, 'tariffName' => 'Paid', 'deliveryCost' => '123.45', 'feesIncluded' => true, 'calendarDaysMin' => 2],
            ['tariffId' => 2, 'tariffName' => 'Missing'],
            ['tariffId' => 3, 'tariffName' => 'Free', 'deliveryCost' => 0],
            ['tariffId' => 4, 'deliveryCost' => -1],
        ]]], 'deliveryToPoint' => [], 'errors' => [['providerKey' => 'dpd']]];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($data): MockResponse {
            $payload = json_decode($options['body'], true);
            self::assertTrue($payload['includeFees']);
            self::assertSame(0, $payload['codCost']);
            self::assertSame(1000, $payload['weight']);
            self::assertSame('https://api.dev.apiship.ru/v1/calculator', $url);

            return new MockResponse(json_encode($data));
        });
        $result = (new ApiShipGateway($http))->calculate(
            new ShippingCredentials(ShippingMode::Test, 'test-sandbox-token'),
            new ShippingRateRequest(ShippingRateRequest::DEMO_FROM, ShippingRateRequest::DEMO_TO, 1000, 20, 15, 10, 10000),
        );
        self::assertSame([0, 12345], array_column($result['rates'], 'priceMinor'));
        self::assertTrue($result['partial']);
        self::assertFalse($result['rates'][0]['feesIncluded']);
    }

    #[DataProvider('failureStatuses')]
    public function testFailedResponsesNeverLeakRawSecrets(int $status, string $reason): void
    {
        $http = new MockHttpClient(new MockResponse('secret-live-token provider-secret', ['http_code' => $status]));
        try {
            (new ApiShipGateway($http))->connections(new ShippingCredentials(ShippingMode::Live, 'secret-live-token'));
            self::fail('Response must not be accepted.');
        } catch (ShippingUnavailable $exception) {
            self::assertSame($reason, $exception->reason);
            self::assertStringNotContainsString('secret-live-token', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public static function failureStatuses(): iterable
    {
        yield [401, 'unauthorized'];
        yield [403, 'unauthorized'];
        yield [429, 'rate_limited'];
        yield [500, 'provider_error'];
        yield [302, 'provider_error'];
    }

    public function testInvalidShapeFailsClosedInsteadOfInventingZeroPrice(): void
    {
        $http = new MockHttpClient(new MockResponse('{"deliveryToDoor":false}'));
        $this->expectException(ShippingUnavailable::class);
        (new ApiShipGateway($http))->calculate(new ShippingCredentials(ShippingMode::Live, 'secret-live-token'), new ShippingRateRequest('Москва, адрес 1', 'Пермь, адрес 2', 1000, 20, 15, 10, 0));
    }

    public function testPickupPointSearchFiltersDisabledAndForeignCarrierRows(): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode(['rows' => [
            ['id' => 1, 'providerKey' => 'cdek', 'enabled' => true, 'name' => 'Point', 'address' => 'Москва'],
            ['id' => 2, 'providerKey' => 'cdek', 'enabled' => false],
            ['id' => 3, 'providerKey' => 'dpd', 'enabled' => true],
        ]])));
        $points = (new ApiShipGateway($http))->points(new ShippingCredentials(ShippingMode::Test, 'test-sandbox-token'), 'Москва', 'cdek');
        self::assertCount(1, $points);
        self::assertSame('1', $points[0]['id']);
    }

    public function testFilterInjectionDoesNotReachHttpClient(): void
    {
        $http = new MockHttpClient(static function (): never { self::fail('HTTP must not be called.'); });
        $this->expectException(InvalidArgumentException::class);
        (new ApiShipGateway($http))->points(new ShippingCredentials(ShippingMode::Live, 'secret-live-token'), 'Москва;providerKey=dpd', 'cdek');
    }

    public function testCheckoutCalculatorSendsPlacesAndExactPointWithoutTopLevelParcel(): void
    {
        $http = new MockHttpClient(function ($method, $url, $options): MockResponse {
            $body = json_decode($options['body'], true);
            self::assertSame(42, $body['pointOutId']);
            self::assertSame(['cdek'], $body['providerKeys']);
            self::assertSame([1], $body['pickupTypes']);
            self::assertSame([2], $body['deliveryTypes']);
            self::assertCount(2, $body['places']);
            self::assertArrayNotHasKey('weight', $body);
            return new MockResponse('{"deliveryToDoor":[],"deliveryToPoint":[]}');
        });
        $place = ['weight' => 1000, 'length' => 20, 'width' => 15, 'height' => 10];
        (new ApiShipGateway($http))->calculate(new ShippingCredentials(ShippingMode::Live, 'secret-live-token'), new ShippingRateRequest('Москва, адрес 1', 'Пермь, пункт 42', 1000, 20, 15, 10, 10000, [$place, $place], '42', 'cdek', 2));
    }
}
