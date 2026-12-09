<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Application\UseCase;

use PHPUnit\Framework\TestCase;

final class FlowerCatalogDataTest extends TestCase
{
    public function testDemoCatalogHasValidDistinctProductsVariantsAndLocalImages(): void
    {
        $root = dirname(__DIR__, 4);
        $data = json_decode(file_get_contents($root.'/resources/storefront-kits/flowers/catalog.json'), true, 32, JSON_THROW_ON_ERROR);
        self::assertTrue($data['demo_only']); self::assertSame('RUB', $data['currency']);
        self::assertCount(10, $data['products']); $skus = []; $slugs = [];
        foreach ($data['products'] as $product) {
            self::assertNotContains($product['slug'], $slugs); $slugs[] = $product['slug'];
            self::assertNotContains($product['sku'], $skus); $skus[] = $product['sku'];
            self::assertMatchesRegularExpression('/^\d+\.\d{2}$/D', $product['price']);
            self::assertNotEmpty($product['images']);
            foreach ($product['images'] as $image) {
                $file = $root.'/public/assets/demo/flowers/'.$image;
                self::assertFileExists($file); self::assertLessThan(150000, filesize($file));
                $size = getimagesize($file); self::assertSame('image/webp', $size['mime']);
                self::assertSame(1000, $size[0]);
            }
            foreach ($product['variants'] as $variant) {
                self::assertNotContains($variant['sku'], $skus); $skus[] = $variant['sku'];
                self::assertMatchesRegularExpression('/^\d+\.\d{2}$/D', $variant['price']);
                self::assertNotEmpty($variant['images']);
                foreach ($variant['images'] as $image) self::assertContains($image, $product['images']);
            }
        }
    }
}
