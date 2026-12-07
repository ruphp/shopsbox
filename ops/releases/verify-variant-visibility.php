<?php
declare(strict_types=1);
require __DIR__.'/verify-owner-support-user.php';
$fixture=json_decode(file_get_contents(dirname($argv[1]).'/browser.json'),true,512,JSON_THROW_ON_ERROR);
$fixture['variantPages']=[];
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    foreach ($owners as $owner) {
        $em->clear();$settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($owner['email']);
        if ($settings===null) continue;
        foreach ($db->fetchFirstColumn('SELECT id FROM products WHERE store_id=? ORDER BY id LIMIT 20',[$settings->storeId]) as $productId) {
            $em->clear();$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner/products/'.$productId);
            $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request->setSession($session);
            $response=$kernel->handle($request);$kernel->terminate($request,$response);
            if ($response->getStatusCode()!==200) throw new RuntimeException('Actual product form failed');
            $fixture['variantPages'][$request->getUri()]=['html'=>$response->getContent()];
        }
    }
} finally { $db->rollBack(); }
$checked=0;
foreach ($fixture['variantPages'] as $page) {
    if (str_contains($page['html'],'data-save-variants')) throw new RuntimeException('Batch save button remains');
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$page['html']);$xp=new DOMXPath($dom);
    foreach ($xp->query('//details[@data-existing-variant]') as $row) {
        $button=$xp->query('./summary/button[@data-variant-active-toggle]',$row)->item(0);
        if (!$button||$button->getAttribute('type')!=='button'||!str_ends_with($button->getAttribute('data-visibility-url'),'/visibility')) throw new RuntimeException('Visibility button absent');
        if ($xp->query('./summary//input[@type="checkbox"]',$row)->length!==0) throw new RuntimeException('Summary checkbox remains');
        $field=$xp->query('./form[@data-variant-id]//input[@name="active"]',$row)->item(0);
        if (!$field||$button->getAttribute('aria-pressed')!==($field->hasAttribute('checked')?'true':'false')) throw new RuntimeException('Visibility does not match persisted state');
        $checked++;
    }
}
if ($checked===0) throw new RuntimeException('No actual variant rows checked');
$file=dirname($argv[1]).'/browser.json';file_put_contents($file,json_encode($fixture,JSON_THROW_ON_ERROR));chmod($file,0600);
echo "PASS $checked actual variant eye controls, persisted published/hidden state, no selection checkbox or batch button; read-only, no visibility writes\n";
