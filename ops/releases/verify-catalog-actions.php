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
$request=Request::create('https://shopsbox.ru/owner/products');$session=new Session(new MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);$request->setSession($session);
$response=$kernel->handle($request);$html=$response->getContent();
if($response->getStatusCode()!==200||!str_contains($html,'data-product-add-bottom')||substr_count($html,'data-help="products.create"')!==1||!str_contains($html,'https://sitewidget.ru/widget.js'))throw new RuntimeException('Catalog action/help check failed.');
$kernel->terminate($request,$response);
echo in_array('--render',$argv,true)?$html:"PASS production catalog bottom action, unique help target and provider embed; no product writes\n";
