<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==54)throw new RuntimeException('Schema changed');
    if(json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR))throw new RuntimeException('Existing catalog/media/stock/order data changed');
    $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");$checked=0;$variants=0;
    foreach($owners as $email) {
        $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($email);
        if(!$settings)throw new RuntimeException('Owner settings absent');
        $paths=['/owner/products/new'=>null];foreach($db->fetchAllAssociative('SELECT id,slug,status,publication_status FROM products WHERE store_id=?',[$settings->storeId]) as $item)$paths['/owner/products/'.$item['id']]=$item;
        foreach($paths as $path=>$item) {
            $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
            $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
            if($response->getStatusCode()!==200)throw new RuntimeException('Owner response failed');
            $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new DOMXPath($dom);
            if(!str_ends_with($path,'/new')) {
                if($xp->query('//details[@data-existing-variant and @open]')->length!==0)throw new RuntimeException('Existing editor expanded by default');
                foreach($xp->query('//details[@data-existing-variant]') as $editor) {
                    if($xp->query('./summary/span[contains(@class,"variant-editor__name") or contains(@class,"variant-editor__sku") or contains(@class,"variant-editor__price")]',$editor)->length!==3)throw new RuntimeException('Compact name/SKU/price absent');
                    if($xp->query('./summary/label/input[@data-variant-active-toggle]',$editor)->length!==1 || $xp->query('./summary/span[contains(@class,"variant-editor__photo")]/img',$editor)->length!==1)throw new RuntimeException('Variant availability/photo absent');
                    if($xp->query('./form[@data-variant-price-form]',$editor)->length!==1)throw new RuntimeException('Existing editor form missing');
                    $variants++;
                }
                if($xp->query('//*[@data-variant-creation]//form[@data-new-variant]')->length!==1)throw new RuntimeException('Manual creation not separate');
                if($xp->query('//details[@data-existing-variant]')->length>0 && $xp->query('//form[@data-save-variants]')->length!==1)throw new RuntimeException('Batch save absent');
                if($xp->query('//form[@data-generate-variants and not(ancestor::*[@data-variant-creation])]')->length!==0)throw new RuntimeException('Generator remains above existing list');
                if($xp->query('//form[@data-generate-variants]')->length===1) {
                    if($xp->query('//*[@data-variant-creation-method and @type="radio"]')->length!==2)throw new RuntimeException('Creation method choices absent');
                    if($xp->query('//*[@data-variant-creation-method and @value="manual" and @checked]')->length!==1)throw new RuntimeException('Initial manual choice missing');
                }
                if($item['status']==='active'&&$item['publication_status']==='published') {
                    $public='/s/'.$settings->slug.'/products/'.$item['slug'];$preview='/s/'.$settings->slug.'/preview/products/'.$item['slug'];
                    $expected=$settings->status==='active'&&$settings->publicationStatus==='published'?'https://'.($settings->publicSubdomain?:$settings->slug).'.shopsbox.ru/products/'.$item['slug']:$preview;
                    if($xp->query('//a[@href="'.$expected.'"]')->length!==1)throw new RuntimeException('Owner product view link incorrect');
                    if($expected===$preview) {
                        foreach([[$email,$public,303],[null,$public,404],[$email,$preview,200]] as [$actor,$target,$status]) {
                            $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());if($actor!==null)$session->set('shopsbox_auth_email',$actor);
                            $r=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$target);$r->setSession($session);$reply=$kernel->handle($r);$kernel->terminate($r,$reply);
                            if($reply->getStatusCode()!==$status)throw new RuntimeException('Private preview/public isolation regression');
                            if($status===303 && $reply->headers->get('Location')!==$preview)throw new RuntimeException('Owner preview redirect incorrect');
                            if($status===200 && !str_contains($reply->headers->get('X-Robots-Tag',''),'noindex'))throw new RuntimeException('Private preview not protected');
                        }
                    }
                }
            }
            $checked++;
        }
    }
    echo "PASS $checked actual owner forms; $variants collapsed existing variants; batch save; private preview/guest isolation; catalog/media/stock/orders unchanged; read-only, no messages/generation/orders\n";
} finally {$db->rollBack();}
