<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$db=$em->getConnection();$repository=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
$db->beginTransaction();
try {
    foreach(['draft','active','archived'] as $status) foreach(['draft','pending_review','published','rejected','blocked'] as $publication) {
        $db->executeStatement('UPDATE products SET status=?,publication_status=? WHERE id=?',[$status,$publication,$fixture['a']['product']]);$em->clear();
        $expected=(int)($status==='active' && $publication==='published');
        if($repository->countPublishedByStore($fixture['a']['store'])!==$expected) throw new RuntimeException('Incorrect published product count');
        if($repository->countPublishedByStore($fixture['b']['store'])!==1) throw new RuntimeException('Cross-store count leak');
        if($repository->findByStore($fixture['a']['store'],$fixture['a']['product'])->publicationStatus!==$publication) throw new RuntimeException('Product view loses publication status');
    }
    echo "PASS 15 product/publication combinations, published count scoped to store, DTO publication status preserved; local transaction rolled back\n";
}finally{$db->rollBack();}
