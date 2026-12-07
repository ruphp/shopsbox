<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$db=$em->getConnection();
$user=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User::class,$fixture['a']['actor']);
$role=$em->getRepository(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Role::class)->findOneBy(['code'=>'platform_moderator','scope'=>'platform']);
if(!$role)throw new RuntimeException('Local moderator role missing');
$em->persist(new App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$user,$role,null,null));
$em->flush();
$db->executeStatement("UPDATE stores SET status='draft',publication_status='pending_review',publication_owner_name='QA owner',publication_email='review@example.test',publication_phone='+70000000000',publication_terms_accepted_at=CURRENT_TIMESTAMP,public_subdomain=?,public_description='QA description',seller_legal_name='QA seller',seller_inn='1234567890',delivery_text='QA delivery',payment_text='QA payment' WHERE id=?",[$fixture['a']['slug'],$fixture['a']['store']]);
$db->executeStatement("UPDATE products SET status='draft',publication_status='draft',name='QA draft product' WHERE id=?",[$fixture['a']['product']]);
$db->executeStatement("UPDATE products SET slug='other-store-only' WHERE id=?",[$fixture['b']['product']]);
$pages=new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineMerchantPagesRepository($db);
$pages->write($fixture['a']['email'],$fixture['a']['store'],new App\Tenant\Domain\MerchantPageDraft('contacts','QA contacts','QA seller contacts'),'', 'publish');
echo json_encode($fixture,JSON_THROW_ON_ERROR);
