<?php
declare(strict_types=1);
namespace App\Tests\Storefront\Application;

use App\Storefront\Application\TemplateDemoFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class TemplateDemoFactoryTest extends TestCase
{
    public function testEveryPublishedStyleBuildsAnIsolatedCompleteDemo(): void
    {
        $factory = new TemplateDemoFactory();
        self::assertCount(3, $factory->catalog());
        foreach ($factory->catalog() as $theme) {
            self::assertCount(5, $theme['styles']);
            foreach ($theme['styles'] as $style) {
                $view = $factory->home($style['slug']);
                self::assertTrue(Uuid::isValid($view->store->id));
                self::assertSame($view->store->id, $factory->home($style['slug'])->store->id);
                self::assertCount(10, $view->featuredProducts);
                self::assertCount(3, $view->categories);
                self::assertCount(3, $view->store->themeSettings['hero_slides']);
                self::assertCount(2, $view->productBlocks);
                self::assertSame('Каталог',$view->store->themeSettings['chrome']['header']['links'][1]['label']);
                self::assertSame('+777777777',$view->store->themeSettings['chrome']['header']['phone_number']);
                self::assertTrue($view->store->themeSettings['chrome']['header']['show_phone']);
                self::assertCount(3,$view->store->themeSettings['reviews']);
                self::assertContains('reviews',$view->store->themeSettings['sections']);
                self::assertSame('Примеры отзывов',$view->store->themeSettings['reviews_title']);
                self::assertSame('', $view->store->themeSettings['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['coupon_code']);
                foreach ($view->featuredProducts as $product) {
                    self::assertNotEmpty($product->imageUrl);
                    self::assertSame($view->store->id, $product->storeId);
                    foreach ($product->variants as $variant) {
                        self::assertNotEmpty($variant->optionValueCodes);
                        self::assertArrayHasKey('name', $variant->optionDetails[0]);
                    }
                }
            }
        }
    }

    public function testUnknownOrPathLikeSelectionsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TemplateDemoFactory())->home('../gifts--daylight');
    }
}
