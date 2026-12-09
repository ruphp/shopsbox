<?php
declare(strict_types=1);
$oldRoot = $argv[1]; $newRoot = $argv[2];
$old = require $oldRoot.'/vendor/composer/autoload_classmap.php';
$new = require $newRoot.'/vendor/composer/autoload_classmap.php';
if (array_diff_key($old, $new) !== []) throw new RuntimeException('Existing classes removed');
foreach ($old as $class => $file) if (str_replace($oldRoot, '<app>', $file) !== str_replace($newRoot, '<app>', $new[$class])) throw new RuntimeException('Existing mapping changed');
$added = array_diff_key($new, $old);
foreach ($added as $class => $file) {
    $expected = $newRoot.'/src/'.str_replace('\\', '/', substr($class, 4)).'.php';
    if (!str_starts_with($class, 'App\\') || $file !== $expected || !is_file($file)) throw new RuntimeException('Unexpected class map addition');
}
$loader = require $newRoot.'/vendor/autoload.php';
if (!$loader->isClassMapAuthoritative()) throw new RuntimeException('Authoritative loader required');
foreach ($added as $class => $file) if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) throw new RuntimeException('New class unavailable');
echo 'PASS '.count($added)." new application classes; existing mappings unchanged\n";
