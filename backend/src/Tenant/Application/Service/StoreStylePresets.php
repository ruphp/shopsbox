<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Exception\InvalidTenantInput;

final class StoreStylePresets
{
    public static function all(): array
    {
        $colors=[
            'sage'=>['#306b4d','#f0f7f1','#d6e4d9','humanist'],
            'forest'=>['#24523e','#edf4f0','#d4e0d8','system'],
            'rose'=>['#a83b50','#fff2f3','#eed7dc','humanist'],
            'burgundy'=>['#7c293e','#faf0f3','#e6d6dc','serif'],
            'sky'=>['#15658b','#eef7fc','#d3e3ed','modern'],
            'graphite'=>['#3f4953','#f1f3f5','#d9dfe4','modern'],
            'lilac'=>['#695080','#f6f1fa','#e1d8ea','humanist'],
            'teal'=>['#17666a','#eef8f7','#d2e5e4','system'],
            'sun'=>['#835600','#fff9df','#e7dfc4','humanist'],
            'mono'=>['#25272b','#f3f3f3','#dedede','system'],
            'mint-night'=>['#69e0bc','#1b2529','#34434a','modern','#11191c','#edf5f4'],
            'violet-night'=>['#c8a4ff','#231b30','#40334f','modern','#17121f','#f2edf8'],
            'blue-night'=>['#79ceff','#172535','#2e455b','system','#0d1826','#eaf2fa'],
            'pine-night'=>['#65d6bc','#172a25','#2b463d','humanist','#0c1b16','#edf5f1'],
        ];
        $base=[];foreach(StoreDesignTokens::GROUPS as $fields)foreach($fields as $key=>$field)$base[$key]=$field[1]==='color'?$field[2]:($field[1]==='select'?'none':$field[3]);
        $presets=[];
        foreach((new SystemMediaCatalog())->banners() as $banner){
            [$primary,$surface,$border,$font]=$colors[$banner['key']];
            $page=$colors[$banner['key']][4]??'#ffffff';$scheme=StoreDesignTokens::colorScheme($page);
            $tokens=array_replace($base,['text_color'=>$colors[$banner['key']][5]??'#242b2e','heading_color'=>$scheme==='dark'?'#f4f7fa':'#202629','muted_color'=>$scheme==='dark'?'#b8c3ce':'#596267','page_color'=>$page,'surface_color'=>$surface,'border_color'=>$border,'card_radius'=>6,'image_radius'=>6,'button_radius'=>6,'input_radius'=>6]);
            $presets[$banner['key']]=['id'=>$banner['key'],'name'=>$banner['label'],'primary_color'=>$primary,'font_family'=>$font,'template'=>'classic','color_scheme'=>$scheme,'button_text_color'=>StoreDesignTokens::buttonTextColor($primary),'design_tokens'=>$tokens,'banner_id'=>'system-banner:'.$banner['key'],'banner_url'=>$banner['url']];
        }
        return $presets;
    }

    public static function initialTheme(string $name, ?string $id=null): array
    {
        $all=self::all();$keys=array_keys($all);$id??=$keys[random_int(0,count($keys)-1)];
        if(!isset($all[$id]))throw InvalidTenantInput::forField('style_preset','Выберите готовое оформление.');
        $preset=$all[$id];$title=mb_substr($name,0,120);
        $slide=['title'=>$title,'text'=>'','eyebrow'=>'','button_label'=>'Смотреть товары','button_url'=>'','secondary_label'=>'','secondary_url'=>'','alignment'=>'left','vertical_alignment'=>'center','content_width'=>'medium','height'=>'regular','image_position'=>'center','text_tone'=>$preset['color_scheme']==='dark'?'light':'dark','button_style'=>'accent','content_order'=>'text-first','overlay'=>0,'image_id'=>$preset['banner_id'],'image_url'=>$preset['banner_url']];
        return ['template'=>$preset['template'],'primary_color'=>$preset['primary_color'],'font_family'=>$preset['font_family'],'color_scheme'=>$preset['color_scheme'],'button_text_color'=>$preset['button_text_color'],'design_tokens'=>$preset['design_tokens'],'style_preset'=>$id,'starter_preset'=>true,'configured'=>false,'hero_title'=>$title,'hero_text'=>'','hero_button_label'=>'Смотреть товары','hero_alignment'=>'left','hero_overlay'=>0,'hero_image_id'=>$preset['banner_id'],'hero_image_url'=>$preset['banner_url'],'hero_slides'=>[$slide],'sections'=>['hero','featured']];
    }
}
