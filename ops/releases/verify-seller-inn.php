<?php
declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require 'vendor/autoload.php';
(new Dotenv())->bootEnv('.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'prod') throw new RuntimeException('Production expected.');
$kernel = new Kernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$email = $db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if (!is_string($email)) throw new RuntimeException('Existing demo owner unavailable.');
$html = '';
foreach (['guest' => null, 'owner' => $email, 'denied' => 'nonexistent-inn-check@example.invalid'] as $kind => $actor) {
    $request = Request::create('https://shopsbox.ru/owner/store/settings?return_to=%2Fowner%2Fproducts');
    $session = new Session(new MockArraySessionStorage());
    if ($actor !== null) $session->set('shopsbox_auth_email', $actor);
    $request->setSession($session);
    $response = $kernel->handle($request);
    if ($response->getStatusCode() !== match ($kind) { 'guest' => 302, 'owner' => 200, 'denied' => 403 }) throw new RuntimeException('Role check failed.');
    if ($kind === 'owner') {
        $html = $response->getContent();
        foreach (['pattern="[0-9]{10}([0-9]{2})?"', 'name="_return_to" value="/owner/products"', '/assets/store-settings.js?v=20261205-inn', 'id="seller-inn-error"'] as $expected) {
            if (!str_contains($html, $expected)) throw new RuntimeException('Expected validation markup missing.');
        }
    }
    $kernel->terminate($request, $response);
}
echo in_array('--render', $argv, true) ? $html : "PASS production GET role guards and INN/return markup; no settings writes\n";
