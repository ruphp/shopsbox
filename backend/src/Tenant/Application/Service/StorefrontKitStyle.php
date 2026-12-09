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
        if (isset($style['collection_layouts'])) $theme['collection_layouts'] = (new CollectionLayoutSettings())->normalize(array_replace($theme['collection_layouts'] ?? [], $style['collection_layouts']));
        if (count($style['images']) !== 3 || count($theme['hero_slides']) !== 3) throw new \DomainException('Three kit banners required');
        foreach ($theme['hero_slides'] as $index => &$slide) {
            $image = $media[$style['images'][$index]] ?? throw new \DomainException('Kit banner missing');
            $slide = array_replace($slide, $style['slide_overrides'][$index] ?? []);
            $slide['image_id'] = $image instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $image->id : $image->id();
            $slide['image_url'] = $image instanceof \App\FileStorage\Application\Dto\StoreMediaFileView ? $image->publicUrl : $image->publicUrl();
            $slide['text_tone'] = $style['tone']; $slide['height'] = $style['hero_height'];
            $slide['mobile_layout'] = 'below'; $slide['overlay'] = 0;
        }
        unset($slide);
        $theme['hero_image_id'] = $theme['hero_slides'][0]['image_id']; $theme['hero_image_url'] = $theme['hero_slides'][0]['image_url'];
        foreach ($theme['product_blocks'] as &$block) {
            $block['columns'] = $style['featured_columns'];
            if ($block['id'] === 'kit-collection') $block['layout'] = $style['collection_layout'];
        }
        unset($block);
        $theme['commerce_templates']['catalog']['columns'] = $style['featured_columns'];
        $theme['content_image_id'] = $theme['hero_slides'][0]['image_id']; $theme['content_image_url'] = $theme['hero_slides'][0]['image_url'];
        return $theme;
    }
}
