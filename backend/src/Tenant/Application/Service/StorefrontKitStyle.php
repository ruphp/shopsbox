<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

final class StorefrontKitStyle
{
    /** Apply curated style settings to an already resolved kit; never seed or save a store here. */
    public static function apply(array $theme, array $style, array $media, string $themeId = 'flowers'): array
    {
        if (!isset(StorefrontKitCatalog::THEMES[$themeId])) throw new \InvalidArgumentException('Unknown kit theme');
        $preset = StoreStylePresets::all()[$style['preset']] ?? throw new \DomainException('Unknown kit preset');
        foreach (['primary_color','font_family','color_scheme','button_text_color'] as $key) $theme[$key] = $preset[$key];
        $theme['style_preset'] = $style['preset'];
        foreach (['font_family','content_width','card_style','content_image_position','primary_color'] as $key) if (isset($style[$key])) $theme[$key] = $style[$key];
        $theme['design_tokens'] = (new StoreDesignTokens())->normalize(array_replace($preset['design_tokens'], $style['tokens']));
        $theme['color_scheme'] = StoreDesignTokens::colorScheme($theme['design_tokens']['page_color']);
        $theme['button_text_color'] = StoreDesignTokens::buttonTextColor($theme['primary_color']);
        if (empty($theme['logo_image_id']) || str_starts_with($theme['logo_image_id'],'system-logo:')) {
            $theme['logo_image_id']='system-logo:'.$themeId;
            $theme['logo_image_url']=\App\FileStorage\Application\SystemMediaCatalog::brandIcon('system-logo:'.$themeId,'logo',$theme['primary_color']);
            $theme['show_store_name_with_logo']=true;
            $theme['chrome']['footer']['show_logo']=true;
        }
        $theme['sections'] = $style['sections'];
        $theme['home_layout'] = $style['home_layout'] ?? 'classic';
        $theme['hero_presentation'] = $style['hero_presentation'] ?? 'slider';
        if (isset($style['header_layout'])) $theme['chrome']['header']['layout'] = $style['header_layout'];
        if (array_key_exists('header_settings', $style)) {
            $settings = $style['header_settings'];
            $allowed = array_flip(['layout', 'mobile_layout', 'tool_style', 'brand_layout', 'mobile_show_contacts', 'logo_height']);
            if (!is_array($settings) || array_diff_key($settings, $allowed) !== []) throw new \DomainException('Invalid curated kit header settings');
            $normalized = (new StoreChromeNormalizer())->normalize(['header'=>$settings], [], [])['header'];
            $theme['chrome']['header'] = array_replace($theme['chrome']['header'] ?? [], array_intersect_key($normalized, $settings));
        }
        if (isset($style['commerce_templates'])) $theme['commerce_templates'] = (new CommerceTemplateSettings())->normalize(array_replace_recursive($theme['commerce_templates'] ?? [], $style['commerce_templates']));
        if (isset($style['collection_layouts'])) $theme['collection_layouts'] = (new CollectionLayoutSettings())->normalize(array_replace($theme['collection_layouts'] ?? [], $style['collection_layouts']));
        $slideCount = count($style['images']);
        if ($slideCount < 1 || $slideCount > 5) throw new \DomainException('One to five kit banners required');
        $slides = array_values($theme['hero_slides'] ?? []);
        if ($slides === []) throw new \DomainException('Kit slide content missing');
        $theme['hero_slides'] = [];
        for ($index = 0; $index < $slideCount; ++$index) $theme['hero_slides'][] = $slides[$index] ?? $slides[0];
        foreach ($theme['hero_slides'] as $index => &$slide) {
            $image = $media[$style['images'][$index]] ?? throw new \DomainException('Kit banner missing');
            $slide = array_replace($slide, $style['slide_overrides'][$index] ?? []);
            $slide['image_id'] = $image instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $image->id : $image->id();
            $slide['image_url'] = $image instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $image->publicUrl : $image->publicUrl();
            if (isset($style['mobile_images'][$index])) {
                $mobileImage = $media[$style['mobile_images'][$index]] ?? throw new \DomainException('Kit mobile banner missing');
                $slide['mobile_image_id'] = $mobileImage instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $mobileImage->id : $mobileImage->id();
                $slide['mobile_image_url'] = $mobileImage instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $mobileImage->publicUrl : $mobileImage->publicUrl();
            }
            $slide['text_tone'] = $style['tone']; $slide['height'] = $style['hero_height'];
            $slide['mobile_layout'] = $style['slide_overrides'][$index]['mobile_layout'] ?? (isset($style['home_layout']) ? 'background' : 'below');
            $slide['overlay'] = $style['slide_overrides'][$index]['overlay'] ?? 0;
        }
        unset($slide);
        $theme['hero_image_id'] = $theme['hero_slides'][0]['image_id']; $theme['hero_image_url'] = $theme['hero_slides'][0]['image_url'];
        foreach ($theme['product_blocks'] as &$block) {
            $block['columns'] = $style['featured_columns'];
            if ($block['id'] === 'kit-featured' && isset($style['featured_layout'])) $block['layout'] = $style['featured_layout'];
            if ($block['id'] === 'kit-featured' && isset($style['featured_limit'])) $block['limit'] = $style['featured_limit'];
            if ($block['id'] === 'kit-collection') $block['layout'] = $style['collection_layout'];
        }
        unset($block);
        $theme['commerce_templates']['catalog']['columns'] = $style['featured_columns'];
        $theme['content_image_id'] = $theme['hero_slides'][0]['image_id']; $theme['content_image_url'] = $theme['hero_slides'][0]['image_url'];
        if (isset($style['content_image'])) foreach ((new \App\FileStorage\Application\SystemMediaCatalog())->kitImages() as $image) {
            if ($image->publicUrl === '/assets/demo/'.$themeId.'/'.$style['content_image']) {
                $theme['content_image_id'] = $image->id;
                $theme['content_image_url'] = $image->publicUrl;
                break;
            }
        }
        if ($themeId === 'flowers' && isset($style['native_composition'])) {
            $kit = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/storefront-kits/flowers/kit.json'), true, 32, JSON_THROW_ON_ERROR);
            $theme['layout_document'] = NativeFlowerKitComposition::build($kit, $style, $theme);
        }
        return $theme;
    }
}
