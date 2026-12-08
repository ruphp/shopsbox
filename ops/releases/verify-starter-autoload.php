<?php
declare(strict_types=1);
$oldRoot=$argv[1];$newRoot=$argv[2];$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected=['App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\StoreStarterContent'=>$newRoot.'/src/Tenant/Infrastructure/Persistence/Doctrine/StoreStarterContent.php'];
if(array_diff_key($new,$old)!==$expected||array_diff_key($old,$new)!==[])throw new RuntimeException('Unexpected class map additions/removals');
foreach($old as$class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class]))throw new RuntimeException('Existing mapping changed');
$loader=require $newRoot.'/vendor/autoload.php';if(!$loader->isClassMapAuthoritative()||!class_exists('App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\StoreStarterContent'))throw new RuntimeException('Starter initializer not available');
echo "PASS exactly one new starter initializer; existing class map preserved\n";
