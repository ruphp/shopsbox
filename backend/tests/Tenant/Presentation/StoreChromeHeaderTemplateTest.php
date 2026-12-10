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
}
