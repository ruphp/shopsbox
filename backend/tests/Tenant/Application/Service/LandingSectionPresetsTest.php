<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\{LandingSectionPresets, LayoutDocumentNormalizer};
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
        self::assertCount(15,$catalog['styles']);self::assertCount(218,$catalog['items']);
        self::assertCount(218,array_unique(array_column($catalog['items'],'id')));
        foreach($catalog['styles'] as $style)self::assertCount($style['theme']==='flowers'?13:14,array_filter($catalog['items'],static fn(array $item):bool=>$item['style']===$style['id']));
        foreach($catalog['items'] as $item) {
            $section=$item['section'];
            foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element)if($element['type']==='products')$element['block_id']='featured';
            unset($row,$column,$element);
            $normalized=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[$section]],[],['featured']);
            foreach($normalized['sections'][0]['rows'] as $row)foreach($row['columns'] as $column)foreach($column['elements'] as $element)if($element['type']==='image'&&$item['theme']!=='common') {
                self::assertStringStartsWith('system-kit:'.$item['theme'].':',$element['image_id']);
                self::assertFileExists(dirname(__DIR__,4).'/public'.$element['image_url']);
            }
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
