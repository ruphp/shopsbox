<?php
declare(strict_types=1);
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if ((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==(int)(getenv('SHOPSBOX_EXPECTED_MIGRATIONS')?:54)) throw new RuntimeException('Schema changed');
    $owners=$db->fetchAllAssociative("SELECT DISTINCT u.id,u.email,u.display_name,u.verified_phone,u.phone_verified_at FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.id");
    $checked=0;$seen=[];$pages=[];
    foreach ($owners as $owner) {
        if (isset($seen[$owner['email']])) continue;
        $seen[$owner['email']]=true;$em->clear();
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($owner['email']);
        if ($settings===null) throw new RuntimeException('Owner settings absent');
        foreach (['/owner/products','/owner/store/publication','/','/s/'.$settings->slug.'/preview'] as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
            $session->set('shopsbox_auth_email',$owner['email']);$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            $phoneRedirect=$path==='/owner/store/publication'&&$response->getStatusCode()===302&&$response->headers->get('Location')==='/auth/code?phone_required=1';
            if ($response->getStatusCode()!==200&&!$phoneRedirect) throw new RuntimeException('Unexpected response at '.$path);
            $html=$response->getContent();$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);$node=$xp->query('//script[@data-owner-support-profile]')->item(0);$profile=null;
            if (str_starts_with($path,'/owner/')&&!$phoneRedirect) {
                if (!$node) throw new RuntimeException('Private profile absent');
                $profile=json_decode($node->textContent,true,512,JSON_THROW_ON_ERROR);
                $phone=$owner['phone_verified_at']!==null?(trim((string)$owner['verified_phone'])?:null):null;
                $expected=['id'=>$owner['id'],'email'=>$owner['email'],'name'=>trim((string)$owner['display_name'])?:null,'phone'=>$phone,'context'=>hash('sha256','shopsbox-support:v1:'.$owner['id'].':'.$settings->tenantId.':'.$settings->storeId)];
                if ($profile!==$expected||!Symfony\Component\Uid\Uuid::isValid($profile['id'])) throw new RuntimeException('Profile differs from persisted active owner');
                if (!$response->headers->hasCacheControlDirective('private')||!$response->headers->hasCacheControlDirective('no-store')||!in_array('Cookie',$response->getVary(),true)) throw new RuntimeException('Private profile is cacheable');
                if (!str_contains($html,'sitewidget-embed.js?v=20261208-support-user')) throw new RuntimeException('Old host bootstrap');
                if ($path==='/owner/products') $pages[]=['html'=>$html,'status'=>200,'cache'=>$response->headers->get('Cache-Control'),'profile'=>$profile];
            } elseif ($node) throw new RuntimeException('Owner profile leaked to public/preview');
            $checked++;
        }
    }
    $export=[];foreach (array_slice($pages,0,3) as $index=>$page) $export[chr(97+$index)]=$page;
    foreach (['guest'=>'/auth/login','public'=>'/'] as $key=>$path) {
        $em->clear();$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);
        $request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
        $response=$kernel->handle($request);$kernel->terminate($request,$response);
        if ($response->getStatusCode()!==200||str_contains($response->getContent(),'data-owner-support-profile')) throw new RuntimeException('Anonymous profile leakage');
        $export[$key]=['html'=>$response->getContent(),'status'=>200,'cache'=>$response->headers->get('Cache-Control'),'profile'=>null];$checked++;
    }
    $bootstrap=file_get_contents('public/assets/sitewidget-embed.js');
    foreach (['_user: {id: null, role: null, name: null, email: null}','supportContextUser !== true','api.setSupportContext(','api.update()','script.addEventListener(\'load\''] as $value) if (!str_contains($bootstrap,$value)) throw new RuntimeException('Bootstrap contract differs');
    if (str_contains($bootstrap,'supportUser')) throw new RuntimeException('Duplicate profile remains');
    if (json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR)) throw new RuntimeException('Business data changed');
    $file=dirname($argv[1]).'/browser.json';file_put_contents($file,json_encode(['pages'=>$export],JSON_THROW_ON_ERROR));chmod($file,0600);
    echo 'PASS '.$checked." actual owner/public/preview pages, persisted UUID/contact profile, no-store/Vary, no duplicate bootstrap, unchanged business data; read-only, no provider requests\n";
} finally { $db->rollBack(); }
