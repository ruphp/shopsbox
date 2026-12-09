<?php
declare(strict_types=1);
namespace App\Tests\Storefront\Application\UseCase;
use PHPUnit\Framework\TestCase;

final class StorefrontKitsDataTest extends TestCase
{
    public function testAllThemesContainCompleteDistinctCatalogsAndValidMediaReferences(): void
    {
        $root=dirname(__DIR__,4);
        foreach (array_keys(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES) as $key) {
            $kit=json_decode(file_get_contents($root.'/resources/storefront-kits/'.$key.'/kit.json'),true,32,JSON_THROW_ON_ERROR);
            $catalog=json_decode(file_get_contents($root.'/resources/storefront-kits/'.$key.'/catalog.json'),true,32,JSON_THROW_ON_ERROR);
            self::assertCount(10,$catalog['products']); self::assertCount(3,$kit['slides']); self::assertCount(3,$kit['categories']);
            $slugs=array_column($catalog['products'],'slug'); self::assertCount(10,array_unique($slugs));
            $picks=array_merge($kit['featured'],$kit['collection']); self::assertCount(10,$picks);self::assertCount(10,array_unique($picks));
            foreach ($picks as $slug) self::assertContains($slug,$slugs);
            foreach ($catalog['products'] as $product) {
                self::assertArrayHasKey($product['category'],$kit['categories']);self::assertNotEmpty($product['images']);
                foreach($product['images'] as $name){$file=$root.'/public/assets/demo/'.$key.'/'.$name;self::assertFileExists($file);self::assertLessThan(230000,filesize($file));}
            }
            foreach($kit['slides'] as $slide){$file=$root.'/public/assets/demo/'.$key.'/'.$slide['image'];self::assertFileExists($file);$size=getimagesize($file);self::assertGreaterThan(2,$size[0]/$size[1]);self::assertLessThan(250000,filesize($file));}
            self::assertCount(5,$kit['faqs']);self::assertCount(3,$kit['quiz_questions']);
            foreach($kit['category_images'] as $name)self::assertFileExists($root.'/public/assets/demo/'.$key.'/'.$name);
        }
    }
}
