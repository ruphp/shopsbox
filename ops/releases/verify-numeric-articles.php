<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
require 'vendor/autoload.php';(new Dotenv())->bootEnv('.env');
$environment=$argv[1]??'prod';if(!in_array($environment,['prod','dev'],true)) throw new RuntimeException('Unsupported environment');
$kernel=new Kernel($environment,false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT count(*) FROM doctrine_migration_versions')!==50) throw new RuntimeException('Unexpected schema');
    $owner=$db->fetchAssociative("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.demo DESC LIMIT 1");
    if(!$owner) throw new RuntimeException('Owner required');
    $session=new Session(new MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);
    $request=Request::create('https://shopsbox.ru/owner/products/new');$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
    $dom=new DOMDocument();@$dom->loadHTML($response->getContent(),LIBXML_NONET);$xpath=new DOMXPath($dom);
    $token=$xpath->evaluate('string(//*[@data-product-articles]/@data-article-token)');
    if($response->getStatusCode()!==200 || $token==='' || !str_contains($response->getContent(),'Артикул товара (SKU)') || !str_contains($response->getContent(),'100001 или TEA-250')) throw new RuntimeException('Label, example or scoped token missing');
} finally {$db->rollBack();}
$before=$db->fetchAllAssociative('SELECT store_id,last_value FROM product_article_counters ORDER BY store_id');
$db->beginTransaction();
try {
    $post=static function(string $csrf) use($kernel,$session): Response {
        $request=Request::create('https://shopsbox.ru/owner/products/article','POST',['_token'=>$csrf]);$request->setSession($session);
        $response=$kernel->handle($request);$kernel->terminate($request,$response);return $response;
    };
    $first=$post($token);$invalid=$post('invalid-token');$second=$post($token);
    if($first->getStatusCode()!==200 || $invalid->getStatusCode()!==403 || $second->getStatusCode()!==200) throw new RuntimeException('Allocation auth/CSRF failed');
    $one=json_decode($first->getContent(),true,512,JSON_THROW_ON_ERROR)['article'];$two=json_decode($second->getContent(),true,512,JSON_THROW_ON_ERROR)['article'];
    if(!ctype_digit($one) || !ctype_digit($two) || (int)$two<=(int)$one || !str_contains((string)$first->headers->get('Cache-Control'),'no-store')) throw new RuntimeException('Numeric allocation failed');
} finally {$db->rollBack();}
if($before!==$db->fetchAllAssociative('SELECT store_id,last_value FROM product_article_counters ORDER BY store_id')) throw new RuntimeException('Allocation verification did not roll back');
echo "PASS schema50, SKU labels/examples, real allocation endpoint and CSRF; verification rolled back all allocated numbers\n";
