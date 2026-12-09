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
}
