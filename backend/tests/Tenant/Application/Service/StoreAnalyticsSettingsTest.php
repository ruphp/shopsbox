<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;
use App\Tenant\Application\Service\StoreAnalyticsSettings;
use PHPUnit\Framework\TestCase;
final class StoreAnalyticsSettingsTest extends TestCase
{
    public function testDisabledByDefaultAndNumericCounterOnly(): void
    {
        self::assertSame(['counter'=>'','events'=>false],StoreAnalyticsSettings::normalize([]));
        self::assertSame(['counter'=>'123456','events'=>true],StoreAnalyticsSettings::normalize(['counter'=>'123456','events'=>'1']));
        foreach ([null,['counter'=>'https://tracker'],['counter'=>[]],['counter'=>'0'],['events'=>'yes']] as $input) {
            try { StoreAnalyticsSettings::normalize($input); self::fail('Invalid analytics accepted'); } catch (\DomainException) { self::assertTrue(true); }
        }
    }
}
