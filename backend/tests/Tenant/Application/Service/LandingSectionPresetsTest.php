<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\{LandingSectionPresets, LayoutDocumentNormalizer, StorefrontKitBlueprint, StorefrontKitCatalog};
use PHPUnit\Framework\TestCase;

final class LandingSectionPresetsTest extends TestCase
{
    public function testEveryRecipeUsesNativeCanonicalEditableElementsAndExistingIcons(): void
    {
        $recipes = LandingSectionPresets::all();
        self::assertCount(13, $recipes);
        self::assertCount(13, array_unique(array_column($recipes, 'id')));
        self::assertNotContains('video', array_column($recipes, 'id'));
        foreach ($recipes as $recipe) {
            self::assertFileExists(dirname(__DIR__, 4).'/public/assets/editor-icons/'.$recipe['icon'].'.svg');
            $section = $recipe['section'];
            foreach ($section['rows'] as &$row) foreach ($row['columns'] as &$column) foreach ($column['elements'] as &$element) {
                if ($element['type'] === 'products') $element['block_id'] = 'featured';
            }
            unset($row, $column, $element);
            foreach ([false, true] as $page) {
                $normalizer = new LayoutDocumentNormalizer();
                $value = $normalizer->normalize(['version'=>1,'sections'=>[$section]], [], ['featured'], $page);
                self::assertSame($value, $normalizer->normalize($value, [], ['featured'], $page));
            }
        }
    }

    public function testDeferredVideoElementIsNotAccepted(): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[['id'=>'section-test','rows'=>[['id'=>'row-test','columns'=>[['id'=>'column-test','span'=>12,'elements'=>[['id'=>'element-test','type'=>'video']]]]]]]]], [], []);
    }

    public function testThemeCatalogHasFifteenStylesAndCanonicalSharedImages(): void
    {
        $catalog=LandingSectionPresets::catalog();
        self::assertCount(15,array_filter($catalog['styles'],static fn(array $style):bool=>!$style['archived']));
        self::assertCount(count($catalog['items']),array_unique(array_column($catalog['items'],'id')));
        foreach($catalog['styles'] as $style) {
            self::assertIsBool($style['archived']);
            $recipes=array_filter($catalog['items'],static fn(array $item):bool=>$item['theme']===$style['theme']&&$item['style']===$style['id']);
            if ($style['theme'] !== 'flowers' || $style['archived']) self::assertCount($style['theme']==='flowers'?13:14,$recipes);
            else self::assertNotEmpty($recipes);
            foreach($recipes as $recipe)self::assertSame($style['archived'],$recipe['archived']);
        }
        foreach($catalog['items'] as $item) {
            $section=$item['section'];
            foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element)if($element['type']==='products')$element['block_id']='featured';
            unset($row,$column,$element);
            $normalized=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],['featured'],allowH1:$item['native']??false);
            foreach($normalized['sections'][0]['rows'] as $row)foreach($row['columns'] as $column)foreach($column['elements'] as $element)if($element['type']==='image'&&$item['theme']!=='common') {
                self::assertStringStartsWith('system-kit:'.$item['theme'].':',$element['image_id']);
                self::assertFileExists(dirname(__DIR__,4).'/public'.$element['image_url']);
            }
        }
    }

    public function testRecipeImagesCycleThroughEachStylesActualImageList(): void
    {
        $catalog=LandingSectionPresets::catalog();
        foreach(StorefrontKitCatalog::THEMES as $themeId=>$name) {
            foreach(StorefrontKitCatalog::styles($themeId,includeArchived:true) as $styleId=>$style) {
                $images=$style['images'];
                self::assertNotEmpty($images,$themeId.':'.$styleId);
                $recipes=array_filter($catalog['items'],static fn(array $item):bool=>$item['theme']===$themeId&&$item['style']===$styleId&&empty($item['native']));
                foreach($recipes as $recipe) {
                    $imageIds=[];
                    foreach($recipe['section']['rows'] as $row)foreach($row['columns'] as $column)foreach($column['elements'] as $element) {
                        if($element['type']==='image')$imageIds[]=$element['image_id'];
                    }
                    $expected=array_map(static fn(int $index):string=>'system-kit:'.$themeId.':'.$images[$index % count($images)],array_keys($imageIds));
                    self::assertSame($expected,$imageIds,$recipe['id']);
                }
            }
        }
    }

    public function testActiveFlowerLibraryUsesActualNativePageSectionsWithoutLegacyRecipes(): void
    {
        $catalog=LandingSectionPresets::catalog();
        $kit=json_decode(file_get_contents(dirname(__DIR__,4).'/resources/storefront-kits/flowers/kit.json'),true,32,JSON_THROW_ON_ERROR);
        foreach(StorefrontKitCatalog::styles('flowers') as $styleId=>$style) {
            $page=StorefrontKitBlueprint::build([],$kit['name'],'flowers',$styleId);
            self::assertSame('free',$page['home_layout'],$styleId);
            $pageSections=array_column($page['layout_document']['sections'],null,'id');
            $visible=[];
            foreach($page['sections'] as $key) {
                self::assertStringStartsWith('layout:',$key);
                $visible[]=$pageSections[substr($key,7)];
            }
            $recipes=array_values(array_filter($catalog['items'],static fn(array $item):bool=>$item['theme']==='flowers'&&$item['style']===$styleId));
            self::assertCount(count($visible),$recipes,$styleId);
            foreach($visible as $index=>$section) {
                $recipe=$recipes[$index];
                self::assertTrue($recipe['native']);self::assertFalse($recipe['archived']);
                self::assertSame('flowers-'.$styleId.'-native-'.$section['id'],$recipe['id']);
                self::assertSame(['url'=>'/templates/demo/flowers--'.$styleId,'section_id'=>$section['id']],$recipe['preview']);
                foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element) {
                    if($element['type']==='products')$element['block_id']='@first';
                }
                unset($row,$column,$element);
                self::assertSame($section,$recipe['section']);
                foreach(['hero_slides','product_blocks','featured_title','home_layout'] as $legacyKey) self::assertArrayNotHasKey($legacyKey,$recipe['section']);
                foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element) {
                    if($element['type']==='products')$element['block_id']='featured';
                }
                unset($row,$column,$element);
                $section['source_preset']=['id'=>$recipe['id'],'version'=>1];
                $normalized=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],['featured'],allowH1:true);
                self::assertSame($section['source_preset'],$normalized['sections'][0]['source_preset']);
            }
        }
    }

    public function testArchivedFlowerRecipesStayExactAndValidForSourceRestoration(): void
    {
        $catalog=LandingSectionPresets::catalog();
        $hashes=[
            'botanical'=>'258c176404f94afc202081db1bcf5622c7f722c5dcd6cc331f83e1f5b0b6e460',
            'powder'=>'b6889c71cb95141e4b05bcb72e719ef59dab81eaedc553f0a78f868c3f958c88',
            'gallery'=>'decf7be4b43cbbb3230c5c73bd32023165acf55d45163b5289cdfa9ac107eaef',
            'garden'=>'68d86a49d3e3adb769a2fbd406337cc83abdc05429819c483419d2e790626287',
            'orchid'=>'c7cbd4f060ca1a538beedc433e1a11f9d41a3f85e3e47e18409a1f31f62f7433',
        ];
        $archivedStyles=array_values(array_filter($catalog['styles'],static fn(array $style):bool=>$style['theme']==='flowers'&&$style['archived']));
        self::assertSame(array_keys($hashes),array_column($archivedStyles,'id'));
        foreach($hashes as $style=>$hash) {
            $recipes=array_values(array_filter($catalog['items'],static fn(array $item):bool=>$item['theme']==='flowers'&&$item['style']===$style));
            self::assertCount(13,$recipes);
            $legacy=[];
            foreach($recipes as $recipe) {
                self::assertTrue($recipe['archived']);
                unset($recipe['archived']);
                $legacy[]=$recipe;
                $section=$recipe['section'];
                foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element)if($element['type']==='products')$element['block_id']='featured';
                unset($row,$column,$element);
                $section['source_preset']=['id'=>$recipe['id'],'version'=>1];
                $normalized=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],['featured']);
                self::assertSame($section['source_preset'],$normalized['sections'][0]['source_preset']);
            }
            // These hashes pin the pre-archive recipes, excluding only the new discovery flag.
            self::assertSame($hash,hash('sha256',json_encode($legacy,JSON_THROW_ON_ERROR)));
        }
    }

    public function testSystemPresetSourceIsCanonicalAndValidated(): void
    {
        $section=LandingSectionPresets::all()[0]['section'];
        $section['source_preset']=['id'=>'cta','version'=>1,'unsafe'=>'ignored'];
        $result=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],[]);
        self::assertSame(['id'=>'cta','version'=>1],$result['sections'][0]['source_preset']);
        $section['source_preset']['id']='not-a-system-preset';
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],[]);
    }
}
