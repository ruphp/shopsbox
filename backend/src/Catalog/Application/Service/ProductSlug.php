<?php
declare(strict_types=1);
namespace App\Catalog\Application\Service;

use Symfony\Component\String\Slugger\AsciiSlugger;

final class ProductSlug
{
    public static function fromName(string $name): string
    {
        $name = strtr(mb_strtolower($name), [
            '№'=>' ',
            'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'zh','з'=>'z',
            'и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r',
            'с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh',
            'щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
        ]);
        $slug = (new AsciiSlugger())->slug($name)->lower()->toString();
        return rtrim(substr($slug, 0, 120), '-') ?: 'product';
    }
}
