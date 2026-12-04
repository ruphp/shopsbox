<?php
declare(strict_types=1);
namespace App\Commerce\Exchange;

final class ImportParser
{
    public const COLUMNS=['product_id','variant_id','warehouse_id','on_hand','price','external_id'];

    public function csv(string $text,int $limit): array
    {
        if (strlen($text)>5242880 || !mb_check_encoding($text,'UTF-8') || str_contains($text,"\0")) throw new \DomainException('Нужен CSV в UTF-8 размером до 5 МБ.');
        $stream=fopen('php://temp','r+'); fwrite($stream,ltrim($text,"\xEF\xBB\xBF")); rewind($stream);
        try {
            $header=fgetcsv($stream,65536,';', '"','');
            if ($header!==self::COLUMNS) throw new \DomainException('Колонки CSV не совпадают с шаблоном. Разделитель - точка с запятой.');
            $rows=[];
            while (($row=fgetcsv($stream,65536,';','"',''))!==false) {
                if ($row===[null]) continue;
                if (count($rows)>=$limit) throw new \DomainException('Превышен лимит строк импорта.');
                if (count($row)!==count(self::COLUMNS)) throw new \DomainException('Неверное количество колонок в строке '.(count($rows)+2).'.');
                $rows[]=array_combine(self::COLUMNS,array_map('trim',$row));
            }
            if (!$rows) throw new \DomainException('Файл не содержит данных.');
            return $rows;
        } finally { fclose($stream); }
    }

    public function commerceMl(string $text,int $limit,string $priceType=''): array
    {
        if (strlen($text)>5242880 || str_contains($text,"\0") || preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$text)) throw new \DomainException('XML должен быть до 5 МБ, без DTD и внешних сущностей.');
        $old=libxml_use_internal_errors(true); $reader=new \XMLReader();
        try {
            if (!$reader->XML($text,null,LIBXML_NONET|LIBXML_COMPACT)) throw new \DomainException('Не удалось прочитать XML.');
            $reader->setParserProperty(\XMLReader::SUBST_ENTITIES,false); $reader->setParserProperty(\XMLReader::LOADDTD,false);
            $rows=[]; $root=false;
            while ($reader->read()) {
                if ($reader->depth>32) throw new \DomainException('Слишком глубокая структура XML.');
                if ($reader->nodeType===\XMLReader::ELEMENT && $reader->depth===0) {
                    if ($reader->localName!=='КоммерческаяИнформация' || !preg_match('/^2\.[0-9]{1,2}$/D',(string)$reader->getAttribute('ВерсияСхемы'))) throw new \DomainException('Ожидается CommerceML версии 2.x.');
                    $root=true;
                }
                if ($reader->nodeType!==\XMLReader::ELEMENT || $reader->localName!=='Предложение') continue;
                $fragment=$reader->readOuterXml();
                if (strlen($fragment)>131072) throw new \DomainException('Слишком большое описание предложения.');
                $dom=new \DOMDocument(); if (!$dom->loadXML($fragment,LIBXML_NONET)) throw new \DomainException('Повреждённое предложение XML.');
                $xpath=new \DOMXPath($dom); $first=static fn(string $path):string=>trim((string)$xpath->evaluate('string('.$path.')'));
                $id=$first('/*/*[local-name()="Ид"]');
                $quantity=$first('/*/*[local-name()="Количество"]'); $price='';
                $prices=$xpath->query('/*/*[local-name()="Цены"]/*[local-name()="Цена"]');
                if ($prices->length>1 && $priceType==='') throw new \DomainException('В файле несколько типов цен. Выберите ИдТипаЦены в настройках обмена.');
                foreach ($prices as $node) {
                    $type=trim((string)$xpath->evaluate('string(*[local-name()="ИдТипаЦены"])',$node));
                    if ($priceType!=='' && $type!==$priceType) continue;
                    $currency=trim((string)$xpath->evaluate('string(*[local-name()="Валюта"])',$node));
                    if ($currency!=='' && !in_array($currency,['RUB','руб','руб.','643'],true)) throw new \DomainException('В первой версии обмена поддерживаются цены в рублях.');
                    $price=trim((string)$xpath->evaluate('string(*[local-name()="ЦенаЗаЕдиницу"])',$node)); break;
                }
                if ($id==='' || strlen($id)>160) throw new \DomainException('У предложения отсутствует корректный внешний Ид.');
                if (count($rows)>=$limit) throw new \DomainException('Превышен лимит предложений.');
                $rows[]=['external_id'=>$id,'on_hand'=>$quantity,'price'=>$price,'product_id'=>'','variant_id'=>'','warehouse_id'=>''];
            }
            if (!$root || libxml_get_errors()) throw new \DomainException('Повреждённый XML.');
            if (!$rows) throw new \DomainException('Файл должен содержать предложения с ценами или количеством. Сначала сопоставьте товары по внешним Ид.');
            return $rows;
        } finally { $reader->close(); libxml_clear_errors(); libxml_use_internal_errors($old); }
    }
}
