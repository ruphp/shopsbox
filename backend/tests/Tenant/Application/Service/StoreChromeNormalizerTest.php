<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\StoreChromeNormalizer;
use PHPUnit\Framework\TestCase;

final class StoreChromeNormalizerTest extends TestCase
{
    public function testDefaultsAndExplicitEmptyMenu(): void
    {
        $service = new StoreChromeNormalizer();
        self::assertSame(['header' => StoreChromeNormalizer::HEADER + StoreChromeNormalizer::MOBILE_HEADER, 'footer' => StoreChromeNormalizer::FOOTER], $service->normalize([], [], []));
        self::assertSame([], $service->normalize(['header' => ['links_present' => '1']], [], [])['header']['links']);
    }

    public function testAllHeaderLayoutsPreserveMerchantModulesAndNavigation(): void
    {
        $service = new StoreChromeNormalizer();
        foreach (['inline', 'stacked', 'centered', 'search', 'drawer'] as $layout) {
            $input = ['layout' => $layout, 'brand_text' => 'Own brand', 'tagline' => 'Own tagline', 'show_phone' => true, 'phone_number' => '+7 999 123-45-67', 'show_cart' => false, 'buyer_show_name' => false, 'buyer_label' => 'Account', 'links' => [['label' => 'Own category', 'type' => 'category', 'target' => 'own-category', 'new_tab' => false]]];
            $actual = $service->normalize(['header' => $input], ['own-category'], [])['header'];
            self::assertSame(array_replace(StoreChromeNormalizer::HEADER + StoreChromeNormalizer::MOBILE_HEADER, $input), $actual);
        }
        $this->expectException(InvalidTenantInput::class);
        $service->normalize(['footer' => ['layout' => 'search']], [], []);
    }

    public function testMobileOverridesAndSectionFooterAreIndependentOfDesktop(): void
    {
        $service = new StoreChromeNormalizer();
        $value = $service->normalize(['header' => ['sticky' => '0', 'mobile_sticky' => 'sticky', 'logo_height' => '50', 'mobile_logo_height' => '32'], 'footer' => ['layout' => 'sections']], [], []);
        self::assertFalse($value['header']['sticky']);
        self::assertSame('sticky', $value['header']['mobile_sticky']);
        self::assertSame(50, $value['header']['logo_height']);
        self::assertSame(32, $value['header']['mobile_logo_height']);
        self::assertSame('sections', $value['footer']['layout']);
        self::assertSame(32, $service->normalize(['header' => []], [], [], $value)['header']['mobile_logo_height']);
        self::assertSame('', $service->normalize(['header' => ['mobile_logo_height' => '']], [], [], $value)['header']['mobile_logo_height']);
    }

    public function testPositionedHeaderKeepsDeviceAssignmentsSeparateAndLegacyUnchanged(): void
    {
        $service = new StoreChromeNormalizer();
        $profiles = [
            'desktop' => ['scheme' => 'horizontal-right', 'search' => 'header', 'behavior' => 'scroll-up', 'width' => '960'],
            'mobile' => ['scheme' => 'center-logo', 'menu' => 'dialog', 'dialog' => 'offcanvas-left', 'switch_at' => '640'],
        ];
        $value = $service->normalize(['header' => ['positions' => $profiles]], [], []);
        self::assertSame('header', $value['header']['positions']['desktop']['search']);
        self::assertSame('off', $value['header']['positions']['mobile']['search']);
        self::assertSame('dialog', $value['header']['positions']['mobile']['menu']);
        self::assertSame('640', $value['header']['positions']['mobile']['switch_at']);
        self::assertArrayNotHasKey('positions', $service->normalize(['header' => ['positions' => ['desktop' => ['scheme' => 'legacy']]]], [], [], $value)['header']);
        $this->expectException(InvalidTenantInput::class);
        $service->normalize(['header' => ['positions' => ['desktop' => ['scheme' => 'center-logo', 'search' => 'arbitrary']]]], [], []);
    }
    public function testBackgroundModesAreIndependentFromTextAndPreserveLegacyColors(): void
    {
        $service=new StoreChromeNormalizer();
        foreach (['header','footer'] as $part) {
            foreach (['style','none','custom'] as $mode) {
                $result=$service->normalize([$part=>['background_mode'=>$mode,'background'=>'#123456','text_color'=>'']],[],[])[$part];
                self::assertSame($mode,$result['background_mode']);
                self::assertSame($mode==='custom'?'#123456':'',$result['background']);
                self::assertSame('',$result['text_color']);
            }
            self::assertSame('custom',$service->normalize([$part=>['background'=>'#aabbcc']],[],[])[$part]['background_mode']);
        }
        $this->expectException(InvalidTenantInput::class);
        $service->normalize(['header'=>['background_mode'=>'invalid']],[],[]);
    }
    public function testValidOwnReferencesAndStyleValues(): void
    {
        $actual = (new StoreChromeNormalizer())->normalize(['header' => ['sticky' => '0', 'logo_height' => '64', 'background' => '#ABCDEF', 'links' => [['label' => ' Category ', 'type' => 'category', 'target' => 'own-category'], ['label' => 'Page', 'type' => 'page', 'target' => 'own-page'], ['label' => 'External', 'type' => 'url', 'target' => 'https://example.test/', 'new_tab' => '1']]], 'footer' => ['show_contacts' => '1', 'text' => '<script>text only</script>']], ['own-category'], ['own-page']);
        self::assertFalse($actual['header']['sticky']);
        self::assertSame('#abcdef', $actual['header']['background']);
        self::assertSame(64, $actual['header']['logo_height']);
        self::assertTrue($actual['header']['links'][2]['new_tab']);
        self::assertTrue($actual['footer']['show_contacts']);
        self::assertSame('<script>text only</script>', $actual['footer']['text']);
    }
    public function testInvalidValuesAndForeignReferencesFailClosed(): void
    {
        $cases = [['header' => 'bad'], ['header' => ['layout' => 'custom']], ['header' => ['logo_height' => 100]], ['header' => ['logo_height' => '64px']], ['footer' => ['logo_height' => 96]], ['footer' => ['background' => 'red;display:none']], ['header' => ['sticky' => 'bad']], ['header' => ['tagline' => str_repeat('x', 141)]], ['header' => ['links' => array_fill(0, 9, ['label' => 'A', 'type' => 'home'])]]];
        foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', "https://example.test/\nwrong", 'data:text/html,yes', ''] as $url) $cases[] = ['header' => ['links' => [['label' => 'URL', 'type' => 'url', 'target' => $url]]]];
        foreach (['category', 'page', 'invalid'] as $type) $cases[] = ['header' => ['links' => [['label' => 'Foreign', 'type' => $type, 'target' => 'foreign']]]];
        foreach ($cases as $case) {
            try { (new StoreChromeNormalizer())->normalize($case, [], []); self::fail('Invalid chrome accepted'); }
            catch (InvalidTenantInput $error) { self::assertSame('chrome', $error->field); }
        }
    }

    public function testManualHeaderPhoneCanBeChangedOrCleared(): void
    {
        $service=new StoreChromeNormalizer();
        self::assertSame('+7 (999) 123-45-67',$service->normalize(['header'=>['phone_number'=>' +7 (999) 123-45-67 ']],[],[])['header']['phone_number']);
        self::assertSame('',$service->normalize(['header'=>['phone_number'=>'']],[],[])['header']['phone_number']);
        foreach (["+7\n123",'javascript:alert(1)',str_repeat('7',41)] as $phone) {
            try {$service->normalize(['header'=>['phone_number'=>$phone]],[],[]);self::fail('Unsafe phone accepted');}
            catch (InvalidTenantInput) {self::assertTrue(true);}
        }
    }

    public function testExplicitMobilePresentationAndCachedPayloadPreservation(): void
    {
        $service = new StoreChromeNormalizer();
        foreach (['legacy', 'compact', 'centered', 'search', 'minimal', 'utility'] as $layout) {
            foreach (['outline', 'plain', 'soft'] as $style) {
                foreach (['inline', 'stacked', 'text'] as $brand) {
                    $fields = ['mobile_layout' => $layout, 'tool_style' => $style, 'brand_layout' => $brand, 'mobile_show_contacts' => '0'];
                    $current = $service->normalize(['header' => $fields], [], []);
                    self::assertSame($layout, $current['header']['mobile_layout']);
                    self::assertSame($style, $current['header']['tool_style']);
                    self::assertSame($brand, $current['header']['brand_layout']);
                    self::assertFalse($current['header']['mobile_show_contacts']);
                    $cached = $service->normalize(['header' => ['brand_text' => 'Updated brand']], [], [], $current);
                    foreach (array_keys($fields) as $key) self::assertSame($current['header'][$key], $cached['header'][$key]);
                    self::assertSame('Updated brand', $cached['header']['brand_text']);
                    $reset = $service->normalize(['header' => ['mobile_layout' => 'legacy', 'tool_style' => 'outline', 'brand_layout' => 'inline', 'mobile_show_contacts' => '1']], [], [], $current);
                    self::assertSame('legacy', $reset['header']['mobile_layout']);
                    self::assertTrue($reset['header']['mobile_show_contacts']);
                }
            }
        }
    }

    public function testForgedMobilePresentationIsRejected(): void
    {
        foreach (['mobile_layout', 'tool_style', 'brand_layout', 'mobile_show_contacts'] as $field) {
            foreach (['custom', '', null, [], 42] as $value) {
                try { (new StoreChromeNormalizer())->normalize(['header' => [$field => $value]], [], []); self::fail('Forged mobile field accepted'); }
                catch (InvalidTenantInput $error) { self::assertSame('chrome', $error->field); }
            }
        }
    }
}
