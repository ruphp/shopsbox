<?php
declare(strict_types=1);
$oldRoot=$argv[1];$newRoot=$argv[2];$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected=['App\\Commerce\\Dashboard\\StoreDashboard'=>$newRoot.'/src/Commerce/Dashboard/StoreDashboard.php','App\\Tenant\\Application\\Service\\StoreLaunchFlow'=>$newRoot.'/src/Tenant/Application/Service/StoreLaunchFlow.php'];
$added=array_diff_key($new,$old);ksort($added);ksort($expected);if($added!==$expected||array_diff_key($old,$new)!==[])throw new RuntimeException('Unexpected class map additions/removals');
foreach($old as$class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class]))throw new RuntimeException('Existing mapping changed');
$loader=require $newRoot.'/vendor/autoload.php';if(!$loader->isClassMapAuthoritative()||!class_exists('App\\Commerce\\Dashboard\\StoreDashboard')||!class_exists('App\\Tenant\\Application\\Service\\StoreLaunchFlow'))throw new RuntimeException('Authoritative loader does not resolve overview classes');
echo "PASS exactly two new overview classes, all existing mappings unchanged\n";
