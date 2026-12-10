<?php
declare(strict_types=1);
[$script,$oldRoot,$newRoot]=$argv;
$old=require $oldRoot.'/vendor/composer/autoload_classmap.php';$new=require $newRoot.'/vendor/composer/autoload_classmap.php';
$paths=['App\\Storefront\\Presentation\\Http\\StoreIndexingListener'=>'src/Storefront/Presentation/Http/StoreIndexingListener.php','App\\Tenant\\Infrastructure\\Persistence\\Doctrine\\StoreIndexing'=>'src/Tenant/Infrastructure/Persistence/Doctrine/StoreIndexing.php','App\\Tenant\\Presentation\\Http\\LaunchNavigationGuard'=>'src/Tenant/Presentation/Http/LaunchNavigationGuard.php'];
$added=array_diff_key($new,$old);ksort($added);$expected=[];foreach($paths as $class=>$file)$expected[$class]=$newRoot.'/'.$file;ksort($expected);
if($added!==$expected||array_diff_key($old,$new)!==[])throw new RuntimeException('Unexpected classmap delta');
foreach($old as $class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$new[$class]))throw new RuntimeException('Existing class mapping changed: '.$class);
$inventory=static function(string $root):array{$files=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/vendor',FilesystemIterator::SKIP_DOTS))as$file){if($file->isLink())throw new RuntimeException('Vendor symlink rejected');if($file->isFile())$files[substr($file->getPathname(),strlen($root)+1)]=hash_file('sha256',$file->getPathname());}ksort($files);return $files;};
$a=$inventory($oldRoot);$b=$inventory($newRoot);if(array_keys($a)!==array_keys($b))throw new RuntimeException('Vendor file set changed');
$changes=[];foreach($a as $file=>$hash)if($hash!==$b[$file])$changes[]=$file;
if($changes!==['vendor/composer/autoload_classmap.php','vendor/composer/autoload_static.php'])throw new RuntimeException('Unexpected vendor changes: '.json_encode($changes));
require $newRoot.'/vendor/autoload.php';foreach($paths as $class=>$file)if(!class_exists($class)|| (new ReflectionClass($class))->getFileName()!==$newRoot.'/'.$file)throw new RuntimeException('New class not loadable');
echo 'PASS exactly three new application mappings, two generated autoload files; all dependency files and old mappings unchanged'.PHP_EOL;
