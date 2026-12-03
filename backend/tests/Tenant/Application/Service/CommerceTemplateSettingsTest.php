<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\CommerceTemplateSettings;
use App\Tenant\Application\Exception\InvalidTenantInput;
use PHPUnit\Framework\TestCase;

final class CommerceTemplateSettingsTest extends TestCase
{
    public function testDefaultsAndNormalization(): void
    {
        $normalizer = new CommerceTemplateSettings();
        self::assertSame(CommerceTemplateSettings::DEFAULTS, $normalizer->normalize([]));
        $value = $normalizer->normalize(['catalog' => ['columns' => '5', 'mobile_columns' => '2', 'per_page' => '24', 'show_description' => '0', 'hide_catalog' => true], 'product' => ['layout' => 'reverse']]);
        self::assertSame(5, $value['catalog']['columns']);
        self::assertSame(24, $value['catalog']['per_page']);
        self::assertFalse($value['catalog']['show_description']);
        self::assertArrayNotHasKey('hide_catalog', $value['catalog']);
        self::assertSame($value, $normalizer->normalize($value));
    }

    public function testInvalidSettings(): void
    {
        foreach ([['catalog' => false], ['catalog' => ['columns' => '2;display:none']], ['catalog' => ['per_page' => 10000]], ['product' => ['layout' => 'hidden']], ['product' => ['description' => 'hidden']]] as $input) {
            try { (new CommerceTemplateSettings())->normalize($input); self::fail('Invalid settings accepted'); }
            catch (InvalidTenantInput $error) { self::assertSame('commerce_templates', $error->field); }
        }
    }
}
