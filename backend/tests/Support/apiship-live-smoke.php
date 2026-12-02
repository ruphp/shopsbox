<?php

declare(strict_types=1);

use App\Sales\Domain\ShippingRateRequest;
use App\Sales\Infrastructure\Shipping\ApiShipGateway;
use Symfony\Component\HttpClient\HttpClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
if (getenv('APISHIP_TEST_SMOKE') !== '1') {
    throw new RuntimeException('Explicit opt-in required. This smoke test calls only the public ApiShip test environment.');
}
$gateway = new ApiShipGateway(HttpClient::create());
$credentials = $gateway->demoCredentials();
$providers = $gateway->connections($credentials);
echo 'PASS HTTPS sandbox authentication; provider connections: ' . count($providers) . PHP_EOL;
$rates = $gateway->calculate($credentials, new ShippingRateRequest(
    ShippingRateRequest::DEMO_FROM, ShippingRateRequest::DEMO_TO, 1000, 20, 15, 10, 10000,
));
echo 'PASS HTTPS sandbox calculator; tariffs: ' . count($rates['rates']) . '; partial=' . ($rates['partial'] ? 'yes' : 'no') . PHP_EOL;
if ($providers !== []) {
    $points = $gateway->points($credentials, 'Москва', $providers[0]['provider']);
    echo 'PASS HTTPS sandbox pickup points; returned: ' . count($points) . PHP_EOL;
}
