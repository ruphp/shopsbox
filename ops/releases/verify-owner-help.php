<?php

declare(strict_types=1);

use App\Kernel;
use App\System\Application\Service\OwnerHelpPages;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
$kernel = new Kernel($argv[2] ?? 'prod', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction(); $db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $owner = $db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
    if (!$owner) throw new RuntimeException('Owner required');
    $check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
    $session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_auth_email', $owner['email']);
    $unassigned = new Session(new MockArraySessionStorage()); $unassigned->set('shopsbox_auth_email', 'unassigned-help-release@example.invalid');
    $request = static function (string $path, ?Session $actor = null, string $method = 'GET', array $headers = [], ?string $content = null) use ($kernel) {
        $request = Request::create('https://shopsbox.ru'.$path, $method, content: $content);
        $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
        foreach ($headers as $key => $value) $request->headers->set($key, $value);
        $response = $kernel->handle($request); $kernel->terminate($request, $response); return $response;
    };
    foreach (['/owner/help/catalog?pathname=%2Fowner', '/owner/help/progress?pathname=%2Fowner', '/owner/help/events'] as $path) {
        $method = str_ends_with($path, 'events') ? 'POST' : 'GET';
        $check($request($path, method: $method)->getStatusCode() === 401, 'Guest help access');
        $check($request($path, $unassigned, $method)->getStatusCode() === 403, 'Unassigned help access');
    }
    $check($request('/owner/help/events', $session, 'POST', ['Content-Type' => 'application/json'], '{}')->getStatusCode() === 403, 'Missing CSRF accepted');
    $check($request('/owner/help/catalog?pathname=%2Fowner&userId=injected', $session)->getStatusCode() === 400, 'Browser identity accepted');
    $check($request('/owner/help/progress?pathname=%2Fauth%2Flogin', $session)->getStatusCode() === 400, 'Unknown path accepted');
    $introId = (int) ($_ENV['SHOPSBOX_HELP_INTRO_TOUR_ID'] ?? 0);
    foreach (array_keys(OwnerHelpPages::TARGETS) as $path) {
        $catalog = $request('/owner/help/catalog?pathname='.rawurlencode($path), $session);
        $check($catalog->getStatusCode() === 200, 'Catalog unavailable '.$path);
        $data = json_decode($catalog->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $check($data['pathname'] === $path && count($data['articles']) > 0 && count($data['tours']) > 0, 'Catalog missing content');
        $progress = $request('/owner/help/progress?pathname='.rawurlencode($path), $session);
        $check($progress->getStatusCode() === 200, 'Account progress unavailable '.$path);
        $snapshot = json_decode($progress->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $check($snapshot['version'] === 2 && $snapshot['pathname'] === $path && preg_match('/^[a-f0-9]{64}$/D', $snapshot['contextKey']) === 1, 'Invalid progress');
        $check(str_contains((string) $progress->headers->get('Cache-Control'), 'no-store'), 'Progress cacheable');
        if ($path === '/owner') {
            $intro = array_values(array_filter($data['tours'], static fn (array $tour): bool => $tour['id'] === $introId));
            $check(count($intro) === 1 && $intro[0]['title'] === 'Обзор кабинета' && count($intro[0]['steps']) === 7, 'Configured overview mismatch');
        }
    }
    $dashboard = $request('/owner', $session); $html = $dashboard->getContent();
    $check($dashboard->getStatusCode() === 200 && str_contains($html, 'data-help-history="account"') && str_contains($html, 'data-owner-help-tour="'.$introId.'"'), 'Owner launcher missing');
    $check(!str_contains($html, 'sitewidget.ru/lib.js') && !str_contains($html, 'mc.yandex.ru/metrika'), 'Legacy private tracking restored');
    $public = $request('/'); $check($public->getStatusCode() === 200 && !str_contains($public->getContent(), 'data-owner-help-config'), 'Public help changed');
    echo "PASS read-only production help: guest/role/CSRF guards, nine catalogs and account snapshots, configured seven-step overview, no private legacy embed; no business or history writes\n";
} finally { if ($db->isTransactionActive()) $db->rollBack(); $kernel->shutdown(); }
