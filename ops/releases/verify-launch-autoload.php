<?php

declare(strict_types=1);

$oldRoot = $argv[1];
$newRoot = $argv[2];
$old = require $oldRoot.'/vendor/composer/autoload_classmap.php';
$new = require $newRoot.'/vendor/composer/autoload_classmap.php';
$expected = [
    'App\\Tenant\\Application\\Dto\\StoreLaunchProgress' => $newRoot.'/src/Tenant/Application/Dto/StoreLaunchProgress.php',
    'App\\Tenant\\Presentation\\Twig\\StoreLaunchExtension' => $newRoot.'/src/Tenant/Presentation/Twig/StoreLaunchExtension.php',
];
$added = array_diff_key($new, $old);
if ($added !== $expected || array_diff_key($old, $new) !== []) throw new RuntimeException('Autoload changes are not the exact two new launch classes.');
foreach ($old as $class => $file) {
    if (str_replace($oldRoot, '<app>', $file) !== str_replace($newRoot, '<app>', $new[$class])) throw new RuntimeException('Existing class mapping changed.');
}
echo "PASS authoritative class map: exactly two new launch classes; existing dependency mappings unchanged\n";
