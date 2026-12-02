<?php

declare(strict_types=1);

namespace App\Tests\Support;

use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CheckoutShippingHttp
{
    public static function create(): MockHttpClient
    {
        if (($_SERVER['APP_ENV'] ?? getenv('APP_ENV')) !== 'test' || !str_contains($_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: '', '/shopsbox_workflow?')) {
            throw new RuntimeException('Shipping mock requires test environment and isolated workflow database.');
        }

        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            if (!str_starts_with($url, 'https://api.apiship.ru/v1/') || !in_array('Authorization: qa-checkout-only-live-token', $options['headers'], true)) {
                throw new RuntimeException('Unexpected shipping test request.');
            }
            if ($method === 'GET' && str_contains($url, '/lists/points?')) {
                return new MockResponse(json_encode(['rows' => [['id' => 42, 'providerKey' => 'cdek', 'enabled' => true, 'name' => 'ПВЗ Тестовый', 'address' => 'Пермь, Тестовая улица, 42', 'timetable' => '10:00-20:00']]], JSON_UNESCAPED_UNICODE));
            }
            if ($method === 'POST' && str_ends_with($url, '/calculator')) {
                $body = json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR);
                if (($body['to']['addressString'] ?? '') === 'Пермь, сбой API 1') {
                    return new MockResponse('private provider error', ['http_code' => 503]);
                }
                if (empty($body['places']) || isset($body['weight']) || $body['pickupTypes'] !== [1] || $body['codCost'] !== 0) {
                    throw new RuntimeException('Invalid checkout calculator payload.');
                }
                $point = ($body['deliveryTypes'] ?? []) === [2];
                if ($point && ($body['pointOutId'] ?? null) !== 42) {
                    throw new RuntimeException('Expected exact pickup point.');
                }
                $tariff = ['tariffId' => $point ? 124 : 123, 'tariffName' => $point ? 'Посылка в ПВЗ' : 'Посылка до двери',
                    'deliveryCost' => $point ? 250 : '350.50', 'feesIncluded' => true, 'pickupTypes' => [1], 'calendarDaysMin' => 2, 'calendarDaysMax' => 4];
                if ($point) $tariff['pointIds'] = [42];
                return new MockResponse(json_encode(['deliveryToDoor' => $point ? [] : [['providerKey' => 'cdek', 'tariffs' => [$tariff]]],
                    'deliveryToPoint' => $point ? [['providerKey' => 'cdek', 'tariffs' => [$tariff]]] : []], JSON_UNESCAPED_UNICODE));
            }
            throw new RuntimeException('Sending orders, external authentication and other endpoints are forbidden in checkout QA.');
        });
    }
}
