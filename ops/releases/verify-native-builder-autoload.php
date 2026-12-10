<?php

declare(strict_types=1);

function nativeBuilderRoot(string $root): string
{
    $resolved = realpath($root);
    if ($resolved === false) throw new RuntimeException('Application root does not exist');
    return rtrim(str_replace('\\', '/', $resolved), '/');
}

function nativeBuilderNormalize(mixed $value, string $root): mixed
{
    if (is_array($value)) return array_map(static fn ($item) => nativeBuilderNormalize($item, $root), $value);
    if (is_string($value)) {
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = str_replace('\\', '/', $value);
            if ($path === $root || str_starts_with($path, $root.'/')) $value = $path;
        }
        if ($value === $root) return '<app>';
        if (str_starts_with($value, $root.'/')) {
            // Composer static paths can contain /vendor/composer/../../ without
            // the baseline source tree being mounted for realpath().
            $segments = [];
            foreach (explode('/', substr($value, strlen($root) + 1)) as $segment) {
                if ($segment === '' || $segment === '.') continue;
                if ($segment === '..') {
                    if ($segments === []) throw new RuntimeException('Autoload path escapes application root');
                    array_pop($segments);
                } else $segments[] = $segment;
            }
            return '<app>'.($segments === [] ? '' : '/'.implode('/', $segments));
        }
    }
    return $value;
}

function nativeBuilderStaticSnapshot(string $root): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--static-snapshot', $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot inspect Composer static map');
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('Cannot inspect Composer static map: '.$error.$output);
    $serialized = base64_decode($output, true);
    $snapshot = $serialized === false ? false : @unserialize($serialized, ['allowed_classes' => false]);
    if (!is_array($snapshot)) throw new RuntimeException('Invalid Composer static snapshot');
    return $snapshot;
}

if (($argv[1] ?? '') === '--static-snapshot') {
    $root = nativeBuilderRoot($argv[2] ?? '');
    $before = get_declared_classes();
    require $root.'/vendor/composer/autoload_static.php';
    $classes = array_values(array_diff(get_declared_classes(), $before));
    if (count($classes) !== 1 || !str_starts_with($classes[0], 'Composer\\Autoload\\ComposerStaticInit')) throw new RuntimeException('Unexpected Composer static class');
    $properties = (new ReflectionClass($classes[0]))->getStaticProperties();
    if (!isset($properties['classMap']) || !is_array($properties['classMap'])) throw new RuntimeException('Composer static class map is missing');
    echo base64_encode(serialize(nativeBuilderNormalize($properties, $root)));
    exit;
}

if (count($argv) !== 3) throw new RuntimeException('Usage: verify-native-builder-autoload.php BASELINE_ROOT CANDIDATE_ROOT');
$oldRoot = nativeBuilderRoot($argv[1]); $newRoot = nativeBuilderRoot($argv[2]);
if ($oldRoot === $newRoot) throw new RuntimeException('Baseline and candidate must be different directories');
$old = require $oldRoot.'/vendor/composer/autoload_classmap.php';
$new = require $newRoot.'/vendor/composer/autoload_classmap.php';
if (!is_array($old) || !is_array($new)) throw new RuntimeException('Invalid Composer class map');
$paths = [
    'App\\Tenant\\Application\\Service\\NativeFlowerKitComposition' => 'src/Tenant/Application/Service/NativeFlowerKitComposition.php',
    'App\\Tenant\\Application\\Service\\NativeMediaElementNormalizer' => 'src/Tenant/Application/Service/NativeMediaElementNormalizer.php',
    'App\\Tenant\\Application\\Service\\LegacyThemeLayoutConverter' => 'src/Tenant/Application/Service/LegacyThemeLayoutConverter.php',
];
$added = array_diff_key($new, $old); ksort($added);
$expected = [];
foreach ($paths as $class => $file) $expected[$class] = $newRoot.'/'.$file;
ksort($expected);
if ($added !== $expected || array_diff_key($old, $new) !== []) throw new RuntimeException('Unexpected classmap delta');
foreach ($old as $class => $file) {
    if (nativeBuilderNormalize($file, $oldRoot) !== nativeBuilderNormalize($new[$class], $newRoot)) throw new RuntimeException('Existing class mapping changed: '.$class);
}

$oldStatic = nativeBuilderStaticSnapshot($oldRoot); $newStatic = nativeBuilderStaticSnapshot($newRoot);
foreach ([[$old, $oldStatic, $oldRoot], [$new, $newStatic, $newRoot]] as [$map, $static, $root]) {
    $map = nativeBuilderNormalize($map, $root); $staticMap = $static['classMap'];
    ksort($map); ksort($staticMap);
    if ($map !== $staticMap) throw new RuntimeException('Static and standalone Composer class maps differ');
}
unset($oldStatic['classMap'], $newStatic['classMap']);
if ($oldStatic !== $newStatic) throw new RuntimeException('Existing Composer static configuration changed');

$inventory = static function (string $root): array {
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/vendor', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
        if ($file->isLink()) throw new RuntimeException('Vendor symlink rejected');
        if ($file->isFile()) $files[substr($file->getPathname(), strlen($root) + 1)] = hash_file('sha256', $file->getPathname());
    }
    ksort($files);
    return $files;
};
$a = $inventory($oldRoot); $b = $inventory($newRoot);
if (array_keys($a) !== array_keys($b)) throw new RuntimeException('Vendor file set changed');
$changes = [];
foreach ($a as $file => $hash) if ($hash !== $b[$file]) $changes[] = $file;
if ($changes !== ['vendor/composer/autoload_classmap.php', 'vendor/composer/autoload_static.php']) throw new RuntimeException('Unexpected vendor changes: '.json_encode($changes));
$loader = require $newRoot.'/vendor/autoload.php';
if (!$loader instanceof Composer\Autoload\ClassLoader || !$loader->isClassMapAuthoritative()) throw new RuntimeException('Authoritative Composer loader required');
foreach ($paths as $class => $file) {
    if (!class_exists($class) || str_replace('\\', '/', (new ReflectionClass($class))->getFileName()) !== $newRoot.'/'.$file) throw new RuntimeException('New class not loadable: '.$class);
}
echo 'PASS exactly three native builder classes in both classmaps; two generated autoload files; all dependencies and existing mappings unchanged'.PHP_EOL;
