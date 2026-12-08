<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$db=$em->getConnection();$before=$db->fetchOne('SELECT view_count FROM products WHERE id=?',[$fixture['a']['product']]);
$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/s/'.$fixture['a']['slug'].'/products/test-product');
$request->headers->set('User-Agent','ShopsBoxReleaseVerifierBot/1.0');
$request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    if ($response->getStatusCode()!==200) throw new RuntimeException('Read-only public product render failed');
    if (!str_contains($response->getContent(),'data-gallery-placeholder')) throw new RuntimeException('Gallery placeholder absent');
    if ($before!==$db->fetchOne('SELECT view_count FROM products WHERE id=?',[$fixture['a']['product']])) throw new RuntimeException('Verifier counted a product view');
    echo "PASS real public product read-only render, bot view exclusion and photo placeholder\n";
} finally { $db->rollBack(); }
