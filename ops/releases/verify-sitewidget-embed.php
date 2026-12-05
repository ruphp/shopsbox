<?php
declare(strict_types=1);

use App\Kernel;
use App\System\Application\Service\OwnerHelpPages;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require 'vendor/autoload.php';
(new Dotenv())->bootEnv('.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'prod') throw new RuntimeException('Production expected.');
$kernel = new Kernel('prod', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if (!$owner) throw new RuntimeException('Existing demo owner unavailable.');
$product = $db->fetchOne('SELECT id FROM products WHERE store_id=? ORDER BY id LIMIT 1', [$owner['id']]);
if (!$product) throw new RuntimeException('Existing demo product unavailable.');
$session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_auth_email', $owner['email']);
$rendered = [];
$phoneGuard = 0;
foreach (array_keys(OwnerHelpPages::TARGETS) as $canonical) {
    $path = $canonical === '/owner/products/edit' ? '/owner/products/'.$product : $canonical;
    $request = Request::create('https://shopsbox.ru'.$path); $request->setSession($session);
    $response = $kernel->handle($request);
    if ($canonical === '/owner/store/publication' && $response->getStatusCode() === 302 && $response->headers->get('Location') === '/auth/code?phone_required=1') {
        ++$phoneGuard; $kernel->terminate($request, $response); continue;
    }
    if ($response->getStatusCode() !== 200) throw new RuntimeException('Owner GET failed: '.$canonical.' '.$response->getStatusCode());
    $html = $response->getContent();
    if (substr_count($html, 'data-sitewidget-embed') !== 1 || !str_contains($html, 'src="https://sitewidget.ru/widget.js"') || str_contains($html, '/assets/owner-help.js') || str_contains($html, '/assets/vendor/sitewidget-help-v1.js')) throw new RuntimeException('Provider tag missing or old runtime loaded: '.$canonical);
    if ($canonical === '/owner/store/appearance') {
        $csp = $response->headers->get('Content-Security-Policy', '');
        if (!str_contains($csp, "script-src 'self' https://sitewidget.ru/widget.js;") || !str_contains($csp, "connect-src 'self' https://sitewidget.ru/api/help/catalog;")) throw new RuntimeException('Exact editor CSP failed.');
    }
    $rendered[$canonical] = ['path' => $path, 'html' => $html, 'headers' => ['Content-Security-Policy' => $response->headers->get('Content-Security-Policy', '')]];
    $kernel->terminate($request, $response);
}
foreach ([null, 'unassigned-widget-check@example.invalid'] as $actor) {
    $request = Request::create('https://shopsbox.ru/owner');$guardSession = new Session(new MockArraySessionStorage());
    if ($actor !== null) $guardSession->set('shopsbox_auth_email', $actor);
    $request->setSession($guardSession); $response = $kernel->handle($request);
    if ($response->getStatusCode() !== ($actor === null ? 302 : 403)) throw new RuntimeException('Owner role guard failed.');
    $kernel->terminate($request, $response);
}
echo in_array('--render', $argv, true) ? json_encode($rendered, JSON_THROW_ON_ERROR) : 'PASS '.count($rendered).' production owner pages/provider tag/exact editor CSP; '.$phoneGuard." expected publication phone guard; read-only\n";
