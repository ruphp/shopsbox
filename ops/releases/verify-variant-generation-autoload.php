<?php
declare(strict_types=1);
$oldRoot=$argv[1];$newRoot=$argv[2];$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected=['App\\Catalog\\Application\\Service\\ProductSlug'=>$newRoot.'/src/Catalog/Application/Service/ProductSlug.php','App\\Catalog\\Application\\Service\\VariantCombinationGenerator'=>$newRoot.'/src/Catalog/Application/Service/VariantCombinationGenerator.php'];
if(array_diff_key($new,$old)!==$expected||array_diff_key($old,$new)!==[])throw new RuntimeException('Unexpected classmap additions/removals');
foreach($old as $class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class]))throw new RuntimeException('Existing class mapping changed');
require $newRoot.'/vendor/autoload.php';
if(App\Catalog\Application\Service\ProductSlug::fromName('Китайский чай')!=='kitayskiy-chay')throw new RuntimeException('Production transliteration differs');
$groups=[];for($i=0;$i<4;$i++)$groups[]=['name'=>'P'.$i,'values'=>[['id'=>$i.'a','value'=>'A'],['id'=>$i.'b','value'=>'B'],['id'=>$i.'c','value'=>'C']]];
$batch=(new App\Catalog\Application\Service\VariantCombinationGenerator())->batch($groups,[]);
if($batch['total']!==81||count($batch['missing'])!==20)throw new RuntimeException('Production generator is not bounded');
echo "PASS exactly two new application classes; existing mappings unchanged; production slug and 81-combination/20-batch helpers\n";
