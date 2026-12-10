<?php

declare(strict_types=1);

$verifier = dirname(__DIR__).'/verify-native-builder-autoload.php';
$sandbox = sys_get_temp_dir().'/native-builder-autoload-'.bin2hex(random_bytes(8));
mkdir($sandbox, 0700);
$classes = [
    'App\\Tenant\\Application\\Service\\NativeFlowerKitComposition',
    'App\\Tenant\\Application\\Service\\NativeMediaElementNormalizer',
    'App\\Tenant\\Application\\Service\\LegacyThemeLayoutConverter',
];
$write = static function (string $file, string $content): void {
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0700, true);
    file_put_contents($file, $content);
};
$classPath = static fn (string $class): string => 'src/'.str_replace('\\', '/', substr($class, 4)).'.php';
$writeMaps = static function (string $root, array $map, ?array $staticMap = null, ?array $prefixDirs = null, ?array $prefixLengths = null) use ($write): void {
    ksort($map);
    $write($root.'/vendor/composer/autoload_classmap.php', '<?php return '.var_export($map, true).';');
    $write($root.'/vendor/composer/autoload_static.php', '<?php namespace Composer\\Autoload; class ComposerStaticInitFixture { public static $classMap = '.var_export($staticMap ?? $map, true).'; public static $prefixDirsPsr4 = '.var_export($prefixDirs ?? ['App\\' => [$root.'/src']], true).'; public static $prefixLengthsPsr4 = '.var_export($prefixLengths ?? ['A' => ['App\\' => 4]], true).'; }');
};
$writeRelativeStatic = static function (string $root, string $binaryMarker = "\xFF\x00opaque\\value") use ($write): void {
    $map = require $root.'/vendor/composer/autoload_classmap.php';
    $entries = [];
    foreach ($map as $class => $file) $entries[] = var_export($class, true)." => __DIR__.'/../..'.".var_export(substr($file, strlen($root)), true);
    $prefixLengths = ['A' => ['App\\' => 4], "\xC3" => ["\xC3\x80\\Fixture\\" => 11]];
    $prefixDirs = "['App\\\\' => [__DIR__.'/../..'.'/src'], ".var_export("\xC3\x80\\Fixture\\", true)." => [__DIR__.'/../..'.'/vendor/dependency']]";
    $write($root.'/vendor/composer/autoload_static.php', '<?php namespace Composer\\Autoload; class ComposerStaticInitFixture { public static $classMap = ['.implode(',', $entries).']; public static $prefixDirsPsr4 = '.$prefixDirs.'; public static $prefixLengthsPsr4 = '.var_export($prefixLengths, true).'; public static $binaryMarker = '.var_export($binaryMarker, true).'; }');
};
$fixture = static function (string $name) use ($sandbox, $classes, $write, $classPath, $writeMaps): array {
    $old = $sandbox.'/'.$name.'/old'; $new = $sandbox.'/'.$name.'/new';
    foreach ([$old, $new] as $root) {
        $write($root.'/vendor/autoload.php', '<?php require __DIR__."/composer/ClassLoader.php"; $loader = new Composer\\Autoload\\ClassLoader(require __DIR__."/composer/autoload_classmap.php"); $loader->register(); return $loader;');
        $write($root.'/vendor/composer/ClassLoader.php', '<?php namespace Composer\\Autoload; class ClassLoader { public function __construct(private array $map) {} public function isClassMapAuthoritative(): bool { return true; } public function register(): void { spl_autoload_register(function(string $class): void { if (isset($this->map[$class]) && is_file($this->map[$class])) require $this->map[$class]; }); } }');
        $write($root.'/vendor/dependency/library.php', '<?php // identical dependency');
        $write($root.'/src/Existing.php', '<?php namespace App; class Existing {}');
        $map = ['App\\Existing' => $root.'/src/Existing.php'];
        if ($root === $new) foreach ($classes as $class) {
            $map[$class] = $root.'/'.$classPath($class);
            $short = substr($class, strrpos($class, '\\') + 1);
            $write($map[$class], '<?php namespace App\\Tenant\\Application\\Service; final class '.$short.' {}');
        }
        $writeMaps($root, $map);
    }
    return [$old, $new];
};
$run = static function (string $name, callable $mutate, ?string $expectedError = null) use ($fixture, $verifier): void {
    [$old, $new] = $fixture($name);
    $mutate($old, $new);
    $process = proc_open([PHP_BINARY, $verifier, $old, $new], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start verifier test');
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($expectedError === null ? ($status !== 0 || !str_contains($output, 'PASS exactly three')) : ($status === 0 || !str_contains($output.$error, $expectedError))) throw new RuntimeException($name.' failed: '.$output.$error);
    echo 'PASS '.$name.PHP_EOL;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) $remove($entry->getPathname());
        rmdir($path);
    } else unlink($path);
};
try {
    $run('exact-three-classes', static function (): void {});
    $run('non-utf8-static-keys-preserved', static function ($old, $new) use ($writeMaps): void {
        $lengths = ['A' => ['App\\' => 4], "\xC3" => ["\xC3\x80\\Fixture\\" => 11]];
        if (json_encode($lengths) !== false || json_last_error() !== JSON_ERROR_UTF8) throw new RuntimeException('Fixture must reproduce malformed UTF-8 JSON');
        foreach ([$old, $new] as $root) { $map = require $root.'/vendor/composer/autoload_classmap.php'; $writeMaps($root, $map, null, ['App\\' => [$root.'/src'], "\xFF\\Binary\\" => [$root.'/vendor/dependency']], $lengths); }
    });
    $run('binary-classmap-keys-preserved', static function ($old, $new) use ($writeMaps): void {
        foreach ([$old, $new] as $root) { $map = require $root.'/vendor/composer/autoload_classmap.php'; $map["\xFF\\Existing"] = $root.'/src/Existing.php'; $writeMaps($root, $map); }
    });
    $run('binary-baseline-class-key-change-rejected', static function ($old, $new) use ($writeMaps): void {
        foreach ([$old, $new] as $root) { $map = require $root.'/vendor/composer/autoload_classmap.php'; $map[($root === $old ? "\xFF" : "\xFE").'\\Existing'] = $root.'/src/Existing.php'; $writeMaps($root, $map); }
    }, 'Unexpected classmap delta');
    $run('composer-relative-static-binary-vendor-only-baseline', static function ($old, $new) use ($writeRelativeStatic): void {
        foreach ([$old, $new] as $root) $writeRelativeStatic($root);
        unlink($old.'/src/Existing.php'); rmdir($old.'/src');
    });
    $run('non-utf8-static-key-change-rejected', static function ($old, $new) use ($writeMaps): void {
        foreach ([$old, $new] as $root) { $map = require $root.'/vendor/composer/autoload_classmap.php'; $writeMaps($root, $map, null, null, ["\xC3" => ["\xC3\x80\\Fixture\\" => $root === $old ? 11 : 12]]); }
    }, 'Existing Composer static configuration changed');
    $run('non-utf8-static-value-change-rejected', static function ($old, $new) use ($writeRelativeStatic): void {
        $writeRelativeStatic($old, "\xFF\x00opaque\\value"); $writeRelativeStatic($new, "\xFE\x00opaque\\value");
    }, 'Existing Composer static configuration changed');
    $run('relative-static-existing-mapping-change-rejected', static function ($old, $new) use ($writeRelativeStatic, $write): void {
        foreach ([$old, $new] as $root) $writeRelativeStatic($root);
        $file = $new.'/vendor/composer/autoload_static.php'; $write($file, str_replace("'/src/Existing.php'", "'/src/Moved.php'", file_get_contents($file)));
    }, 'Static and standalone Composer class maps differ');
    $run('root-escaping-static-path-rejected', static function ($old, $new) use ($writeMaps): void {
        $map = require $new.'/vendor/composer/autoload_classmap.php'; $static = $map; $static['App\\Existing'] = $new.'/vendor/composer/../../../src/Existing.php'; $writeMaps($new, $map, $static);
    }, 'Autoload path escapes application root');
    $run('root-escaping-baseline-mapping-rejected', static function ($old, $new) use ($writeMaps): void {
        $map = require $old.'/vendor/composer/autoload_classmap.php'; $map['App\\Existing'] = $old.'/../elsewhere.php'; $writeMaps($old, $map);
    }, 'Autoload path escapes application root');
    $run('extra-class-rejected', static function ($old, $new) use ($writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; $map['App\\Catalog\\Seo'] = $new.'/src/Catalog/Seo.php'; $writeMaps($new, $map); }, 'Unexpected classmap delta');
    $run('missing-converter-rejected', static function ($old, $new) use ($classes, $writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; unset($map[$classes[2]]); $writeMaps($new, $map); }, 'Unexpected classmap delta');
    $run('removed-baseline-class-rejected', static function ($old, $new) use ($writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; unset($map['App\\Existing']); $writeMaps($new, $map); }, 'Unexpected classmap delta');
    $run('changed-baseline-mapping-rejected', static function ($old, $new) use ($writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; $map['App\\Existing'] = $new.'/src/Elsewhere.php'; $writeMaps($new, $map); }, 'Existing class mapping changed');
    $run('wrong-new-mapping-rejected', static function ($old, $new) use ($classes, $writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; $map[$classes[0]] = $new.'/src/Wrong.php'; $writeMaps($new, $map); }, 'Unexpected classmap delta');
    $run('static-only-class-rejected', static function ($old, $new) use ($writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; $static = $map + ['App\\Extra' => $new.'/src/Extra.php']; $writeMaps($new, $map, $static); }, 'Static and standalone Composer class maps differ');
    $run('static-prefix-change-rejected', static function ($old, $new) use ($writeMaps): void { $map = require $new.'/vendor/composer/autoload_classmap.php'; $writeMaps($new, $map, null, ['App\\' => [$new.'/elsewhere']]); }, 'Existing Composer static configuration changed');
    $run('dependency-change-rejected', static function ($old, $new) use ($write): void { $write($new.'/vendor/dependency/library.php', '<?php // changed'); }, 'Unexpected vendor changes');
    $run('vendor-file-added-rejected', static function ($old, $new) use ($write): void { $write($new.'/vendor/dependency/extra.php', '<?php'); }, 'Vendor file set changed');
    $run('vendor-file-removed-rejected', static function ($old, $new): void { unlink($new.'/vendor/dependency/library.php'); }, 'Vendor file set changed');
    $run('unloadable-class-rejected', static function ($old, $new) use ($classes, $classPath): void { unlink($new.'/'.$classPath($classes[1])); }, 'New class not loadable');
    $run('non-authoritative-loader-rejected', static function ($old, $new) use ($write): void { foreach ([$old, $new] as $root) { $file = $root.'/vendor/composer/ClassLoader.php'; $write($file, str_replace('return true;', 'return false;', file_get_contents($file))); } }, 'Authoritative Composer loader required');
    $run('vendor-symlink-rejected', static function ($old, $new): void { symlink($new.'/vendor/dependency/library.php', $new.'/vendor/dependency/link.php'); }, 'Vendor symlink rejected');
} finally { $remove($sandbox); }
