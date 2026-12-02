<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\Service;

use App\Sales\Application\Service\DeliveryProviderCatalog;
use PHPUnit\Framework\TestCase;

final class DeliveryProviderCatalogTest extends TestCase
{
    public function testEveryPlannedProviderHasRegistrationGuideAndCredentialDescription(): void
    {
        $providers = (new DeliveryProviderCatalog())->planned();
        self::assertCount(11, $providers);
        self::assertCount(11, array_unique(array_column($providers, 'id')));
        foreach ($providers as $provider) {
            self::assertStringStartsWith('https://', $provider['registration']);
            self::assertStringStartsWith('https://', $provider['documentation']);
            self::assertNotEmpty($provider['credentials']);
            self::assertGreaterThanOrEqual(3, count($provider['steps']));
        }
    }
}
