<?php
declare(strict_types=1);
use App\Catalog\Domain\ProductSku;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php';(new Dotenv())->bootEnv('.env');
if(!preg_match('/^ART-[A-F0-9]{16}$/D',ProductSku::fromInput(null))) throw new RuntimeException('Article generation failed');
$kernel=new Kernel('prod',false);$kernel->boot();$doctrine=$kernel->getContainer()->get('doctrine');$db=$doctrine->getConnection();
if(!$doctrine->getManager()->getClassMetadata(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class)->hasField('sku')) throw new RuntimeException('Article metadata missing');
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT count(*) FROM doctrine_migration_versions')!==49) throw new RuntimeException('Unexpected schema');
    $owner=$db->fetchAssociative("SELECT u.email,s.id FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
    if(!$owner) throw new RuntimeException('Owner required');
    (new App\Commerce\Inventory\InventoryService($db))->catalogue($owner['id']);
    $session=new Session(new MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request=Request::create('https://shopsbox.ru/owner/products/new');$request->setSession($session);
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    $dom=new DOMDocument();@$dom->loadHTML($response->getContent(),LIBXML_NONET);$xpath=new DOMXPath($dom);
    if($response->getStatusCode()!==200 || $xpath->query('//input[@id="product-sku" and @name="sku"]')->length!==1 || $xpath->query('//button[@type="button" and @data-article-generate="product-sku"]')->length!==1) throw new RuntimeException('Article field or generator missing');
    if($xpath->query('//input[@id="product-weight" and not(@required)]')->length!==1) throw new RuntimeException('Weight field regressed');
} finally {$db->rollBack();}
echo "PASS schema49, product article/generator, inventory and weight; no product/variant/shipping writes\n";
