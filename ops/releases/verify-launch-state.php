<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require 'vendor/autoload.php';
(new Dotenv())->bootEnv('.env');
$kernel = new Kernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$owner = $db->fetchAssociative("SELECT u.email, s.id, s.tenant_id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if (!$owner) throw new RuntimeException('Existing demo owner required.');
$session = new Session(new MockArraySessionStorage());
$session->set('shopsbox_auth_email', $owner['email']);
$pages = [];
$context = hash('sha256', 'shopsbox-launch:v1:'.$owner['tenant_id'].':'.$owner['id']);
foreach (['/owner', '/owner/products', '/owner/products/new', '/owner/store/settings', '/owner/store/appearance', '/service'] as $path) {
    $request = Request::create('https://shopsbox.ru'.$path);
    $request->setSession($session);
    $response = $kernel->handle($request);
    $html = $response->getContent();
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $nodes = (new DOMXPath($dom))->query('//*[@data-onboarding="store-launch"]');
    if ($response->getStatusCode() !== 200 || $nodes->length !== 1) throw new RuntimeException('Launch state missing: '.$path);
    $node = $nodes->item(0);
    if (!$node->hasAttribute('hidden') || $node->getAttribute('data-onboarding-context') !== $context) throw new RuntimeException('Invalid launch context: '.$path);
    foreach (['details', 'products', 'appearance', 'publication'] as $key) {
        if (!in_array($node->getAttribute('data-launch-'.$key), ['done', 'pending'], true)) throw new RuntimeException('Invalid launch enum: '.$key);
    }
    if (substr_count($html, 'src="/assets/sitewidget-embed.js?v=20261205-standard"') !== 1 || str_contains($html, '/assets/owner-help.js') || str_contains($html, 'sitewidget.ru/widget.js')) throw new RuntimeException('Ordinary embed changed: '.$path);
    $pages[$path] = ['html' => $html, 'csp' => $response->headers->get('Content-Security-Policy', '')];
    $kernel->terminate($request, $response);
}
$request = Request::create('https://shopsbox.ru/');
$request->setSession(new Session(new MockArraySessionStorage()));
$response = $kernel->handle($request);
if ($response->getStatusCode() !== 200 || str_contains($response->getContent(), 'data-onboarding="store-launch"')) throw new RuntimeException('Owner state leaked into public landing.');
$kernel->terminate($request, $response);
echo in_array('--render', $argv, true) ? json_encode($pages, JSON_THROW_ON_ERROR) : "PASS six owner pages: one inert state holder, opaque context, four enums, ordinary widget; public landing unchanged\n";
