<?php
declare(strict_types=1);
$oldRoot=$argv[1];$newRoot=$argv[2];
$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';
$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected=['App\\Catalog\\Domain\\ProductWeight'=>$newRoot.'/src/Catalog/Domain/ProductWeight.php'];
if (array_diff_key($new,$old)!==$expected || array_diff_key($old,$new)!==[]) throw new RuntimeException('Unexpected autoload additions or removals');
foreach($old as $class=>$file) if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class])) throw new RuntimeException('Existing mapping changed');
echo "PASS exactly one new ProductWeight class; all existing mappings unchanged\n";
