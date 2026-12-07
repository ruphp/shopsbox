<?php
declare(strict_types=1);
require __DIR__.'/verify-dark-hero.php';
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $checked=0;$public=0;$export=[];
    foreach ($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        foreach (['/owner','/owner/store/pages','/owner/store/pages/cookies'] as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if ($response->getStatusCode()!==200) throw new RuntimeException('Owner followup page failed: '.$path);
            if ($path==='/owner' && str_contains($response->getContent(),'data-owner-overview-intro=')) throw new RuntimeException('Ordinary GET still offers automatic intro');
            if ($path==='/owner' && $settings->publicStorefrontUrl() && !str_contains($response->getContent(),'href="'.$settings->publicStorefrontUrl().'"')) throw new RuntimeException('Published owner link still uses technical URL');
            $checked++;
        }
        if (!$settings->publicStorefrontUrl()) continue;
        foreach (['','cookies'] as $path) {
            $request=Symfony\Component\HttpFoundation\Request::create($settings->publicStorefrontUrl().$path);
            $request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            if ($response->getStatusCode()!==200) throw new RuntimeException('Public store followup page failed');
            $html=$response->getContent();
            if (!str_contains($html,'data-store-cookie-banner') || !str_contains($html,'data-store-cookie-scope="'.$settings->storeId.'"')) throw new RuntimeException('Store cookie scope missing');
            if (str_contains($html,'https://mc.yandex.ru/metrika/tag.js') || str_contains($html,'https://mc.yandex.ru/watch/')) throw new RuntimeException('Merchant analytics still loads before consent');
            if (str_contains($html,'Продолжая пользоваться сайтом shopsbox.ru')) throw new RuntimeException('Root cookie text remains on store');
            $export[$settings->publicStorefrontUrl().$path]=$html;$public++;
        }
    }
    if (json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR)) throw new RuntimeException('Business data or launch/merchant-page history changed');
    if ($export) { $file=dirname($argv[1]).'/public-browser.json';file_put_contents($file,json_encode($export,JSON_THROW_ON_ERROR));chmod($file,0600); }
    echo "PASS $checked owner followup pages, $public public cookie/home pages, no old-store automatic intro, public host links, no eager analytics, unchanged merchant/launch/business data; read-only\n";
} finally {$db->rollBack();}
