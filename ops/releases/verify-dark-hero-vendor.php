<?php
declare(strict_types=1);
[$script,$oldRoot,$newRoot,$filesPath,$unchangedPath,$hostRoot]=$argv;
$expected=['league/uri'=>'7.10.1','league/uri-interfaces'=>'7.10.1','masterminds/html5'=>'2.12.0','symfony/html-sanitizer'=>'v7.4.25'];
$lock=static function(string $root):array{$data=json_decode(file_get_contents($root.'/composer.lock'),true,512,JSON_THROW_ON_ERROR);$items=[];foreach(array_merge($data['packages'],$data['packages-dev']??[]) as $item)$items[$item['name']]=$item;return $items;};
$oldLock=$lock($oldRoot);$newLock=$lock($newRoot);$added=array_diff_key($newLock,$oldLock);ksort($added);
if(array_keys($added)!==array_keys($expected)||array_diff_key($oldLock,$newLock)!==[])throw new RuntimeException('Unexpected dependency additions/removals');
foreach($expected as $name=>$version)if($added[$name]['version']!==$version)throw new RuntimeException('Dependency version differs');
foreach($oldLock as $name=>$package)if($package!==$newLock[$name])throw new RuntimeException('Existing lock package changed: '.$name);
$inventory=static function(string $root):array{$result=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/vendor',FilesystemIterator::SKIP_DOTS)) as $file){if($file->isLink())throw new RuntimeException('Vendor symlink rejected');if(!$file->isFile())continue;$relative=substr($file->getPathname(),strlen($root.'/vendor/'));if(strpbrk($relative,"\r\n")!==false)throw new RuntimeException('Invalid vendor path');$result[$relative]=hash_file('sha256',$file->getPathname());}ksort($result);return $result;};
$oldFiles=$inventory($oldRoot);$newFiles=$inventory($newRoot);
$metadata=['autoload.php','composer/autoload_classmap.php','composer/autoload_static.php','composer/autoload_psr4.php','composer/autoload_namespaces.php','composer/autoload_real.php','composer/autoload_files.php','composer/installed.json','composer/installed.php','composer/platform_check.php'];
$prefixes=['league/uri/','league/uri-interfaces/','masterminds/html5/','symfony/html-sanitizer/'];
$isNewPackage=static function(string $file)use($prefixes):bool{foreach($prefixes as $prefix)if(str_starts_with($file,$prefix))return true;return false;};
$files=[];$unchanged=[];
foreach($oldFiles as $file=>$hash){if(!isset($newFiles[$file]))throw new RuntimeException('Existing vendor file removed: '.$file);if($newFiles[$file]!==$hash){if(!in_array($file,$metadata,true))throw new RuntimeException('Existing vendor code changed: '.$file);$files[]='backend/vendor/'.$file;}else $unchanged[]=$hash.'  '.$hostRoot.'/vendor/'.$file;}
foreach(array_diff_key($newFiles,$oldFiles) as $file=>$hash){if(!$isNewPackage($file)&&!in_array($file,$metadata,true))throw new RuntimeException('Unexpected new vendor file: '.$file);$files[]='backend/vendor/'.$file;}
$oldMap=require $oldRoot.'/vendor/composer/autoload_classmap.php';$newMap=require $newRoot.'/vendor/composer/autoload_classmap.php';
if(count($oldMap)!==5591||array_diff_key($oldMap,$newMap)!==[])throw new RuntimeException('Baseline classmap differs');
foreach($oldMap as $class=>$file)if(str_replace($oldRoot,'<app>',$file)!==str_replace($newRoot,'<app>',$newMap[$class]))throw new RuntimeException('Existing class mapping changed');
$newClasses=array_diff_key($newMap,$oldMap);if($newClasses===[])throw new RuntimeException('New classes absent');
if(($newClasses['App\\Tenant\\Presentation\\Twig\\StoreDesignExtension']??null)!==$newRoot.'/src/Tenant/Presentation/Twig/StoreDesignExtension.php')throw new RuntimeException('Design extension missing');
foreach($newClasses as $class=>$file)if($class!=='App\\Tenant\\Presentation\\Twig\\StoreDesignExtension'&&!$isNewPackage(substr($file,strlen($newRoot.'/vendor/'))))throw new RuntimeException('Unexpected new class: '.$class);
require $newRoot.'/vendor/autoload.php';
$sanitizer=new Symfony\Component\HtmlSanitizer\HtmlSanitizer((new Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig())->allowSafeElements());
$html=$sanitizer->sanitize('<b>OK</b><script>alert(1)</script><a href="javascript:alert(1)">Link</a>');
if(!str_contains($html,'<b>OK</b>')||preg_match('/<script|javascript:/i',$html))throw new RuntimeException('Sanitizer smoke failed');
sort($files);file_put_contents($filesPath,implode("\n",$files)."\n");file_put_contents($unchangedPath,implode("\n",$unchanged)."\n");
echo json_encode(['added_packages'=>$expected,'changed_or_added_vendor_files'=>count($files),'unchanged_vendor_files'=>count($unchanged),'old_classes'=>count($oldMap),'new_classes'=>count($newMap),'sanitizer_smoke'=>true],JSON_THROW_ON_ERROR)."\n";
