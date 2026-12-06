<?php
declare(strict_types=1);
namespace App\Catalog\Domain;
use InvalidArgumentException;
final class ProductSku
{
    public static function fromInput(?string $value): string
    {
        $value=trim((string)$value);
        if($value==='') return 'ART-'.strtoupper(bin2hex(random_bytes(8)));
        if(strlen($value)>120 || preg_match('/[\x00-\x1F\x7F]/',$value)) throw new InvalidArgumentException('Артикул должен содержать до 120 символов без переносов строк.');
        return $value;
    }
}
