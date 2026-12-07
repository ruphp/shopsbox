<?php
declare(strict_types=1);
$oldRoot=$argv[1];$newRoot=$argv[2];$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected=['App\\Tenant\\Application\\Service\\StoreStylePresets'=>$newRoot.'/src/Tenant/Application/Service/StoreStylePresets.php'];
if(array_diff_key($new,$old)!==$expected||array_diff_key($old,$new)!==[])throw new RuntimeException('Unexpected classmap additions/removals');
foreach($old as $class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class]))throw new RuntimeException('Existing class mapping changed');
require $newRoot.'/vendor/autoload.php';
if(count(App\Tenant\Application\Service\StoreStylePresets::all())!==10)throw new RuntimeException('Ten styles required');
echo "PASS exactly one new application class; existing mappings unchanged; ten style presets\n";
