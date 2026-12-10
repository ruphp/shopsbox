<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2).'/Support/store-chrome-layout-fixture.php';

final class StoreChromeHeaderTemplateTest extends TestCase
{
    public function testLayoutsKeepBuyerCartContactsAndCategoryLinks(): void
    {
        $fixture = storeChromeLayoutFixture();
        foreach (['inline', 'stacked', 'centered', 'search', 'drawer'] as $layout) {
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$fixture[$layout]);
            $xpath = new \DOMXPath($dom);
            self::assertSame(2, $xpath->query('//nav/a[starts-with(@href,"/s/fixture/categories/")]')->length);
            self::assertSame(0, $xpath->query('//nav//*[contains(@class,"chrome-phone")]')->length);
            self::assertSame(1, $xpath->query('//address/a[starts-with(@href,"tel:")]')->length);
            self::assertSame(1, $xpath->query('//*[@data-buyer-header]')->length);
            self::assertSame('3', $xpath->query('//*[@data-header-cart-count]')->item(0)->textContent);
            self::assertSame(1, $xpath->query('//*[@data-favorites-link]')->length);
            self::assertSame($layout === 'search' ? 1 : 0, $xpath->query('//form[@role="search"]')->length);
            self::assertStringContainsString('value="'.$layout.'"', $fixture['admin']);
        }
    }

    public function testSearchUsesExistingGetCatalogRouteAndQueryForBothHostModes(): void
    {
        foreach (['' => '/s/fixture/products', 'host_' => '/products'] as $prefix => $action) {
            $html = storeChromeLayoutFixture($prefix)['search'];
            self::assertStringContainsString('method="get" action="'.$action.'"', $html);
            self::assertStringContainsString('type="search" name="q" value="Flowers" maxlength="100"', $html);
            self::assertStringContainsString('title="Найти товары"', $html);
        }
    }

    public function testMobileFieldsRenderNativeControlsAndKeepPreviewNonOrderable(): void
    {
        foreach (['compact', 'centered', 'search', 'minimal', 'utility'] as $layout) {
            $fields = ['mobile_layout' => $layout, 'tool_style' => 'plain', 'brand_layout' => 'text', 'mobile_show_contacts' => false];
            $fixture = storeChromeLayoutFixture('', $fields, true);
            $html = $fixture['inline'];
            self::assertStringContainsString('data-mobile-layout="'.$layout.'"', $html);
            self::assertStringContainsString('data-mobile-show-contacts="0"', $html);
            self::assertStringNotContainsString('class="storefront-logo"', $html);
            self::assertStringContainsString('Merchant brand with a longer name', $html);
            self::assertStringContainsString('data-summary-url=""', $html);
            self::assertStringContainsString('data-favorites-link aria-label="Избранное" title="Избранное" aria-disabled="true" tabindex="-1"', $html);
            self::assertStringNotContainsString('method="post"', $html);
            foreach ($fields as $key => $value) self::assertStringContainsString('name="chrome[header]['.$key.']"', $fixture['admin_all']);
            self::assertStringContainsString('value="'.$layout.'" selected', $fixture['admin_all']);
        }
        $disabled = storeChromeLayoutFixture('', ['show_cart' => false], true, false, false)['inline'];
        self::assertStringNotContainsString('data-header-cart ', $disabled);
        self::assertStringNotContainsString('data-buyer-header ', $disabled);
        self::assertStringNotContainsString('data-favorites-link', $disabled);
    }
}
