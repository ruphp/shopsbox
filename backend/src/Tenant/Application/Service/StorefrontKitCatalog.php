<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

final class StorefrontKitCatalog
{
    public const THEMES = ['flowers'=>'Цветы','gifts'=>'Подарки и товары для дома','cosmetics'=>'Косметика и парфюмерия'];

    public static function styles(string $theme): array
    {
        if (!isset(self::THEMES[$theme])) throw new \InvalidArgumentException('Выберите доступную тематику.');
        return json_decode(file_get_contents(dirname(__DIR__,4).'/resources/storefront-kits/'.$theme.'/styles.json'),true,32,JSON_THROW_ON_ERROR)['styles'];
    }

    public static function pages(string $theme): array
    {
        if (!isset(self::THEMES[$theme])) throw new \InvalidArgumentException('Выберите доступную тематику.');
        $kit = json_decode(file_get_contents(dirname(__DIR__,4).'/resources/storefront-kits/'.$theme.'/kit.json'),true,64,JSON_THROW_ON_ERROR);
        $pages = $kit['pages'] ?? [];
        if (count($pages) < 1 || count($pages) > 2) throw new \RuntimeException('Для тематики нужны одна или две страницы-примера.');
        $slugs = [];
        foreach ($pages as $page) {
            $draft = new \App\Tenant\Domain\MerchantPageDraft($page['slug'], $page['title'], $page['body']);
            $draft->requirePublishable();
            if (isset($slugs[$draft->slug]) || isset(\App\Tenant\Domain\MerchantPageDraft::REQUIRED[$draft->slug]) || isset(\App\Tenant\Domain\MerchantPageDraft::OPTIONAL[$draft->slug])) throw new \RuntimeException('Демо-страница не должна заменять встроенный документ.');
            $slugs[$draft->slug] = true;
        }
        return $pages;
    }
}
