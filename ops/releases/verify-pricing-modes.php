<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==53)throw new RuntimeException('Unexpected migration count');
    $before=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
    $after=json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR);
    if($after!==$before)throw new RuntimeException('Existing product/variant data, prices, stock or order history changed');
    if((int)$db->fetchOne("SELECT COUNT(*) FROM products p WHERE pricing_mode<>CASE WHEN EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id=p.id) THEN 'individual' ELSE 'simple' END")!==0)throw new RuntimeException('Backfill differs');
    foreach($em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant::class)->findAll() as $variant) {
        if($variant->price()!==$variant->ownPrice()||$variant->product()->pricingMode()!==App\Catalog\Domain\ProductPricingMode::INDIVIDUAL)throw new RuntimeException('Legacy prices were not kept independent');
    }
    $owners=$db->fetchAllAssociative("SELECT DISTINCT u.email,s.id,s.slug FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");
    $checked=0;
    foreach($owners as $owner) {
        $urls=['/owner/products','/owner/products/new'];
        foreach($db->fetchAllAssociative('SELECT id,slug,status,publication_status,pricing_mode FROM products WHERE store_id=? ORDER BY id',[$owner['id']]) as $product) {
            $urls[]='/owner/products/'.$product['id'];
            if($product['status']==='active'&&$product['publication_status']==='published')$urls[]='/s/'.$owner['slug'].'/preview/products/'.$product['slug'];
        }
        foreach($urls as $url) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$url);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner/preview response failed: '.$url);
            $html=$response->getContent();
            if(preg_match('~/owner/products/(?:new|[a-f0-9-]+)$~',$url)) {
                if(!str_contains($html,'data-product-pricing-mode')||str_contains($html,'Название группы')||str_contains($html,'Цена без исполнений'))throw new RuntimeException('Pricing/property UI is stale');
                if(!str_contains($html,'data-owner-support-profile'))throw new RuntimeException('Owner support profile regressed');
                $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
                foreach($xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," variant-options ")]//input') as $input)if($input->getAttribute('type')!=='radio'||!$input->hasAttribute('required'))throw new RuntimeException('Variant property choice is not a required radio group');
            }
            $checked++;
        }
    }
    echo 'PASS '.count($after['variants']).' prices/IDs/SKUs and all stock/order history unchanged; '.$checked." production owner/private-preview pages; read-only, writes/messages=0\n";
} finally {$db->rollBack();}
