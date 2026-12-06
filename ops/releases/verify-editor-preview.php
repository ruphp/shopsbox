<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php'; (new Dotenv())->bootEnv('.env');
$kernel = new Kernel('prod', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$email = $db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if (!is_string($email)) throw new RuntimeException('Existing demo owner required');
$session = new Session(new MockArraySessionStorage()); $session->set('shopsbox_auth_email', $email);
foreach (['/owner/store/appearance', '/owner/store/appearance/canvas'] as $path) {
    $request = Request::create('https://shopsbox.ru'.$path); $request->setSession($session);
    $response = $kernel->handle($request); $html = $response->getContent();
    if ($response->getStatusCode() !== 200) throw new RuntimeException('Editor read failed');
    if ($path === '/owner/store/appearance') {
        if (!str_contains($html, '/assets/store-appearance.js?v=20261206-empty-media')) throw new RuntimeException('Editor script version not refreshed');
    } else {
        foreach (["script-src 'self' https://shopsbox.ru/assets/", "style-src 'self' 'unsafe-inline' https://shopsbox.ru/assets/", "connect-src 'none'", "form-action 'none'"] as $directive) {
            if (!str_contains($response->headers->get('Content-Security-Policy', ''), $directive) || !str_contains($html, $directive)) throw new RuntimeException('Canvas asset policy mismatch');
        }
        foreach (['appearance-canvas.css?v=20261206-editor', 'layout-canvas.css?v=20261206-editor', 'store-chrome.css?v=20261206-editor'] as $asset) if (!str_contains($html, $asset)) throw new RuntimeException('Canvas version missing');
    }
    $kernel->terminate($request, $response);
}
echo "PASS editor/canvas read-only: explicit same-origin assets in header/meta, no external script permission, protected forms/network, refreshed asset versions\n";
