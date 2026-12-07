<?php
declare(strict_types=1);
require __DIR__.'/verify-variant-creation.php';
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $checked=0;
    foreach($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        foreach(['/owner/buyers','/owner/buyers/settings','/owner/store/appearance','/owner/media?type=banners'] as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner page failed: '.$path);
            $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new DOMXPath($dom);
            if($path==='/owner/buyers'&&$xp->query('//input[@name="checkout_mode" or @name="account_enabled" or @name="guest_allowed"]')->length!==0)throw new RuntimeException('Policy remains on buyer list');
            if($path==='/owner/buyers/settings') {
                if($xp->query('//input[@type="radio" and @name="checkout_mode"]')->length!==3||$xp->query('//input[@name="checkout_mode" and @checked]')->length!==1)throw new RuntimeException('Three exclusive buyer modes required');
                $policy=$db->fetchAssociative('SELECT * FROM buyer_settings WHERE store_id=?',[$settings->storeId])?:['account_enabled'=>false,'guest_allowed'=>true];
                $mode=!filter_var($policy['account_enabled'],FILTER_VALIDATE_BOOLEAN)?'guest':(filter_var($policy['guest_allowed'],FILTER_VALIDATE_BOOLEAN)?'optional':'required');
                if($xp->query('//input[@name="checkout_mode" and @checked and @value="'.$mode.'"]')->length!==1)throw new RuntimeException('Saved buyer policy changed');
            }
            if($path==='/owner/store/appearance'&&$xp->query('//*[@data-style-preset]')->length!==10)throw new RuntimeException('Ten style choices required');
            if(str_starts_with($path,'/owner/media')&&$xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," is-banner ")]')->length!==10)throw new RuntimeException('Ten library banners required');
            $checked++;
        }
    }
    foreach(App\Tenant\Application\Service\StoreStylePresets::all() as $preset) {
        $file='public'.$preset['banner_url'];$size=getimagesize($file);if(!$size||$size[0]!==2172||$size[1]!==724||filesize($file)>250000)throw new RuntimeException('Banner invalid');
    }
    if(json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR))throw new RuntimeException('Existing store/buyer/catalog data changed');
    echo "PASS $checked owner pages; three saved buyer modes; ten ready styles and assets; existing store/buyer/catalog data unchanged; read-only\n";
} finally {$db->rollBack();}
