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
        self::assertSame('cover', $value['catalog']['image_fit']);
        self::assertSame('square', $value['catalog']['image_ratio']);
        foreach (['compact', 'separate', 'button', 'none'] as $mode) self::assertSame($mode, $normalizer->normalize(['catalog'=>['purchase_controls'=>$mode]])['catalog']['purchase_controls']);
        self::assertSame('cover', $normalizer->normalize(['catalog'=>['image_fit'=>'cover']])['catalog']['image_fit']);
        self::assertSame('contain', $normalizer->normalize(['catalog'=>['image_fit'=>'contain']])['catalog']['image_fit']);
        foreach (['buttons', 'cards'] as $mode) self::assertSame($mode, $normalizer->normalize(['product' => ['variant_picker' => $mode]])['product']['variant_picker']);
        self::assertFalse($normalizer->normalize(['catalog' => ['show_variant_picker' => '0']])['catalog']['show_variant_picker']);
        self::assertSame('select', $normalizer->normalize([])['catalog']['variant_picker']);
        self::assertSame('buttons', $normalizer->normalize(['catalog'=>['variant_picker'=>'buttons']])['catalog']['variant_picker']);
    }

    public function testInvalidSettings(): void
    {
        foreach ([['catalog' => false], ['catalog' => ['purchase_controls'=>'unsafe']], ['catalog' => ['columns' => '2;display:none']], ['catalog' => ['per_page' => 10000]], ['product' => ['layout' => 'hidden']], ['product' => ['description' => 'hidden']], ['product' => ['variant_picker' => 'all']]] as $input) {
            try { (new CommerceTemplateSettings())->normalize($input); self::fail('Invalid settings accepted'); }
            catch (InvalidTenantInput $error) { self::assertSame('commerce_templates', $error->field); }
        }
    }

    public function testCachedEditorPayloadPreservesNewNavigationFlagsAndExplicitOffWins(): void
    {
        $normalizer=new CommerceTemplateSettings();$previous=['catalog'=>['search_enabled'=>true,'filters_enabled'=>true,'sort_enabled'=>true,'favorites_enabled'=>true]];
        $value=$normalizer->normalize(['catalog'=>['columns'=>3]],$previous);self::assertTrue($value['catalog']['search_enabled']);self::assertTrue($value['catalog']['filters_enabled']);
        self::assertFalse($normalizer->normalize(['catalog'=>['search_enabled'=>'0']],$previous)['catalog']['search_enabled']);
        self::assertTrue($value['catalog']['favorites_enabled']);
        self::assertFalse($normalizer->normalize(['catalog'=>['favorites_enabled'=>'0']],$previous)['catalog']['favorites_enabled']);
    }
}
