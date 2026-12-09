<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;
use App\Tenant\Application\Service\{StorefrontKitStyle,StoreStylePresets};
use PHPUnit\Framework\TestCase;
final class StorefrontKitStyleTest extends TestCase
{
    public function testFiveCompleteStylesHaveFifteenDifferentBannersAndPreserveCatalog(): void
    {
        $root=dirname(__DIR__,4);$manifest=json_decode(file_get_contents($root.'/resources/storefront-kits/flowers/styles.json'),true,32,JSON_THROW_ON_ERROR);
        self::assertCount(5,$manifest['styles']);$images=[];$schemes=[];
        foreach($manifest['styles'] as $style){
            $media=[];foreach($style['images'] as $name){
                $path=$root.'/public/assets/demo/flowers/'.$name;self::assertFileExists($path);[$w,$h]=getimagesize($path);self::assertGreaterThan(2,$w/$h);
                $images[]=$name;$media[$name]=new class($name){public function __construct(private string $name){}public function id():string{return $this->name;}public function publicUrl():string{return '/assets/demo/flowers/'.$this->name;}};
            }
            $theme=StoreStylePresets::initialTheme('Мастерская цветов','sage');$theme['hero_slides']=array_fill(0,3,$theme['hero_slides'][0]);$theme['product_blocks']=[['id'=>'kit-featured','product_ids'=>['one','two'],'columns'=>3],['id'=>'kit-collection','product_ids'=>['three'],'columns'=>3]];$theme['commerce_templates']=[];
            $result=StorefrontKitStyle::apply($theme,$style,$media);self::assertSame(['one','two'],$result['product_blocks'][0]['product_ids']);self::assertSame('hero',$result['sections'][0]);self::assertSame('benefits',$result['sections'][1]);self::assertCount(3,$result['hero_slides']);self::assertSame($style['featured_columns'],$result['product_blocks'][0]['columns']);$schemes[]=$result['color_scheme'];
        }
        self::assertCount(15,array_unique($images));self::assertSame(2,count(array_filter($schemes,fn($s)=>$s==='dark')));
    }
}
