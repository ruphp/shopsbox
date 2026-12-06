<?php
declare(strict_types=1);
use App\Catalog\Domain\ProductWeight;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php';(new Dotenv())->bootEnv('.env');
if(ProductWeight::fromInput('0,25','kg')->value!=='0.250' || ProductWeight::fromInput('')->value!==null) throw new RuntimeException('Weight normalization failed');
$kernel=new Kernel('prod',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT count(*) FROM doctrine_migration_versions')!==48) throw new RuntimeException('Unexpected migration count');
    $owner=$db->fetchAssociative("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
    if(!$owner) throw new RuntimeException('Owner required');
    $session=new Session(new MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);
    $request=Request::create('https://shopsbox.ru/owner/products/new');$request->setSession($session);
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    $dom=new DOMDocument();@$dom->loadHTML($response->getContent(),LIBXML_NONET);$xpath=new DOMXPath($dom);
    if($response->getStatusCode()!==200 || $xpath->query('//input[@id="product-weight" and @name="weight" and not(@required)]')->length!==1) throw new RuntimeException('Optional weight field missing');
    if($xpath->query('//select[@name="weight_unit"]/option')->length!==2) throw new RuntimeException('Unit selector missing');
} finally {$db->rollBack();}
echo "PASS production weight model, schema48 and read-only owner form; no catalog or shipping writes\n";
