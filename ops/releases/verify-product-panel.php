<?php
declare(strict_types=1);
require __DIR__.'/verify-variant-visibility.php';
$fixture=json_decode(file_get_contents(dirname($argv[1]).'/browser.json'),true,512,JSON_THROW_ON_ERROR);
$fixture['publicPages']=[];$checked=0;
foreach ($fixture['variantPages'] as $page) {
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$page['html']);$xp=new DOMXPath($dom);
    if ($xp->query('//aside[@data-product-publication-panel]')->length!==1) throw new RuntimeException('Publication panel absent');
    foreach ($xp->query('//aside[@data-product-publication-panel]//a[@target]') as $link) if ($link->getAttribute('target')!=='_blank'||!str_contains($link->getAttribute('rel'),'noopener')) throw new RuntimeException('Storefront link must use a protected new tab');
    if (!str_contains($page['html'],'product-form.js?v=20261208-publication-panel')) throw new RuntimeException('Old product script');
    $checked++;
}
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    foreach ($owners as $owner) {
        $em->clear();$settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($owner['email']);
        if (!$settings?->publicStorefrontUrl()) continue;
        $paths=['','products'];
        foreach ($db->fetchFirstColumn("SELECT slug FROM products WHERE store_id=? AND status='active' AND publication_status='published' ORDER BY id LIMIT 2",[$settings->storeId]) as $slug) $paths[]='products/'.rawurlencode($slug);
        foreach ($paths as $path) {
            $em->clear();$request=Symfony\Component\HttpFoundation\Request::create($settings->publicStorefrontUrl().$path);
            $request->headers->set('User-Agent','ShopsBoxReleaseVerifierBot/1.0');
            $request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            if ($response->getStatusCode()!==200) throw new RuntimeException('Actual public storefront failed');
            $fixture['publicPages'][$request->getUri()]=['html'=>$response->getContent()];
        }
    }
} finally { $db->rollBack(); }
$file=dirname($argv[1]).'/browser.json';file_put_contents($file,json_encode($fixture,JSON_THROW_ON_ERROR));chmod($file,0600);
echo "PASS $checked actual publication panels, new-tab links and ".count($fixture['publicPages'])." public product/home/catalog pages; read-only, no status or message writes\n";
