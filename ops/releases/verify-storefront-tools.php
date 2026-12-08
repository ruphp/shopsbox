<?php
declare(strict_types=1);
require __DIR__.'/verify-storefront-scripts.php';
$file=dirname($argv[1]).'/browser.json';$fixture=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$fixture['toolPages']=[];$headers=0;$quick=0;
foreach($fixture['publicPages'] as $page){
    $headers+=substr_count($page['html'],'data-header-cart-count');$quick+=substr_count($page['html'],'data-quick-order ');
    if(!str_contains($page['html'],'storefront-tools.js?v=20261208')||!str_contains($page['html'],'storefront-tools.css?v=20261208'))throw new RuntimeException('Storefront tools assets absent');
}
if($headers===0||$quick===0)throw new RuntimeException('No actual cart or quick-order markup');
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
    foreach($owners as $owner){
        $em->clear();$settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($owner['email']);if(!$settings)continue;
        $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner/store/appearance');$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
        if($response->getStatusCode()!==200||!str_contains($response->getContent(),'storefront_tools[placeholder_image_id]')||!str_contains($response->getContent(),'storefront_tools[icon_set]'))throw new RuntimeException('Actual style settings absent');
        $fixture['toolPages'][]=['url'=>$request->getUri(),'html'=>$response->getContent()];
        if(!$settings->publicStorefrontUrl())continue;
        $request=Symfony\Component\HttpFoundation\Request::create($settings->publicStorefrontUrl().'cart/summary');$request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));$response=$kernel->handle($request);$kernel->terminate($request,$response);$data=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
        if($response->getStatusCode()!==200||$data['count']!==0||$data['items']!==[]||!$response->headers->hasCacheControlDirective('no-store')||!in_array('Cookie',$response->getVary(),true))throw new RuntimeException('Cart summary scope/cache contract failed');
    }
    if(json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR))throw new RuntimeException('Storefront tools changed business data');
}finally{$db->rollBack();}
file_put_contents($file,json_encode($fixture,JSON_THROW_ON_ERROR));chmod($file,0600);
echo "PASS actual header/quick-order UI, style settings, private empty cart summaries; no order/media/settings writes\n";
