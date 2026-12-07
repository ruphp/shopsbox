<?php
declare(strict_types=1);
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $admin=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND a.tenant_id IS NULL AND a.store_id IS NULL AND r.scope='platform' AND r.code='platform_admin' LIMIT 1");
    $store=$db->fetchAssociative("SELECT id,slug,publication_status FROM stores ORDER BY (publication_status='pending_review') DESC,created_at LIMIT 1");
    if(!$admin || !$store)throw new RuntimeException('Read-only verification context missing');
    $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
    $get=static function(string $path,?string $email)use($kernel,$em,$session):Symfony\Component\HttpFoundation\Response{
        $em->clear();$session->remove('shopsbox_auth_email');if($email!==null)$session->set('shopsbox_auth_email',$email);
        $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);
        $response=$kernel->handle($request);$kernel->terminate($request,$response);return $response;
    };
    $detail='/moderator/stores/'.$store['id'];$preview=$detail.'/preview';
    foreach([$detail,$preview]as$path)if($get($path,null)->getStatusCode()!==403)throw new RuntimeException('Anonymous moderation access not denied');
    $response=$get($detail,$admin);
    if($response->getStatusCode()!==200 || !str_contains($response->getContent(),'Товары магазина:') || !str_contains($response->headers->get('Cache-Control',''),'no-store'))throw new RuntimeException('Moderator detail page failed');
    if($get($preview,$admin)->getStatusCode()!==200)throw new RuntimeException('Private storefront preview failed');
    $product=$db->fetchAssociative('SELECT slug,name FROM products WHERE store_id=? ORDER BY created_at LIMIT 1',[$store['id']]);
    if($product && $get($preview.'/products/'.rawurlencode($product['slug']),$admin)->getStatusCode()!==200)throw new RuntimeException('Private product preview failed');
    if($store['publication_status']!=='published' && $get('/s/'.rawurlencode($store['slug']),null)->getStatusCode()!==404)throw new RuntimeException('Private storefront leaked publicly');
    $owner=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id JOIN roles r ON r.id=a.role_id WHERE a.store_id=? AND r.code='store_owner' AND r.scope='store' AND u.status='active' LIMIT 1",[$store['id']]);
    if($owner){
        $repository=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
        $expected=$repository->countPublishedByStore($store['id'])>0?'done':'pending';
        $response=$get('/owner',$owner);
        if($response->getStatusCode()!==200 || !str_contains($response->getContent(),'data-launch-products="'.$expected.'"'))throw new RuntimeException('Published product readiness mismatch');
        $access=new App\System\Infrastructure\PlatformAccess($db);
        if($access->findActorId($owner,true)===null && $get($detail,$owner)->getStatusCode()!==403)throw new RuntimeException('Store owner gained platform access');
    }
    echo "PASS read-only live moderator/storefront/product preview, guest/owner denial, public isolation, published product readiness; no database writes\n";
}finally{$db->rollBack();}
