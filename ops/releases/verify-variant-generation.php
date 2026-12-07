<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==54)throw new RuntimeException('Unexpected migration count');
    if((int)$db->fetchOne('SELECT COUNT(*) FROM store_variant_generation_state')!==0)throw new RuntimeException('Generation was invoked during publication');
    $before=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
    $after=json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR);
    if($after!==$before)throw new RuntimeException('Existing product/variant/media/stock/order data changed');
    $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");$checked=0;
    foreach($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        if(!$settings)throw new RuntimeException('Owner settings absent');
        $paths=['/owner/products/new'];
        foreach($db->fetchAllAssociative('SELECT id,slug,status,publication_status FROM products WHERE store_id=? ORDER BY id',[$settings->storeId]) as $product) {
            $paths[]='/owner/products/'.$product['id'];
            if($product['status']==='active'&&$product['publication_status']==='published')$paths[]='/s/'.$settings->slug.'/preview/products/'.$product['slug'];
        }
        foreach($paths as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner/private preview response failed');
            $html=$response->getContent();$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
            if(str_starts_with($path,'/owner/products/')) {
                if($xp->query('//*[@id="product-pricing-mode"]/option')->length!==2)throw new RuntimeException('Duplicate pricing choices remain');
                if($xp->query('//*[@id="product-slug" and @required]')->length!==0)throw new RuntimeException('Blank slug still blocked in HTML');
                if($xp->query('//*[@name="gallery_mode" or @name="gallery_in_general"]')->length!==0)throw new RuntimeException('Gallery display modes remain');
                if($xp->query('//form[@data-variant-price-form and not(@data-new-variant)]')->length>20)throw new RuntimeException('Unbounded owner variant list');
                if(!str_contains($html,'data-owner-support-profile'))throw new RuntimeException('Owner support profile regressed');
            }else{
                $config=$xp->query('//script[@data-gallery-config]')->item(0);
                if(!$config)throw new RuntimeException('Product gallery config absent');
                $gallery=json_decode($config->textContent,true,512,JSON_THROW_ON_ERROR);
                if(count($gallery['images'])!==count(array_unique($gallery['images'])))throw new RuntimeException('Duplicate general photos');
                if($xp->query('//*[@data-variant-controls]')->length>1)throw new RuntimeException('Duplicate variant picker');
            }
            $checked++;
        }
    }
    echo 'PASS '.count($after['variants']).' variants and all products/photos/media/stock/orders unchanged; '.$checked." actual owner/preview responses; no real generation/messages/orders\n";
} finally {$db->rollBack();}
