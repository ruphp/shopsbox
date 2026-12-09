<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA') !== '1') throw new RuntimeException('Isolated QA required');
$kernel = new App\Kernel('dev', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction(); $db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $request = Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:18103/owner/registration');
    $session = new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
    $session->set('shopsbox_auth_phone', '+79990000000'); $session->set('shopsbox_auth_phone_verified_at', time());
    $request->setSession($session); $response = $kernel->handle($request); $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== 200 || !str_contains($response->getContent(), '<label for="store-slug">Имя для поддомена</label>') || str_contains(mb_strtolower($response->getContent()), 'логин')) throw new RuntimeException('Registration copy mismatch');
    $occupied = $db->fetchOne('SELECT slug FROM stores ORDER BY id LIMIT 1');
    foreach (['admin' => 'Это имя для поддомена зарезервировано.', $occupied => 'Это имя для поддомена уже занято.'] as $slug => $expected) {
        $request = Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:18103/owner/registration/slug/check?slug='.urlencode($slug));
        $request->setSession($session); $response = $kernel->handle($request); $kernel->terminate($request, $response);
        $result = json_decode($response->getContent(), true, 32, JSON_THROW_ON_ERROR);
        if ($response->getStatusCode() !== 200 || $result['available'] !== false || $result['message'] !== $expected) throw new RuntimeException('Availability message mismatch');
    }
    $session->set('shopsbox_auth_email','deleted-owner@example.test');
    $request=Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:18103/register');$request->setSession($session);
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    if ($response->getStatusCode()!==200 || $session->get('shopsbox_auth_email')!==null || $session->get('shopsbox_auth_phone')!==null) throw new RuntimeException('Deleted account session did not reset');
    echo "PASS actual registration form, reserved/occupied names and deleted-account session; READ ONLY, no SMS or registration submitted\n";
} finally { $db->rollBack(); }
