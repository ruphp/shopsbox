<?php
declare(strict_types=1);
$kind = $argv[1]; $args = array_slice($argv, 2); $line = implode(' ', $args);
$file = '/qa/state.json'; $state = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
file_put_contents('/qa/calls.jsonl', json_encode([$kind, ...$args])."\n", FILE_APPEND);
$save = static function () use (&$state, $file): void { file_put_contents($file, json_encode($state, JSON_THROW_ON_ERROR)); };
$fail = static function (string $point) use (&$state, $save): void {
    $failure = getenv('FAILURE');
    if (($failure === $point && !$state['injected']) || ($failure === 'cache-and-rollback' && $point === 'cache')) {
        $state['injected'] = true; $save(); fwrite(STDERR, "Injected $point failure\n"); exit(42);
    }
};
$require = static function (bool $condition): void { if (!$condition) { fwrite(STDERR, 'Unexpected mock command or unsafe order'."\n"); exit(99); } };
if ($kind === 'nginx') { $require($line === '-t'); exit; }
if ($kind === 'systemctl') { $require($line === 'reload nginx'); exit; }
if ($kind === 'curl') {
    $url = end($args); $internal = str_starts_with($url, 'http://127.0.0.1:8082');
    if (!$internal && file_exists('/srv/apps/shopsbox/backend/var/editor-maintenance.flag') && getenv('FAILURE') === 'reload-delay') {
        $state['reload_probes'] = ($state['reload_probes'] ?? 0) + 1; $save();
        if ($state['reload_probes'] <= 2) { echo '200'; exit; }
    }
    if ($internal && getenv('FAILURE') === 'health' && trim(file_get_contents(glob('/root/shopsbox-editor-*/cutover-phase')[0])) === 'verifying') { echo '500'; exit; }
    echo !$internal && file_exists('/srv/apps/shopsbox/backend/var/editor-maintenance.flag') ? '503' : ($state['running'] ? '200' : '502'); exit;
}
$require($kind === 'docker');
if ($args[0] === 'inspect') {
    $require($args[1] === 'projects-shopsbox-1');
    if (str_contains($line, 'StopSignal')) echo 'SIGQUIT';
    elseif (str_contains($line, 'Config.Labels')) echo 'shopsbox';
    elseif (str_contains($line, 'State.Running')) echo $state['running'] ? 'true' : 'false';
    else $require(false);
    exit;
}
if (in_array($args[0], ['stop', 'start'], true)) {
    $require(end($args) === 'projects-shopsbox-1');
    $state['running'] = $args[0] === 'start'; $save(); exit;
}
if ($args[0] === 'compose') {
    $require(str_contains($line, 'run --rm --no-deps -T') && in_array('shopsbox', $args, true) && !$state['running'] && !in_array('--down', $args, true) && !in_array('--service-ports', $args, true));
    if (in_array('doctrine:migrations:migrate', $args, true)) { $state['versions'] = 42; $save(); $fail('migration'); }
    if (in_array('cache:clear', $args, true)) $fail('cache');
    echo "PASS mocked offline CLI\n"; exit;
}
if ($args[0] === 'exec') {
    if (in_array('pg_dump', $args, true)) { $require(!$state['running']); echo 'mock database dump'; exit; }
    if (in_array('pg_restore', $args, true)) { $require(in_array('--list', $args, true)); stream_get_contents(STDIN); echo "mock archive catalog\n"; exit; }
    if (in_array('psql', $args, true)) {
        if (str_contains($line, 'count(*)')) echo $state['versions'];
        else { echo file_get_contents('/qa/base-versions.txt'); if ($state['versions'] === 42) foreach (['20261203030000', '20261203040000', '20261203050000'] as $version) echo 'DoctrineMigrations\\Version'.$version."\n"; }
        exit;
    }
    if (in_array('-r', $args, true)) { echo json_decode(file_get_contents('/srv/apps/shopsbox/backend/var/deployed-release.json'), true)['commit']; exit; }
    $require(str_contains($line, 'verify.php') && $state['running'] && file_exists('/srv/apps/shopsbox/backend/var/editor-maintenance.flag'));
    $fail('verify'); echo "PASS mocked read-only verifier\n"; exit;
}
$require(false);
