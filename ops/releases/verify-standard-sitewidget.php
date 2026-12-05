<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php';(new Dotenv())->bootEnv('.env');
$kernel=new Kernel('prod',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$email=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE s.slug='demo-store' AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1");
if(!is_string($email))throw new RuntimeException('Existing demo owner required.');
$session=new Session(new MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);$pages=[];
foreach(['/owner','/owner/products','/owner/store/settings','/owner/store/appearance','/service','/owner/store/delivery/apiship']as$path){
 $r=Request::create('https://shopsbox.ru'.$path);$r->setSession($session);$s=$kernel->handle($r);$html=$s->getContent();
 if($s->getStatusCode()!==200||substr_count($html,'src="/assets/sitewidget-embed.js?v=20261205-standard"')!==1||str_contains($html,'sitewidget.ru/widget.js')||str_contains($html,'/assets/owner-help.js')||str_contains($html,'data-sitewidget-help-root')||str_contains($html,'mc.yandex.ru/metrika'))throw new RuntimeException('Standard embed markup failed: '.$path);
 $pages[$path]=['html'=>$html,'csp'=>$s->headers->get('Content-Security-Policy','')];$kernel->terminate($r,$s);
}
$r=Request::create('https://shopsbox.ru/');$r->setSession(new Session(new MockArraySessionStorage()));$s=$kernel->handle($r);
if($s->getStatusCode()!==200||!str_contains($s->getContent(),'wss://sitewidget.ru/ws-support')||str_contains($s->getContent(),'/assets/sitewidget-embed.js'))throw new RuntimeException('Public embed changed unexpectedly.');
$kernel->terminate($r,$s);
echo in_array('--render',$argv,true)?json_encode($pages,JSON_THROW_ON_ERROR):"PASS six production owner layouts use standard embed, no private Metrika/help runtime; public WS fixed; read-only\n";
