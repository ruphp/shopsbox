<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Exchange\ImportParser;
use App\Commerce\Exchange\CommerceJobs;
use App\Commerce\Notifications\NotificationRecipients;
use PHPUnit\Framework\TestCase;
final class ImportParserTest extends TestCase
{
    public function testCsvUsesQuotedFieldsAndBoundedColumns(): void
    {
        $rows=(new ImportParser())->csv(implode(';',ImportParser::COLUMNS)."\nproduct;variant;warehouse;12;15.30;\"external;id\"\n",10);
        self::assertSame('external;id',$rows[0]['external_id']);self::assertSame('12',$rows[0]['on_hand']);
    }
    public function testWrongColumnsRejected(): void { $this->expectException(\DomainException::class);(new ImportParser())->csv("name;price\nx;1\n",10); }
    public function testRowLimitRejected(): void { $this->expectException(\DomainException::class);(new ImportParser())->csv(implode(';',ImportParser::COLUMNS)."\na;b;c;1;2;d\na;b;c;1;2;e\n",1); }
    public function testCommerceMlNamespaceAndPriceType(): void
    {
        $xml='<КоммерческаяИнформация xmlns="urn:1C.ru:commerceml_2" ВерсияСхемы="2.10"><ПакетПредложений><Предложения><Предложение><Ид>id#variant</Ид><Количество>5</Количество><Цены><Цена><ИдТипаЦены>retail</ИдТипаЦены><ЦенаЗаЕдиницу>1490.50</ЦенаЗаЕдиницу><Валюта>RUB</Валюта></Цена></Цены></Предложение></Предложения></ПакетПредложений></КоммерческаяИнформация>';
        $rows=(new ImportParser())->commerceMl($xml,10,'retail');self::assertSame('id#variant',$rows[0]['external_id']);self::assertSame('5',$rows[0]['on_hand']);self::assertSame('1490.50',$rows[0]['price']);
    }
    public function testDtdRejected(): void { $this->expectException(\DomainException::class);(new ImportParser())->commerceMl('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>',10); }
    public function testBrokenXmlRejected(): void { $this->expectException(\DomainException::class);(new ImportParser())->commerceMl('<КоммерческаяИнформация ВерсияСхемы="2.10"><x>',10); }
    public function testNoSilentImportOfProductDescriptions(): void { $this->expectException(\DomainException::class);(new ImportParser())->commerceMl('<КоммерческаяИнформация ВерсияСхемы="2.10"><Каталог><Товары><Товар><Ид>x</Ид></Товар></Товары></Каталог></КоммерческаяИнформация>',10); }
    public function testLimitsAreServerSide(): void { self::assertSame(500,CommerceJobs::rowLimit('free'));self::assertSame(3000,CommerceJobs::rowLimit('start'));self::assertSame(10000,CommerceJobs::rowLimit('business'));self::assertSame(1,NotificationRecipients::limit('free'));self::assertSame(1,NotificationRecipients::limit('start'));self::assertSame(2,NotificationRecipients::limit('business')); }
}
