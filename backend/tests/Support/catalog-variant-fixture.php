<?php
declare(strict_types=1);
ob_start();require __DIR__.'/variant-picker-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$owner=$fixture['a'];$s=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class,$owner['store']);
for($n=0;$n<14;$n++){
 $p=new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$s->tenant(),$s,null,'Товар выбора '.$n,'variant-card-'.$n,'Local card fixture',App\Catalog\Domain\ProductStatus::ACTIVE,'20.00');$p->approvePublication(null);$em->persist($p);
 foreach(['Первый','Второй']as$i=>$name)$em->persist(new App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$s->tenant(),$s,$p,$name,'CARD-'.$n.'-'.$i,$i?'10.00':'0.00',true));
}
$em->flush();echo json_encode($fixture,JSON_THROW_ON_ERROR);
