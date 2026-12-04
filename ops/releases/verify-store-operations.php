<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php';
(new Dotenv())->bootEnv('.env');
if (($_SERVER['APP_ENV'] ?? '')!=='prod') throw new RuntimeException('Production verification expected.');
$kernel=new Kernel('prod',false);$kernel->boot();
$db=$kernel->getContainer()->get('doctrine')->getConnection();
$email=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if (!is_string($email)) throw new RuntimeException('Existing demo owner unavailable for read-only role checks.');
$pages=['/owner/inventory','/owner/buyers','/owner/notifications','/owner/exchange'];$checked=0;
foreach ($pages as $path) foreach (['guest'=>null,'owner'=>$email,'denied'=>'nonexistent-release-actor@example.invalid'] as $kind=>$actor) {
    $request=Request::create('https://shopsbox.ru'.$path);$session=new Session(new MockArraySessionStorage());
    if ($actor!==null) $session->set('shopsbox_auth_email',$actor);$request->setSession($session);
    $response=$kernel->handle($request);
    $expected=match($kind){'guest'=>302,'owner'=>200,'denied'=>403};
    if ($response->getStatusCode()!==$expected) throw new RuntimeException('Unexpected response: '.$kind.' '.$path.' '.$response->getStatusCode());
    if ($kind==='owner' && (!str_contains($response->headers->get('Cache-Control',''),'no-store') || str_contains($response->getContent(),'Telegram') || str_contains($response->getContent(),'platform-api2.max.ru'))) throw new RuntimeException('Private/cache or deferred-bot guard failed.');
    ++$checked;$kernel->terminate($request,$response);
}
foreach (['/commerce/hooks/telegram','/commerce/hooks/max'] as $path) {
    $request=Request::create('https://shopsbox.ru'.$path,'POST');$request->setSession(new Session(new MockArraySessionStorage()));$response=$kernel->handle($request);
    if ($response->getStatusCode()!==404) throw new RuntimeException('Deferred bot route must be absent.');++$checked;
}
echo 'PASS '.$checked." read-only production route/role/cache checks; no emails/SMS/payments/orders created\n";
