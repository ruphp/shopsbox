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
$owner = $db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
if (!is_string($owner)) throw new RuntimeException('Owner required');
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$request = static function (string $path, ?string $email = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru' . $path);
    $session = new Session(new MockArraySessionStorage());
    if ($email !== null) $session->set('shopsbox_auth_email', $email);
    $request->setSession($session);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    return $response;
};
$obsolete = '/10 дней|на 10 дней|Начать пробный период|В остальных случаях возврат не предусмотрен|Возврат средств при блокировке не производится/u';
foreach (['/payments', '/terms', '/pricing', '/pricing/free', '/pricing/start', '/pricing/business', '/pricing/start/checkout', '/pricing/business/checkout'] as $path) {
    $response = $request($path);
    $check($response->getStatusCode() === 200, 'Public document did not render: ' . $path);
    $check(preg_match($obsolete, $response->getContent()) === 0, 'Outdated public conditions: ' . $path);
}
foreach (['/service', '/service/terms', '/service/details'] as $path) {
    $check($request($path)->getStatusCode() === 302, 'Guest service access not rejected');
    $check($request($path, 'unassigned-legal-qa@example.invalid')->getStatusCode() === 403, 'Unassigned service access not rejected');
    $response = $request($path, $owner);
    $check($response->getStatusCode() === 200, 'Owner service page failed');
    $check(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'Private cache policy missing');
    $check(preg_match($obsolete, $response->getContent()) === 0, 'Outdated private conditions');
}
$payments = $request('/payments')->getContent();
$check(str_contains($payments, 'без ограничения срока') && str_contains($payments, 'Возврат не ограничивается'), 'Free/refund copy missing');
$check((int) $db->fetchOne("SELECT count(*) FROM stores WHERE plan='trial'") === 0, 'Legacy trial remains');
echo "PASS public/private Free and refund conditions; guest/role protection preserved; no remaining trial plans\n";
