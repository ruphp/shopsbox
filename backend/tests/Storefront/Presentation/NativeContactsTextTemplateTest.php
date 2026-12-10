<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class NativeContactsTextTemplateTest extends KernelTestCase
{
    protected static function getKernelClass(): string { return \App\Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel(['environment'=>'test', 'debug'=>false]);
    }

    public function testContactsUseOnlyPublicStoreValuesAndRespectEachSwitch(): void
    {
        $store = new StorefrontStoreView('store', 'tenant', 'Public shop', 'shop', 'shop.test', contactEmail:'sales@public.test', contactPhone:'+7 (999) 123-45-67', contactCity:'Public city', contactAddress:'Public street 1');
        foreach (['show_phone'=>'+7 (999) 123-45-67', 'show_email'=>'sales@public.test', 'show_address'=>'Public street 1'] as $enabled=>$expected) {
            $html = $this->render(['type'=>'contacts', 'title'=>'Public contacts', 'show_phone'=>$enabled === 'show_phone', 'show_email'=>$enabled === 'show_email', 'show_address'=>$enabled === 'show_address'], $store);
            self::assertStringContainsString($expected, $html);
            foreach (['show_phone'=>'+7 (999) 123-45-67', 'show_email'=>'sales@public.test', 'show_address'=>'Public street 1'] as $key=>$value) if ($key !== $enabled) self::assertStringNotContainsString($value, $html);
            self::assertStringNotContainsString('private-owner@account.test', $html);
            self::assertStringNotContainsString('PRIVATE ACCOUNT ADDRESS', $html);
        }
    }

    public function testEmptyPublicStoreOrAllDisabledSwitchesHideContactsWithoutPrivateFallback(): void
    {
        $store = new StorefrontStoreView('store', 'tenant', 'Public shop', 'shop', 'shop.test');
        $html = $this->render(['type'=>'contacts', 'title'=>'Hidden title'], $store);
        self::assertStringNotContainsString('class="layout-contacts"', $html);
        self::assertStringNotContainsString('Hidden title', $html);
        self::assertStringNotContainsString('private-owner@account.test', $html);
        self::assertStringContainsString('data-layout-empty="1"', $html);
        $store = new StorefrontStoreView('store', 'tenant', 'Public shop', 'shop', 'shop.test', contactEmail:'public@example.test');
        self::assertStringNotContainsString('class="layout-contacts"', $this->render(['type'=>'contacts', 'show_phone'=>false, 'show_email'=>false, 'show_address'=>false], $store));
    }

    public function testHtmlTextIsSanitizedAndPlainTextIsEscapedWithWeightPreserved(): void
    {
        $source = '<p><strong>Allowed</strong><em>Italic</em><a href="/products">Catalog</a><script>bad()</script><span style="position:fixed" onclick="bad()">Text</span><a href="javascript:bad()">Unsafe</a></p>';
        $rich = $this->render(['type'=>'text', 'format'=>'html', 'font_weight'=>400, 'text'=>$source]);
        self::assertStringContainsString('<strong>Allowed</strong>', $rich);
        self::assertStringContainsString('<em>Italic</em>', $rich);
        self::assertStringContainsString('href="/products"', $rich);
        self::assertStringContainsString('font-weight:400;', $rich);
        self::assertDoesNotMatchRegularExpression('/<script\b|\sonclick=|javascript:|position:fixed/i', $rich);
        foreach ([[], ['format'=>'plain']] as $fields) {
            $plain = $this->render(['type'=>'text', 'text'=>'<strong>Plain</strong>'] + $fields);
            self::assertStringContainsString('&lt;strong&gt;Plain&lt;/strong&gt;', $plain);
            self::assertStringNotContainsString('<strong>Plain</strong>', $plain);
        }
        self::assertStringContainsString('font-weight:500;', $this->render(['type'=>'heading', 'font_weight'=>500, 'text'=>'Heading']));
    }

    private function render(array $element, ?StorefrontStoreView $store = null): string
    {
        $element += ['id'=>'element-test'];
        $document = (new LayoutDocumentNormalizer())->normalize(['version'=>1, 'sections'=>[['id'=>'section-test', 'rows'=>[['id'=>'row-test', 'columns'=>[['id'=>'column-test', 'span'=>12, 'elements'=>[$element]]]]]]]], [], []);
        return self::getContainer()->get('twig')->render('storefront/_layout_section.html.twig', [
            'layoutSection'=>$document['sections'][0], 'store'=>$store ?? new StorefrontStoreView('store', 'tenant', 'Shop', 'shop', 'shop.test'), 'view'=>['categories'=>[]], 'theme'=>[],
            'account'=>['email'=>'private-owner@account.test', 'address'=>'PRIVATE ACCOUNT ADDRESS'], 'settings'=>['contactEmail'=>'private-owner@account.test', 'contactAddress'=>'PRIVATE ACCOUNT ADDRESS'],
        ]);
    }
}
