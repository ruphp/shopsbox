<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = '/app/backend';
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_editor_')) throw new RuntimeException('Isolated rollback database required');
$kernel = new Kernel('dev', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$check((int) $db->fetchOne('SELECT count(*) FROM doctrine_migration_versions') === 42, 'Migrated schema required');
$check((int) $db->fetchOne('SELECT count(*) FROM store_section_library') > 0 && (int) $db->fetchOne('SELECT count(*) FROM store_media_folders') > 0, 'Retained new-feature data required');
$snapshot = static function () use ($db): array {
    $result = [];
    foreach ($db->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename") as $table) {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $table)) throw new RuntimeException('Unexpected table');
        $result[$table] = hash('sha256', (string) $db->fetchOne('SELECT coalesce(jsonb_agg(to_jsonb(t) ORDER BY to_jsonb(t)::text)::text,\'[]\') FROM "'.$table.'" t'));
    }
    return $result;
};
$before = $snapshot();
$owner = $db->fetchAssociative("SELECT u.email,s.slug FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
$check($owner !== false, 'Owner required');
$session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_auth_email', $owner['email']);
$request = static function (string $path, ?Session $actor = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru'.$path);
    $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
    $response = $kernel->handle($request); $kernel->terminate($request, $response); return $response;
};
foreach (['/owner/store/appearance', '/owner/media', '/owner/store/settings'] as $path) {
    $check($request($path, $session)->getStatusCode() === 200, 'Old owner page failed');
    $check($request($path)->isRedirect('/auth/login'), 'Old owner guest guard failed');
}
$check($request('/s/'.rawurlencode($owner['slug']).'/products')->getStatusCode() === 200, 'Old catalog failed');
$check($before === $snapshot(), 'Old-code verification changed data');
echo "PASS baseline code boots on migrated schema; owner/editor/media/catalog and guest guards work; all old and new-feature data retained\n";
