<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==53)throw new RuntimeException('Schema changed');
    $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");$checked=0;
    foreach($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        if(!$settings)throw new RuntimeException('Owner settings absent');
        $paths=['/owner/products/new'];
        foreach($db->fetchFirstColumn('SELECT id FROM products WHERE store_id=?',[$settings->storeId]) as $id)$paths[]='/owner/products/'.$id;
        foreach($paths as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner response failed');$html=$response->getContent();
            if(!str_ends_with($path,'/new'))foreach(['два варианта одного товара','Цена задаётся варианту, а не отдельному цвету или размеру.','Фотографии варианта'] as $text)if(!str_contains($html,$text))throw new RuntimeException('Stale variant explanation');
            if(str_contains($html,'Фотографии комплектации')||str_contains($html,'Загрузить фото комплектации'))throw new RuntimeException('Obsolete gallery terminology');
            if(str_contains($html,'правила ухода'))throw new RuntimeException('Stale general characteristic example');
            $checked++;
        }
    }
    echo "PASS $checked actual owner forms read-only; combination pricing example, variant photo labels; no data writes\n";
} finally {$db->rollBack();}
