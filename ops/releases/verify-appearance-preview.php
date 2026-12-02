<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
$kernel = new Kernel($argv[2] ?? 'prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
if ($owner === false) throw new RuntimeException('Owner required');
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$session = new Session(new MockArraySessionStorage());
$session->set('shopsbox_auth_email', $owner['email']);
$request = static function (string $path, string $method = 'GET', array $parameters = [], ?Session $actor = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru' . $path, $method, $parameters);
    $request->setSession($actor ?? new Session(new MockArraySessionStorage()));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    return $response;
};
$path = '/owner/store/appearance/canvas';
$check($request($path)->getStatusCode() === 401, 'Guest canvas access allowed');
$check($request($path, 'POST')->getStatusCode() === 401, 'Guest canvas POST allowed');
$unassigned = new Session(new MockArraySessionStorage());
$unassigned->set('shopsbox_auth_email', 'unassigned-preview-qa@example.invalid');
$check($request($path, actor: $unassigned)->getStatusCode() === 403, 'Unassigned actor canvas access allowed');
$before = $db->fetchAssociative('SELECT theme_settings::text AS theme,updated_at::text AS updated FROM stores WHERE id=:id', ['id' => $owner['id']]);
$orders = (int) $db->fetchOne('SELECT count(*) FROM customer_orders');
$editor = $request('/owner/store/appearance', actor: $session);
$check($editor->getStatusCode() === 200, 'Owner editor failed');
$check(str_contains($editor->getContent(), 'data-appearance-frame'), 'Real canvas missing');
$check(!str_contains($editor->getContent(), 'data-preview-product-grid'), 'Mock product grid remains');
$check(!str_contains($editor->getContent(), 'sitewidget.ru/static') && !str_contains($editor->getContent(), 'yandex.ru/ads'), 'External scripts on private editor');
$dom = new DOMDocument();
@$dom->loadHTML($editor->getContent(), LIBXML_NONET);
$xpath = new DOMXPath($dom);
$token = $xpath->evaluate('string(//form[contains(@class,"appearance-layout")]/input[@name="_token"]/@value)');
$check(is_string($token) && $token !== '', 'CSRF token missing');
$check($request($path, 'POST', ['_token' => 'invalid'], $session)->getStatusCode() === 403, 'Invalid CSRF accepted');
$preview = $request($path, 'POST', [
    '_token' => $token,
    'template' => 'classic', 'primary_color' => '#0077b6', 'hero_title' => 'Read-only production verification',
    'enabled_sections' => ['hero', 'featured'], 'appearance_action' => 'publish',
], $session);
$check($preview->getStatusCode() === 200, 'Unsaved canvas failed');
$check(str_contains($preview->getContent(), 'Read-only production verification'), 'Unsaved title not rendered');
$check(str_contains((string) $preview->headers->get('Cache-Control'), 'no-store'), 'Canvas cache policy missing');
$check(str_contains((string) $preview->headers->get('X-Robots-Tag'), 'noindex'), 'Canvas indexing allowed');
$check(str_contains($preview->getContent(), 'Content-Security-Policy'), 'srcdoc CSP missing');
$check(!str_contains($preview->getContent(), 'data-cookie-banner') && !str_contains($preview->getContent(), 'sitewidget.ru/static'), 'Canvas third-party/cookie content');
$after = $db->fetchAssociative('SELECT theme_settings::text AS theme,updated_at::text AS updated FROM stores WHERE id=:id', ['id' => $owner['id']]);
$check($before === $after, 'Preview wrote theme or timestamps');
$check((int) $db->fetchOne('SELECT count(*) FROM customer_orders') === $orders, 'Preview created an order');
echo "PASS production private editor/canvas access, CSRF, real renderer and read-only publish-action tampering; store theme/timestamps/orders unchanged\n";
