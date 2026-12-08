<?php
declare(strict_types=1);
putenv('SHOPSBOX_EXPECTED_MIGRATIONS=55');
require __DIR__.'/verify-product-panel.php';
$fixture=json_decode(file_get_contents(dirname($argv[1]).'/browser.json'),true,512,JSON_THROW_ON_ERROR);
$fixture['mediaPages']=[];$fixture['appearancePages']=[];
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    foreach ($owners as $owner) {
        foreach (['/owner/media?type=image','/owner/media?type=banners','/owner/store/appearance'] as $path) {
            $em->clear();$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);
            $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request->setSession($session);
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            if ($response->getStatusCode()!==200) throw new RuntimeException('Media/editor GET failed');
            $key=str_contains($path,'appearance')?'appearancePages':'mediaPages';
            $fixture[$key][]=['url'=>$request->getUri(),'html'=>$response->getContent()];
        }
    }
    foreach ($fixture['variantPages'] as $page) {
        if (!str_contains($page['html'],'variant-media.js?v=20261208')||!str_contains($page['html'],'data-variant-media-dialog')) throw new RuntimeException('Photo workflow missing');
    }
    if ($db->fetchOne('SELECT 1 FROM store_media_folders WHERE product_id IS NOT NULL LIMIT 1')) throw new RuntimeException('Read-only GET created product folder');
    if (json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR)) throw new RuntimeException('Media workflow changed business data');
} finally { $db->rollBack(); }
$file=dirname($argv[1]).'/browser.json';file_put_contents($file,json_encode($fixture,JSON_THROW_ON_ERROR));chmod($file,0600);
echo 'PASS actual media/banner/editor pages, new photo workflow, no GET folder creation; all existing business data unchanged'."\n";
