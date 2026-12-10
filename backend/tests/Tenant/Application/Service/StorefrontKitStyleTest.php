<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;
use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Service\{StorefrontKitCatalog, StorefrontKitStyle, StoreStylePresets};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StorefrontKitStyleTest extends TestCase
{
    public function testFiveDistinctLayoutsUseTheirOwnHeroCountsAndPreserveMerchantReferences(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers');
        self::assertCount(5, $styles);
        self::assertSame(['catalog', 'promotional', 'brand', 'collections', 'story'], array_column($styles, 'native_composition'));
        $counts = ['flower-market'=>1, 'flower-mosaic'=>3, 'flower-atelier'=>1, 'flower-collections'=>1, 'flower-story'=>1];
        $schemes = [];
        foreach ($styles as $id => $style) {
            $input = $this->theme();
            $result = StorefrontKitStyle::apply($input, $style, $this->media());
            self::assertCount($counts[$id], $result['hero_slides']);
            self::assertSame(['one', 'two'], $result['product_blocks'][0]['product_ids']);
            self::assertSame(['three'], $result['product_blocks'][1]['product_ids']);
            self::assertSame('manual', $result['product_blocks'][0]['source']);
            self::assertSame('merchant-logo', $result['logo_image_id']);
            self::assertSame('/merchant-logo.png', $result['logo_image_url']);
            self::assertSame($style['sections'], $result['sections']);
            self::assertNotContains('hero', $result['sections']);
            self::assertSame(array_map(static fn(array $section): string => 'layout:'.$section['id'], $result['layout_document']['sections']), $result['sections']);
            self::assertSame($style['home_layout'], $result['home_layout']);
            self::assertSame($style['hero_presentation'], $result['hero_presentation']);
            self::assertSame($style['header_layout'], $result['chrome']['header']['layout']);
            self::assertSame($style['featured_columns'], $result['product_blocks'][0]['columns']);
            foreach ($style['images'] as $index => $image) {
                self::assertSame('system-kit:flowers:'.$image, $result['hero_slides'][$index]['image_id']);
                self::assertSame('/assets/demo/flowers/'.$image, $result['hero_slides'][$index]['image_url']);
            }
            $schemes[] = $result['color_scheme'];
        }
        self::assertSame(1, count(array_filter($schemes, static fn(string $scheme): bool => $scheme === 'dark')));
    }

    public function testAllSupportedCountsTrimOrExtendTheExistingFixtureWithoutLosingSlideFields(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $images = ['botanical-one.webp', 'botanical-two.webp', 'botanical-three.webp', 'gallery-one.webp', 'garden-one.webp'];
        $input = $this->theme();
        foreach ($input['hero_slides'] as $index => &$slide) {
            $slide['title'] = 'Slide '.$index;
            $slide['button_url'] = '/catalog?slide='.$index;
            $slide['secondary_label'] = 'Ask '.$index;
        }
        unset($slide);
        foreach (range(1, 5) as $count) {
            $style['images'] = array_slice($images, 0, $count);
            $result = StorefrontKitStyle::apply($input, $style, $this->media());
            self::assertCount($count, $result['hero_slides']);
            foreach ($result['hero_slides'] as $index => $slide) {
                $source = $input['hero_slides'][$index] ?? $input['hero_slides'][0];
                self::assertSame($source['title'], $slide['title']);
                self::assertSame($source['button_url'], $slide['button_url']);
                self::assertSame($source['secondary_label'], $slide['secondary_label']);
                self::assertSame('/assets/demo/flowers/'.$images[$index], $slide['image_url']);
            }
        }
        self::assertCount(3, $input['hero_slides']);
    }

    #[DataProvider('curatedHeaderProfiles')]
    public function testCuratedHeaderProfilesMatchActualJsonAndPreserveMerchantHeaderFields(string $id, array $expected): void
    {
        $style = StorefrontKitCatalog::styles('flowers')[$id];
        self::assertSame($expected, $style['header_settings']);
        $input = $this->theme();
        $header = ['brand_text'=>'Мой бренд', 'tagline'=>'Моя подпись', 'show_cart'=>false, 'show_phone'=>true, 'phone_number'=>'+7 999 123-45-67', 'links'=>[['label'=>'Моя страница', 'type'=>'page', 'target'=>'my-page', 'new_tab'=>false]], 'background_mode'=>'custom', 'background'=>'#ffffff', 'text_color'=>'#222222'];
        $input['chrome']['header'] = $header;
        $result = StorefrontKitStyle::apply($input, $style, $this->media());
        $merged = array_replace($header, $expected);
        self::assertCount(count($merged), $result['chrome']['header']);
        foreach ($merged as $key=>$value) self::assertSame($value, $result['chrome']['header'][$key]);
        self::assertSame($header, $input['chrome']['header']);
        self::assertSame('merchant-logo', $result['logo_image_id']);
    }

    public static function curatedHeaderProfiles(): iterable
    {
        yield ['flower-market', ['layout'=>'search', 'mobile_layout'=>'search', 'tool_style'=>'plain', 'brand_layout'=>'inline', 'mobile_show_contacts'=>false, 'logo_height'=>40]];
        yield ['flower-mosaic', ['layout'=>'inline', 'mobile_layout'=>'compact', 'tool_style'=>'soft', 'brand_layout'=>'inline', 'mobile_show_contacts'=>false, 'logo_height'=>36]];
        yield ['flower-atelier', ['layout'=>'centered', 'mobile_layout'=>'centered', 'tool_style'=>'plain', 'brand_layout'=>'text', 'mobile_show_contacts'=>false, 'logo_height'=>60]];
        yield ['flower-collections', ['layout'=>'drawer', 'mobile_layout'=>'minimal', 'tool_style'=>'plain', 'brand_layout'=>'inline', 'mobile_show_contacts'=>false, 'logo_height'=>32]];
        yield ['flower-story', ['layout'=>'stacked', 'mobile_layout'=>'utility', 'tool_style'=>'soft', 'brand_layout'=>'stacked', 'mobile_show_contacts'=>true, 'logo_height'=>48]];
    }

    public function testMissingHeaderProfileDoesNotResetExistingEditableHeaderSettings(): void
    {
        $input = $this->theme();
        $input['chrome']['header'] = ['layout'=>'drawer', 'mobile_layout'=>'utility', 'tool_style'=>'soft', 'brand_layout'=>'stacked', 'mobile_show_contacts'=>false, 'logo_height'=>56, 'brand_text'=>'Мой бренд'];
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        self::assertArrayNotHasKey('header_settings', $style);
        $result = StorefrontKitStyle::apply($input, $style, $this->media());
        self::assertSame($input['chrome']['header'], $result['chrome']['header']);
    }

    public function testCuratedHeaderProfileCannotReplaceMerchantNavigation(): void
    {
        $style = StorefrontKitCatalog::styles('flowers')['flower-market'];
        $style['header_settings']['links'] = [];
        $this->expectException(\DomainException::class);
        StorefrontKitStyle::apply($this->theme(), $style, $this->media());
    }

    public function testEditorialPhotoIsIndependentFromTheHero(): void
    {
        foreach (['flower-atelier'=>'hydrangea-detail.webp', 'flower-story'=>'hatbox.webp'] as $styleId=>$name) {
            $style = StorefrontKitCatalog::styles('flowers')[$styleId];
            $result = StorefrontKitStyle::apply($this->theme(), $style, $this->media());
            self::assertSame('system-kit:flowers:'.$name, $result['content_image_id']);
            self::assertSame('/assets/demo/flowers/'.$name, $result['content_image_url']);
            self::assertNotSame($result['hero_image_id'], $result['content_image_id']);
        }
    }

    public function testMobileImagesUseTrustedMediaAndKeepTheSlideOverrides(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $style['images'] = ['botanical-one.webp', 'botanical-two.webp'];
        $style['mobile_images'] = ['powder-one.webp', 'garden-one.webp'];
        $style['slide_overrides'] = [
            ['title'=>'Mobile flowers', 'text'=>'Editable copy', 'button_label'=>'Choose', 'button_url'=>'/flowers', 'secondary_label'=>'Ask', 'secondary_url'=>'/help', 'alignment'=>'right', 'vertical_alignment'=>'bottom', 'content_width'=>'wide', 'mobile_layout'=>'background', 'image_position'=>'top', 'overlay'=>27],
            ['mobile_layout'=>'below', 'overlay'=>0],
        ];
        $result = StorefrontKitStyle::apply($this->theme(), $style, $this->media());
        self::assertCount(2, $result['hero_slides']);
        foreach ($result['hero_slides'] as $index => $slide) {
            self::assertSame('system-kit:flowers:'.$style['mobile_images'][$index], $slide['mobile_image_id']);
            self::assertSame('/assets/demo/flowers/'.$style['mobile_images'][$index], $slide['mobile_image_url']);
            foreach ($style['slide_overrides'][$index] as $key => $value) self::assertSame($value, $slide[$key]);
        }
        self::assertSame('system-kit:flowers:botanical-one.webp', $result['hero_image_id']);
        self::assertSame('/assets/demo/flowers/botanical-one.webp', $result['hero_image_url']);
    }

    public function testOmittingMobileImagesRetainsExistingEditableMobileReferences(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $input = $this->theme();
        $input['hero_slides'][0]['mobile_image_id'] = 'merchant-mobile';
        $input['hero_slides'][0]['mobile_image_url'] = '/merchant-mobile.webp';
        $result = StorefrontKitStyle::apply($input, $style, $this->media());
        self::assertSame('merchant-mobile', $result['hero_slides'][0]['mobile_image_id']);
        self::assertSame('/merchant-mobile.webp', $result['hero_slides'][0]['mobile_image_url']);
    }

    public function testNewLayoutsDefaultToMobileBackgroundButExplicitOverridesWin(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $style['images'] = ['botanical-one.webp'];
        foreach (['catalog', 'promotional', 'brand', 'collections', 'story'] as $layout) {
            $style['home_layout'] = $layout;
            $style['slide_overrides'] = [];
            $result = StorefrontKitStyle::apply($this->theme(), $style, $this->media());
            self::assertSame('background', $result['hero_slides'][0]['mobile_layout']);
            self::assertArrayNotHasKey('mobile_image_id', $result['hero_slides'][0]);
            self::assertArrayNotHasKey('mobile_image_url', $result['hero_slides'][0]);
            $style['slide_overrides'] = [['mobile_layout'=>'below']];
            $result = StorefrontKitStyle::apply($this->theme(), $style, $this->media());
            self::assertSame('below', $result['hero_slides'][0]['mobile_layout']);
        }
    }

    public function testArchivedStylesKeepThreeBannersAndThePreviousSlideDefaults(): void
    {
        $styles = StorefrontKitCatalog::styles('flowers', includeArchived: true);
        foreach (['botanical', 'powder', 'gallery', 'garden', 'orchid'] as $id) {
            $style = $styles[$id];
            $result = StorefrontKitStyle::apply($this->theme(), $style, $this->media());
            self::assertCount(3, $result['hero_slides']);
            self::assertSame('classic', $result['home_layout']);
            self::assertSame('slider', $result['hero_presentation']);
            foreach ($result['hero_slides'] as $index => $slide) {
                self::assertSame('below', $slide['mobile_layout']);
                self::assertSame(0, $slide['overlay']);
                self::assertSame($style['tone'], $slide['text_tone']);
                self::assertSame($style['hero_height'], $slide['height']);
                self::assertSame('system-kit:flowers:'.$style['images'][$index], $slide['image_id']);
                self::assertArrayNotHasKey('mobile_image_id', $slide);
                self::assertArrayNotHasKey('mobile_image_url', $slide);
            }
        }
    }

    #[DataProvider('invalidImageCounts')]
    public function testOutOfRangeCountsAreRejected(int $count): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $style['images'] = array_fill(0, $count, 'botanical-one.webp');
        $this->expectException(\DomainException::class);
        StorefrontKitStyle::apply($this->theme(), $style, $this->media());
    }

    public static function invalidImageCounts(): array
    {
        return ['empty'=>[0], 'too many'=>[6]];
    }

    public function testMissingSlideContentIsRejected(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $input = $this->theme();
        $input['hero_slides'] = [];
        $this->expectException(\DomainException::class);
        StorefrontKitStyle::apply($input, $style, $this->media());
    }

    public function testUnknownMobileImagesAreRejected(): void
    {
        $style = StorefrontKitCatalog::styles('flowers', includeArchived: true)['botanical'];
        $style['mobile_images'] = ['../untrusted.webp'];
        $this->expectException(\DomainException::class);
        StorefrontKitStyle::apply($this->theme(), $style, $this->media());
    }

    private function theme(): array
    {
        $theme = StoreStylePresets::initialTheme('Мастерская цветов', 'sage');
        $theme['hero_slides'] = array_fill(0, 3, $theme['hero_slides'][0]);
        $theme['logo_image_id'] = 'merchant-logo';
        $theme['logo_image_url'] = '/merchant-logo.png';
        $theme['product_blocks'] = [
            ['id'=>'kit-featured', 'source'=>'manual', 'product_ids'=>['one', 'two'], 'columns'=>3],
            ['id'=>'kit-collection', 'source'=>'manual', 'product_ids'=>['three'], 'columns'=>3],
        ];
        $theme['commerce_templates'] = [];
        return $theme;
    }

    private function media(): array
    {
        $media = [];
        foreach ((new SystemMediaCatalog())->kitImages() as $image) {
            if (str_starts_with($image->id, 'system-kit:flowers:')) $media[basename($image->publicUrl)] = $image;
        }
        return $media;
    }
}
