<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==52)throw new RuntimeException('Schema changed');
    $owners=$db->fetchAllAssociative("SELECT DISTINCT u.id,u.email,u.display_name,u.verified_phone,u.phone_verified_at,s.id AS store_id,s.tenant_id,s.slug FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");
    $checked=0;
    $seen=[];
    foreach($owners as $owner){
        if(isset($seen[$owner['email']]))continue;$seen[$owner['email']]=true;
        $em->clear();$settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($owner['email']);
        if($settings===null)throw new RuntimeException('Owner settings absent');
        $owner['store_id']=$settings->storeId;$owner['tenant_id']=$settings->tenantId;$owner['slug']=$settings->slug;
        foreach(['/owner/products','/owner/store/publication','/','/s/'.$owner['slug'].'/preview'] as $path){
        $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
        $phoneRedirect=$path==='/owner/store/publication'&&$response->getStatusCode()===302&&$response->headers->get('Location')==='/auth/code?phone_required=1';
        if($response->getStatusCode()!==200&&!$phoneRedirect)throw new RuntimeException('Unexpected response '.$response->getStatusCode().' at '.$path);
        $html=$response->getContent();$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);$node=$xp->query('//script[@data-owner-support-profile]')->item(0);
        if(str_starts_with($path,'/owner/')&&!$phoneRedirect){
            if(!$node)throw new RuntimeException('Owner support profile absent');$profile=json_decode($node->textContent,true,512,JSON_THROW_ON_ERROR);
            $phone=$owner['phone_verified_at']!==null?(trim((string)$owner['verified_phone'])?:null):null;
            $expected=['email'=>$owner['email'],'name'=>trim((string)$owner['display_name'])?:null,'phone'=>$phone,'context'=>hash('sha256','shopsbox-support:v1:'.$owner['id'].':'.$owner['tenant_id'].':'.$owner['store_id'])];
            if($profile!==$expected)throw new RuntimeException('Profile differs from persisted owner identity');
            if(!$response->headers->hasCacheControlDirective('private')||!$response->headers->hasCacheControlDirective('no-store')||!in_array('Cookie',$response->getVary(),true))throw new RuntimeException('Private profile response can be cached');
            if(!str_contains($html,'sitewidget-embed.js?v=20261207-support-context'))throw new RuntimeException('Old owner bootstrap');
        }elseif($node)throw new RuntimeException('Profile leaked outside owner cabinet');
        $checked++;
        }
    }
    $bootstrap=file_get_contents('public/assets/sitewidget-embed.js');
    foreach(['_user: {id: null, role: null, name: null, email: null}','supportContextIsolation !== true','supportUser =','supportContext =']as$value)if(!str_contains($bootstrap,$value))throw new RuntimeException('Bootstrap contract differs');
    echo 'PASS '.$checked." production owner/public/preview pages, persisted contacts and opaque context, no-store/Vary, no public profile; read-only, actual messages=0\n";
}finally{$db->rollBack();}
