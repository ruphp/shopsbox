<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==54)throw new RuntimeException('Schema changed');
    $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");$checked=0;$variants=0;
    foreach($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        if(!$settings)throw new RuntimeException('Owner settings absent');
        $paths=['/owner/products/new'];foreach($db->fetchFirstColumn('SELECT id FROM products WHERE store_id=?',[$settings->storeId]) as $id)$paths[]='/owner/products/'.$id;
        foreach($paths as $path) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner response failed');
            $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new DOMXPath($dom);
            if(!str_ends_with($path,'/new')) {
                if($xp->query('//details[@data-existing-variant and @open]')->length!==0)throw new RuntimeException('Existing editor expanded by default');
                foreach($xp->query('//details[@data-existing-variant]') as $editor) {
                    if($xp->query('./summary/span',$editor)->length!==3)throw new RuntimeException('Compact name/SKU/price absent');
                    if($xp->query('./form[@data-variant-price-form]',$editor)->length!==1)throw new RuntimeException('Existing editor form missing');
                    $variants++;
                }
                if($xp->query('//*[@data-variant-creation]//form[@data-new-variant]')->length!==1)throw new RuntimeException('Manual creation not separate');
                if($xp->query('//form[@data-generate-variants and not(ancestor::*[@data-variant-creation])]')->length!==0)throw new RuntimeException('Generator remains above existing list');
                if($xp->query('//form[@data-generate-variants]')->length===1) {
                    if($xp->query('//*[@data-variant-creation-method and @type="radio"]')->length!==2)throw new RuntimeException('Creation method choices absent');
                    if($xp->query('//*[@data-variant-creation-method and @value="manual" and @checked]')->length!==1)throw new RuntimeException('Initial manual choice missing');
                }
            }
            $checked++;
        }
    }
    echo "PASS $checked actual owner forms; $variants collapsed existing variants; separate manual/automatic creation; schema unchanged; read-only, no messages/generation/orders\n";
} finally {$db->rollBack();}
