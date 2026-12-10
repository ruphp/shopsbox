<?php

declare(strict_types=1);

if (!isset($nativeBuilderApply) || !is_string($nativeBuilderApply)) throw new RuntimeException('Generated apply script required');
$sandbox = sys_get_temp_dir().'/native-builder-maintenance-'.bin2hex(random_bytes(8));
mkdir($sandbox, 0700);
$base = '015c45e2bb5f74d4a67ad4cbddb007002faa4a3c'; $commit = str_repeat('a', 40);
$write = static function (string $file, string $content): void {
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0700, true);
    file_put_contents($file, $content);
};
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$stubs = <<<'BASH'
trace(){ printf '%s\n' "$*" >> "$QA_SANDBOX/events"; }
flag_owned(){ test -f "$app/var/editor-maintenance.flag" && printf '%s\n' "$commit" | cmp -s - "$app/var/editor-maintenance.flag"; }
g(){
 case "$1" in
  rev-parse) cat "$QA_SANDBOX/ref";;
  update-ref) test "$(cat "$QA_SANDBOX/ref")" = "$4";printf '%s\n' "$3" > "$QA_SANDBOX/ref";trace "ref:$3";;
  *) return 71;;
 esac
}
tree(){
 trace "tree:$1"
 if test "$1" = "$commit";then
  test "$FAILURE" != tree || return 1
  test "$(cat "$root/backend/public/asset.css")" = candidate
  test -f "$root/backend/src/Native.php"
  test "$(cat "$app/vendor/composer/autoload_classmap.php")" = candidate-map
 else
  test "$(cat "$root/backend/public/asset.css")" = baseline
  test ! -e "$root/backend/src/Native.php"
  test "$(cat "$app/vendor/composer/autoload_classmap.php")" = baseline-map
 fi
}
publish(){
 flag_owned || { trace 'WRITE_WITHOUT_OWN_FLAG';return 72; }
 trace "publish:$1"
 if [[ "$1" == "$stage/backup/"* ]] && test "$FAILURE" = rollback_publish;then return 1;fi
 mkdir -p "$(dirname "$root/$2")"
 cp "$1" "$root/$2"
 if [[ "$1" == "$stage/candidate/"* ]] && test "$FAILURE" = signal;then kill -TERM $$;fi
 if [[ "$1" == "$stage/candidate/"* ]] && [[ "$2" == */asset.css ]] && [[ "$FAILURE" = publish || "$FAILURE" = rollback_publish || "$FAILURE" = rollback_cache || "$FAILURE" = rollback_health ]];then return 1;fi
}
console(){
 trace "console:$*"
 if test "$1" = cache:clear && test "$FAILURE" = rollback_cache;then return 1;fi
}
sha256sum(){
 command sha256sum "$@" || return $?
 if test "$1" = -c && test "$2" = "$stage/autoload-before.sha256";then
  case "$FAILURE" in
   collision) printf 'foreign\n' > "$app/var/editor-maintenance.flag";;
   collision_same) printf '%s\n' "$commit" > "$app/var/editor-maintenance.flag";;
  esac
 fi
 return 0
}
rm(){
 local arg
 for arg in "$@";do
  if test "$arg" = "$app/var/editor-maintenance.flag";then flag_owned || return 73;trace 'flag:off';fi
 done
 command rm "$@"
}
curl(){
 local url="${@: -1}" body=/dev/null prior='' arg
 for arg in "$@";do if test "$prior" = -o;then body=$arg;fi;prior=$arg;done
 if [[ "$url" == http://127.0.0.1:8082/* ]];then
  [[ "$*" == *'Host: shopsbox.ru'* ]] || return 74
  flag_owned || return 75
  trace "health:$url"
  if [[ "$url" == */register ]];then
   if test "$FAILURE" = transport && test "$(cat "$root/backend/public/asset.css")" = candidate;then return 7;fi
   if test "$FAILURE" = bypass && test "$(cat "$root/backend/public/asset.css")" = candidate;then printf 500;return;fi
   if test "$FAILURE" = rollback_health && test "$(cat "$root/backend/public/asset.css")" = baseline;then printf 500;return;fi
  elif [[ "$url" == */templates/demo/* ]];then
   if test "$FAILURE" = demo_status;then printf 500;return;fi
   if test "$FAILURE" = demo_body;then printf '<h2>Not the native demo</h2>' > "$body";else printf '<main><section data-layout-section="intro"><h1>Native demo</h1></section></main>' > "$body";fi
  elif [[ "$url" == */assets/* ]];then
   if test "$FAILURE" = asset_status;then printf 404;return;fi
   if test "$FAILURE" = asset_bytes;then printf stale > "$body";else cp "$app/public${url#http://127.0.0.1:8082}" "$body";fi
  else return 76
  fi
  if test "$FAILURE" = foreign_before_off && [[ "$url" == */assets/storefront-compositions.js ]];then printf 'foreign\n' > "$app/var/editor-maintenance.flag";fi
  printf 200
 elif test "$url" = https://shopsbox.ru/register;then
  trace 'health:https'
  test ! -e "$app/var/editor-maintenance.flag" || return 77
  if test "$FAILURE" = https && test "$(cat "$root/backend/public/asset.css")" = candidate;then printf 500;return;fi
  if test "$FAILURE" = https_all;then printf 500;return;fi
  printf 200
 else return 78
 fi
}
docker(){
 trace 'docker'
 if [[ "$*" == *'php -r '* ]];then php -r "${@: -1}";return;fi
 if [[ "$*" == *'/dev/stdin'* ]];then cat >/dev/null;printf candidate-release > "$app/var/deployed-release.json";fi
}
BASH;
$run = static function (string $failure, string $expected) use ($sandbox, $base, $commit, $write, $assert, $stubs, $nativeBuilderApply): void {
    $case = $sandbox.'/'.$failure; $root = $case.'/runtime'; $app = $root.'/backend';
    $stage = $case.'/shopsbox-native-builder-'.substr($commit, 0, 12);
    foreach (['backend/public/asset.css' => 'baseline', 'backend/vendor/composer/autoload_classmap.php' => 'baseline-map', 'backend/vendor/composer/autoload_static.php' => 'baseline-static'] as $file => $value) {
        $write($root.'/'.$file, $value); $write($stage.'/backup/'.$file, $value);
        $write($stage.'/candidate/'.$file, str_replace('baseline', 'candidate', $value));
    }
    $write($stage.'/candidate/backend/src/Native.php', '<?php // native');
    $write($app.'/var/deployed-release.json', 'baseline-release');
    $write($stage.'/backup/deployed-release.json', 'baseline-release');
    $write($stage.'/backup.tar.gz', 'mock-backup');
    $write($case.'/ref', $base."\n");
    $write($app.'/.env.local', 'protected');
    $write($stage.'/backup/protected.sha256', hash_file('sha256', $app.'/.env.local').'  '.$app."/.env.local\n");
    $autoload = '';
    foreach (['autoload_classmap.php', 'autoload_static.php'] as $file) $autoload .= hash_file('sha256', $app.'/vendor/composer/'.$file).'  '.$app.'/vendor/composer/'.$file."\n";
    $write($stage.'/autoload-before.sha256', $autoload);
    foreach (['layout-media-elements.css', 'storefront-compositions.css', 'storefront-compositions.js'] as $asset) $write($app.'/public/assets/'.$asset, 'exact-'.$asset);
    if ($failure === 'protected') $write($app.'/.env.local', 'changed');
    if ($failure === 'autoload') $write($app.'/vendor/composer/autoload_static.php', 'changed');
    if ($failure === 'preexisting') $write($app.'/var/editor-maintenance.flag', "foreign\n");
    $script = str_replace('root=/srv/apps/shopsbox app=/srv/apps/shopsbox/backend repo=/srv/repos/shopsbox.git', 'root='.escapeshellarg($root).' app='.escapeshellarg($app).' repo='.escapeshellarg($case.'/repo.git'), $nativeBuilderApply);
    $script = str_replace('"/root/$prefix-', '"'.$case.'/$prefix-', $script);
    $script = str_replace('exec 9>', $stubs."\nexec 9>", $script, $injections);
    $assert($injections === 1, 'Expected one mock command boundary');
    $process = proc_open(['/bin/bash', '-s', '--', $stage, $commit, $base, 'shopsbox-native-builder'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), ['QA_SANDBOX' => $case, 'FAILURE' => $failure]));
    if (!is_resource($process)) throw new RuntimeException('Cannot start local Bash mock');
    fwrite($pipes[0], $script); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
    $events = is_file($case.'/events') ? file_get_contents($case.'/events') : '';
    $details = $failure.': '.$out.$err."\n".$events;
    $assert(!str_contains($events, 'WRITE_WITHOUT_OWN_FLAG'), $details);
    $assert($failure === 'success' ? $status === 0 : $status !== 0, $details);
    $flag = $app.'/var/editor-maintenance.flag';
    if ($expected === 'open') $assert(!file_exists($flag), $details);
    else $assert(is_file($flag) && file_get_contents($flag) === ($expected === 'foreign' ? "foreign\n" : $commit."\n"), $details);
    if ($failure === 'success') {
        $assert(trim(file_get_contents($case.'/ref')) === $commit, $details);
        $assert(file_get_contents($app.'/var/deployed-release.json') === 'candidate-release', $details);
        $refAt = strpos($events, 'ref:'.$commit); $offAt = strpos($events, 'flag:off');
        foreach (['market', 'mosaic', 'atelier', 'collections', 'story'] as $name) $assert(($at = strpos($events, 'health:http://127.0.0.1:8082/templates/demo/flowers--flower-'.$name)) !== false && $at < $refAt, $details);
        foreach (['layout-media-elements.css', 'storefront-compositions.css', 'storefront-compositions.js'] as $asset) $assert(($at = strpos($events, 'health:http://127.0.0.1:8082/assets/'.$asset)) !== false && $at < $refAt, $details);
        $assert($refAt < $offAt && $offAt < strpos($events, 'health:https'), $details);
    } elseif (in_array($failure, ['protected', 'autoload', 'preexisting', 'collision', 'collision_same'], true)) {
        $assert(!str_contains($events, 'publish:'), $details);
        $assert(!str_contains($events, 'flag:off'), $details);
    } elseif ($expected === 'open' || $failure === 'https_all') {
        $assert(trim(file_get_contents($case.'/ref')) === $base, $details);
        $assert(file_get_contents($root.'/backend/public/asset.css') === 'baseline', $details);
        $assert(!is_file($root.'/backend/src/Native.php'), $details);
        $assert(file_get_contents($app.'/vendor/composer/autoload_classmap.php') === 'baseline-map', $details);
        $assert(file_get_contents($app.'/var/deployed-release.json') === 'baseline-release', $details);
    }
    echo 'PASS maintenance '.$failure.' ('.$expected.')'.PHP_EOL;
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) { foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) $remove($entry->getPathname()); rmdir($path); }
    else unlink($path);
};
try {
    foreach (['success' => 'open', 'protected' => 'open', 'autoload' => 'open', 'preexisting' => 'foreign', 'collision' => 'foreign', 'collision_same' => 'owned', 'publish' => 'open', 'signal' => 'open', 'tree' => 'open', 'bypass' => 'open', 'transport' => 'open', 'demo_status' => 'open', 'demo_body' => 'open', 'asset_status' => 'open', 'asset_bytes' => 'open', 'https' => 'open', 'https_all' => 'owned', 'rollback_publish' => 'owned', 'rollback_cache' => 'owned', 'rollback_health' => 'owned', 'foreign_before_off' => 'foreign'] as $failure => $expected) $run($failure, $expected);
} finally { $remove($sandbox); }
