<?php
declare(strict_types=1);
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==52)throw new RuntimeException('Unexpected migration count');
    $before=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)??[];
    $after=$db->fetchAllAssociative('SELECT id,product_id,sku,price::text AS price FROM product_variants ORDER BY id');
    if($after!==$before)throw new RuntimeException('Payable prices or variant identities changed');
    foreach($em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant::class)->findAll() as $variant) {
        $price=$db->fetchOne('SELECT price FROM product_variants WHERE id=?',[$variant->id()]);
        if($variant->price()!==$price)throw new RuntimeException('ORM final price differs');
    }
    $owners=$db->fetchAllAssociative("SELECT DISTINCT u.email,s.id,s.slug,s.domain,s.public_subdomain FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");
    $checked=0;
    foreach($owners as $owner) {
        $urls=['/owner/products','/owner/store/appearance'];
        foreach($db->fetchAllAssociative('SELECT id,slug,status,publication_status FROM products WHERE store_id=? ORDER BY id',[$owner['id']]) as $product) {
            $urls[]='/owner/products/'.$product['id'];
            if($product['status']==='active'&&$product['publication_status']==='published')$urls[]='/s/'.$owner['slug'].'/preview/products/'.$product['slug'];
        }
        foreach($urls as $url) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$url);$request->setSession($session);
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Production owner/preview response failed');
            $html=$response->getContent();
            if(str_contains($url,'/preview/products/')) {
                if(!str_contains($html,'/assets/editor-icons/zoom-in.svg'))throw new RuntimeException('Zoom icon not updated');
                $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
                if($xp->query('//*[@data-variant-picker]')->length>1)throw new RuntimeException('Duplicate picker');
                $domain=$owner['public_subdomain']!==null?$owner['public_subdomain'].'.shopsbox.ru':$owner['domain'];
                if(!str_contains($html,$domain))throw new RuntimeException('Private preview domain mismatch');
            }
            if(preg_match('~/owner/products/[a-f0-9-]+$~',$url)) {
                if(str_contains($html,'name="price_adjustment"')||str_contains($html,'data-base-variant-preset'))throw new RuntimeException('Legacy surcharge UI remains');
            }
            $checked++;
        }
    }
    echo 'PASS '.count($after).' independent prices/IDs/SKUs preserved; '.$checked." production owner/private-preview pages verified read-only\n";
} finally {$db->rollBack();}
