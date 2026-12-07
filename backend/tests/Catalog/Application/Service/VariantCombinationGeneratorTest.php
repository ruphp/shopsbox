<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Application\Service;

use App\Catalog\Application\Service\VariantCombinationGenerator;
use PHPUnit\Framework\TestCase;

final class VariantCombinationGeneratorTest extends TestCase
{
    public function testCartesianProductAndExistingCombinations(): void
    {
        $groups = [
            ['name'=>'Цвет','values'=>[['id'=>'white','value'=>'Белый'],['id'=>'black','value'=>'Чёрный']]],
            ['name'=>'Размер','values'=>[['id'=>'m','value'=>'M'],['id'=>'l','value'=>'L']]],
            ['name'=>'Материал','values'=>[['id'=>'cotton','value'=>'Хлопок'],['id'=>'linen','value'=>'Лён']]],
        ];
        $preview = (new VariantCombinationGenerator())->batch($groups, [['optionValueIds'=>['cotton','m','white']],['optionValueIds'=>['m','white','cotton']]]);
        self::assertSame(8, $preview['total']);self::assertSame(1, $preview['existing']);self::assertCount(7, $preview['missing']);
        self::assertSame('Белый / M / Лён', $preview['missing'][0]['name']);
        self::assertSame(['white','m','linen'], $preview['missing'][0]['optionValueIds']);
    }

    public function testRefusesEmptyValuesAndLongNames(): void
    {
        foreach ([[],[['name'=>'Цвет','values'=>[]]],[['name'=>'Размер','values'=>[['id'=>'x','value'=>str_repeat('X',121)]]]]] as $groups) {
            try {(new VariantCombinationGenerator())->batch($groups,[]);self::fail('Invalid configuration accepted');}
            catch (\InvalidArgumentException $error) {self::assertNotSame('', $error->getMessage());}
        }
    }

    public function testAllExistingCombinationsAreSkipped(): void
    {
        $groups=[['name'=>'Размер','values'=>[['id'=>'m','value'=>'M']]]];
        self::assertSame(['total'=>1,'existing'=>1,'missing'=>[]],(new VariantCombinationGenerator())->batch($groups,[['optionValueIds'=>['m']]]));
    }

    public function testLargeCartesianProductsAreEnumeratedOnlyInSmallBatches(): void
    {
        $groups=[];for($i=0;$i<4;$i++)$groups[]=['name'=>'P'.$i,'values'=>[['id'=>$i.'a','value'=>'A'],['id'=>$i.'b','value'=>'B'],['id'=>$i.'c','value'=>'C']]];
        $batch=(new VariantCombinationGenerator())->batch($groups,[]);
        self::assertSame(81,$batch['total']);self::assertCount(20,$batch['missing']);
        self::assertCount(3,(new VariantCombinationGenerator())->batch($groups,[],3)['missing']);
        $groups=array_merge($groups,$groups,$groups,$groups,$groups);
        self::assertCount(20,(new VariantCombinationGenerator())->batch($groups,[])['missing']);
    }
}
