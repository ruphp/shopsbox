<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

use App\FileStorage\Application\SystemMediaCatalog;

final class StorefrontKitBlueprint
{
    /** A fresh editable appearance only. Never creates products, coupons, legal pages or orders. */
    public static function flowers(array $current, string $name, string $styleId): array
    {
        return self::build($current,$name,'flowers',$styleId);
    }

    public static function build(array $current, string $name, string $themeId, string $styleId): array
    {
        $styles = StorefrontKitCatalog::styles($themeId, includeArchived: true);
        $root = dirname(__DIR__, 4).'/resources/storefront-kits/'.$themeId.'/';
        $kit = json_decode(file_get_contents($root.'kit.json'), true, 32, JSON_THROW_ON_ERROR);
        if (!isset($styles[$styleId])) throw new \InvalidArgumentException('Выберите доступный стиль тематики.');
        $slideCount = count($styles[$styleId]['images']);
        if ($slideCount < 1 || $slideCount > 5) throw new \DomainException('One to five kit banners required');
        $slides = [];
        for ($index = 0; $index < $slideCount; ++$index) {
            $slides[] = $kit['slides'][$index] ?? $kit['slides'][0] ?? throw new \DomainException('Kit slide content missing');
        }
        unset($current['appearance_draft'], $current['design_style']);
        $theme = array_replace($current, StoreStylePresets::initialTheme($name, $styles[$styleId]['preset']));
        $theme['configured'] = true;
        $theme['hero_autoplay'] = false;
        $media = [];
        foreach ((new SystemMediaCatalog())->kitImages() as $image) if(str_starts_with($image->id,'system-kit:'.$themeId.':')) $media[basename($image->publicUrl)] = $image;
        $theme['hero_slides'] = array_map(static fn(array $slide): array => [
            'eyebrow'=>$slide['eyebrow'], 'title'=>$slide['title'], 'text'=>$slide['text'], 'button_label'=>$slide['button_label'], 'button_url'=>'',
            'secondary_label'=>'Помочь выбрать', 'secondary_url'=>'#section-kit-selection', 'alignment'=>$slide['alignment'],
            'vertical_alignment'=>'center', 'content_width'=>'narrow', 'mobile_layout'=>'below', 'height'=>'tall', 'image_position'=>'center',
            'text_tone'=>'dark', 'button_style'=>'accent', 'content_order'=>'text-first', 'overlay'=>0,
        ], $slides);
        $existing = array_values($current['product_blocks'] ?? []);
        $theme['product_blocks'] = [];
        foreach (['featured','collection'] as $index=>$key) {
            $block = $existing[$index] ?? ['source'=>'latest','product_ids'=>[]];
            $theme['product_blocks'][] = array_replace($block, ['id'=>'kit-'.$key,'title'=>$kit[$key.'_title'],'columns'=>3,'mobile_columns'=>1,'limit'=>6,'layout'=>$key==='featured'?'grid':'carousel','show_description'=>false,'autoplay'=>false,'interval'=>5]);
        }
        foreach (['benefits_title','benefits','content_title','content_text','faq_title','faqs'] as $key) $theme[$key] = $kit[$key];
        $theme['reviews_title']=$kit['reviews_title'];$theme['reviews']=$kit['reviews'];
        $theme['content_button_label'] = 'Помочь с выбором'; $theme['content_button_url'] = '#section-kit-selection';
        $theme['commerce_templates'] = (new CommerceTemplateSettings())->normalize(['catalog'=>['columns'=>3,'mobile_columns'=>1,'image_fit'=>'contain','search_enabled'=>true,'filters_enabled'=>true,'sort_enabled'=>true,'favorites_enabled'=>true,'quick_view_enabled'=>true]]);
        $theme['storefront_tools'] = array_replace($current['storefront_tools'] ?? [], ['delivery_progress'=>true]);
        // Existing verified document references are retained; a template is not consent or a legal document.
        $feedback = $current['storefront_tools']['feedback'] ?? [];
        $privacy = (string) ($feedback['privacy_slug'] ?? 'privacy'); $consent = (string) ($feedback['consent_slug'] ?? '');
        $theme['storefront_tools']['feedback'] = \App\Commerce\Leads\ContactWidgetSettings::normalize(array_replace($feedback,['enabled'=>true,'title'=>$kit['contact_title'],'privacy_slug'=>$privacy,'consent_slug'=>$consent]));
        $headerDefaults = array_replace(StoreChromeNormalizer::HEADER,['show_phone'=>true]);
        foreach ($headerDefaults['links'] as $index=>$link) if ($link['type']==='catalog') $headerDefaults['links'][$index]['label']='Каталог';
        $theme['chrome'] = ['header'=>array_replace($headerDefaults,$current['chrome']['header'] ?? [],['brand_text'=>$name]), 'footer'=>array_replace(StoreChromeNormalizer::FOOTER,$current['chrome']['footer'] ?? [])];
        $section = static fn(string $id,string $label,array $elements): array => ['id'=>'kit-'.$id,'label'=>$label,'rows'=>[['id'=>'row-'.$id,'columns'=>[['id'=>'column-'.$id,'span'=>12,'elements'=>$elements]]]]];
        $document = ['version'=>1,'sections'=>[
            $section('promotion','Предложение',[['id'=>'kit-coupon','type'=>'promotion','title'=>'Сезонная коллекция','text'=>$themeId==='flowers'?'Найдите цветы для своего повода и настроения.':$kit['promotion_text'],'coupon_code'=>'','button_label'=>'Выбрать в каталоге','show_timer'=>false]]),
            $section('selection','Подбор',[['id'=>'kit-quiz','type'=>'quiz','title'=>$kit['quiz_title'],'description'=>$kit['quiz_description'],'submit_label'=>'Передать пожелания','questions'=>$kit['quiz_questions'],'privacy_slug'=>$privacy,'consent_slug'=>$consent]]),
            $section('contact','Связаться',[['id'=>'contact-title','type'=>'heading','text'=>$kit['contact_title'],'level'=>2],['id'=>'contact-copy','type'=>'text','text'=>$kit['contact_text']],['id'=>'kit-callback','type'=>'form','kind'=>'callback','title'=>'Заказать обратный звонок','description'=>'','display'=>'popup','trigger_label'=>'Обсудить с нами','submit_label'=>'Жду звонка','privacy_slug'=>$privacy,'consent_slug'=>$consent]]),
        ]];
        if($themeId==='gifts')$document['sections'][]=$section('corporate','Корпоративные подарки',[
            ['id'=>'corporate-title','type'=>'heading','text'=>$kit['corporate_title'],'level'=>2],['id'=>'corporate-copy','type'=>'text','text'=>$kit['corporate_text']],
            ['id'=>'corporate-inquiry','type'=>'form','kind'=>'inquiry','title'=>'Обсудить подарочную партию','description'=>'Укажите количество, бюджет и желаемую дату. Это запрос на согласование, не подтверждённый заказ.','display'=>'popup','trigger_label'=>'Обсудить партию','submit_label'=>'Передать пожелания','privacy_slug'=>$privacy,'consent_slug'=>$consent],
        ]);
        if($themeId==='cosmetics')$document['sections'][]=$section('guide','Перед выбором',[
            ['id'=>'guide-title','type'=>'heading','text'=>$kit['guide_title'],'level'=>2],['id'=>'guide-copy','type'=>'text','text'=>$kit['guide_text']],
            ['id'=>'guide-question','type'=>'form','kind'=>'question','title'=>'Вопрос о средстве','description'=>'Укажите название средства и вопрос о составе, формате или применении.','display'=>'popup','trigger_label'=>'Уточнить о продукте','submit_label'=>'Отправить вопрос','privacy_slug'=>$privacy,'consent_slug'=>$consent],
        ]);
        $theme['layout_document'] = (new LayoutDocumentNormalizer())->normalize($document,[],['kit-featured','kit-collection']);
        $theme = StorefrontKitStyle::apply($theme, $styles[$styleId], $media, $themeId);
        if ($themeId !== 'flowers' || !isset($styles[$styleId]['native_composition'])) {
            $reviewPosition=array_search('faq',$theme['sections'],true);
            array_splice($theme['sections'],$reviewPosition===false?count($theme['sections']):$reviewPosition,0,['reviews']);
        }
        $theme['hero_title'] = $theme['hero_slides'][0]['title']; $theme['hero_text'] = $theme['hero_slides'][0]['text'];
        return $theme;
    }
}
