<?php

declare(strict_types=1);

namespace App\FileStorage\Application;

final class SystemMediaCatalog
{
    public function browserCatalog(): array
    {
        $banners = [];
        foreach (\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES as $theme=>$label) {
            $kit=json_decode(file_get_contents(dirname(__DIR__,3).'/resources/storefront-kits/'.$theme.'/kit.json'),true,64,JSON_THROW_ON_ERROR);
            $images=array_column($kit['slides'] ?? [],'image');
            foreach (\App\Tenant\Application\Service\StorefrontKitCatalog::styles($theme, includeArchived: true) as $style) $images=array_merge($images,$style['images'] ?? []);
            foreach ($images as $image) $banners['system-kit:'.$theme.':'.$image]=true;
        }
        $folders=[['id'=>'shared:root','name'=>'Системная','parent'=>'','system'=>true]];
        foreach (['banners'=>'Баннеры','images'=>'Изображения','logos'=>'Логотипы','icons'=>'Иконки','people'=>'Аватары'] as $id=>$name) $folders[]=['id'=>'shared:'.$id,'name'=>$name,'parent'=>'shared:root','system'=>true];
        $items=[];$seen=[];
        foreach (array_merge($this->kitImages(),$this->logoImages(),$this->decorativeImages()) as $file) {
            $parts=explode(':',$file->id);
            $category=match($parts[0]) {'system-kit'=>isset($banners[$file->id])?'banners':'images','system-logo'=>'logos','system-benefit'=>'icons',default=>'people'};
            $folder='shared:'.$category;
            if (in_array($category,['banners','images','logos'],true)) {
                $parent=$folder;$folder.=':'.$parts[1];
                if (!isset($seen[$folder])) {$folders[]=['id'=>$folder,'name'=>\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES[$parts[1]],'parent'=>$parent,'system'=>true];$seen[$folder]=true;}
            }
            $items[]=['id'=>$file->id,'url'=>$file->publicUrl,'label'=>$file->originalName ?: $file->key,'size'=>0,'source'=>'shared','system_category'=>$category,'system_folder'=>$folder,'folder_id'=>null,'system_reference'=>null];
        }
        return ['items'=>$items,'folders'=>$folders];
    }

    public function kitImages(): array
    {
        $root = dirname(__DIR__, 3); $items = [];
        foreach (\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES as $theme=>$label) foreach (glob($root.'/public/assets/demo/'.$theme.'/*.webp') as $path) {
            $name = basename($path);
            if (!preg_match('/^[a-z0-9-]+\.webp$/D', $name)) continue;
            $items[] = new \App\FileStorage\Application\Dto\StoreMediaFileView('system-kit:'.$theme.':'.$name, $theme.'/'.$name, '/assets/demo/'.$theme.'/'.$name, 'image/webp', 'image', 0, 'Заготовка: '.$label, '2026-12-09 00:00:00', $label.': '.$name);
        }
        return $items;
    }

    public function logoImages(): array
    {
        $items=[];foreach(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES as $theme=>$label)$items[]=new \App\FileStorage\Application\Dto\StoreMediaFileView('system-logo:'.$theme,$theme,'/assets/system-media/logos/'.$theme.'/logo.svg','image/svg+xml','image',0,$label,'2026-12-09 00:00:00','Логотип тематики: '.$label);return $items;
    }

    public function decorativeImages(): array
    {
        $files = [];
        foreach (['benefit'=>$this->benefitIcons(), 'review'=>$this->reviewAvatars()] as $kind=>$items) {
            foreach ($items as $item) $files[] = new \App\FileStorage\Application\Dto\StoreMediaFileView('system-'.$kind.':'.$item['key'], $item['key'], $item['url'], $kind==='benefit'?'image/svg+xml':'image/jpeg', 'image', 0, $item['label'], '2026-12-10 00:00:00', $item['label']);
        }
        return $files;
    }

    public static function brandIcon(?string $id, string $purpose, string $color): ?string
    {
        $themes=[];foreach(array_keys(\App\Tenant\Application\Service\StorefrontKitCatalog::THEMES) as $theme)$themes['system-logo:'.$theme]=$theme;
        if (!isset($themes[$id ?? '']) || !in_array($purpose,['logo','favicon'],true) || !preg_match('/^#[a-f0-9]{6}$/iD',$color)) return null;
        $path=dirname(__DIR__,3).'/public/assets/system-media/logos/'.$themes[$id].'/'.$purpose.'.svg';
        if (!is_readable($path)) return null;
        $svg=file_get_contents($path);
        if (!is_string($svg)) return null;
        return 'data:image/svg+xml,'.rawurlencode(str_replace('currentColor',strtolower($color),$svg));
    }

    public function banners(): array
    {
        $names=['sage'=>'Светлый зелёный','forest'=>'Лесной','rose'=>'Светлый красный','burgundy'=>'Бордовый','sky'=>'Небесный','graphite'=>'Графитовый','lilac'=>'Лавандовый','teal'=>'Морской','sun'=>'Солнечный','mono'=>'Монохромный','mint-night'=>'Графит и мята','violet-night'=>'Фиолетовый неон','blue-night'=>'Ночной синий','pine-night'=>'Тёмная хвоя'];
        $items=[];foreach($names as $key=>$label)$items[]=['key'=>$key,'label'=>$label,'url'=>'/assets/system-media/banners/'.$key.'.jpg'];
        return $items;
    }

    /** @return list<\App\FileStorage\Application\Dto\StoreMediaFileView> */
    public function bannerImages(): array
    {
        return array_map(static fn(array $item)=>new \App\FileStorage\Application\Dto\StoreMediaFileView('system-banner:'.$item['key'],$item['key'],$item['url'],'image/jpeg','image',0,'Готовый баннер','2026-12-07 00:00:00','Готовый баннер: '.$item['label']),$this->banners());
    }
    /**
     * @return list<array{key: string, label: string, url: string}>
     */
    public function reviewAvatars(): array
    {
        return [
            ['key' => 'person-1', 'label' => 'Женщина, 30 лет', 'url' => '/assets/system-media/people/person-1.jpg'],
            ['key' => 'person-2', 'label' => 'Мужчина, 35 лет', 'url' => '/assets/system-media/people/person-2.jpg'],
            ['key' => 'person-3', 'label' => 'Женщина, 55 лет', 'url' => '/assets/system-media/people/person-3.jpg'],
            ['key' => 'person-4', 'label' => 'Женщина, 28 лет', 'url' => '/assets/system-media/people/person-4.jpg'],
            ['key' => 'person-5', 'label' => 'Мужчина, 45 лет', 'url' => '/assets/system-media/people/person-5.jpg'],
            ['key' => 'person-6', 'label' => 'Женщина, 38 лет', 'url' => '/assets/system-media/people/person-6.jpg'],
            ['key' => 'person-7', 'label' => 'Мужчина, 25 лет', 'url' => '/assets/system-media/people/person-7.jpg'],
            ['key' => 'person-8', 'label' => 'Женщина, 60 лет', 'url' => '/assets/system-media/people/person-8.jpg'],
            ['key' => 'person-9', 'label' => 'Мужчина, 60 лет', 'url' => '/assets/system-media/people/person-9.jpg'],
            ['key' => 'person-10', 'label' => 'Женщина, 45 лет', 'url' => '/assets/system-media/people/person-10.jpg'],
        ];
    }

    /**
     * @return list<array{key: string, label: string, url: string}>
     */
    public function benefitIcons(): array
    {
        $labels = [
            'delivery' => 'Доставка',
            'quality' => 'Качество',
            'support' => 'Поддержка',
            'payment' => 'Удобная оплата',
            'return' => 'Возврат',
            'secure' => 'Безопасность',
            'gift' => 'Подарок',
            'stock' => 'В наличии',
            'pickup' => 'Самовывоз',
            'custom' => 'Индивидуальный подход',
            'droplet' => 'Уход и текстуры',
            'palette' => 'Оттенки',
            'flask-conical' => 'Состав и применение',
            'package-open' => 'Форматы и наборы',
        ];

        $icons = [];
        foreach ($labels as $key => $label) {
            $icons[] = [
                'key' => $key,
                'label' => $label,
                'url' => sprintf('/assets/system-media/benefits/%s.svg', $key),
            ];
        }

        return $icons;
    }

    /**
     * @return list<array{key: string, title: string, description: string, kind: string, items: list<array{key: string, label: string, url: string}>}>
     */
    public function groups(): array
    {
        return [
            [
                'key' => 'people',
                'title' => 'Фото для отзывов',
                'description' => 'Готовые портреты для карточек отзывов.',
                'kind' => 'avatar',
                'items' => $this->reviewAvatars(),
            ],
            [
                'key' => 'benefits',
                'title' => 'Иконки преимуществ',
                'description' => 'SVG-иконки для блока «Почему выбирают нас».',
                'kind' => 'icon',
                'items' => $this->benefitIcons(),
            ],
        ];
    }
}
