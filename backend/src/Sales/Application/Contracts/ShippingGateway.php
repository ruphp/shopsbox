<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Domain\ShippingRateRequest;

interface ShippingGateway
{
    public function demoCredentials(): ShippingCredentials;

    /** @return list<array{id: string, provider: string}> */
    public function connections(ShippingCredentials $credentials): array;

    /** @return array{rates: list<array<string, mixed>>, partial: bool} */
    public function calculate(ShippingCredentials $credentials, ShippingRateRequest $request): array;

    /** @return list<array<string, mixed>> */
    public function points(ShippingCredentials $credentials, string $city, string $provider): array;
}
