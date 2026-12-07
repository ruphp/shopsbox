<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR)['a'];
$db=$em->getConnection();
$db->executeStatement("UPDATE stores SET publication_status='pending_review',public_description='Local ready store',contact_email='local-only@example.test',contact_phone='+70000000000',theme_settings='{\"configured\":true}' WHERE id=?",[$fixture['store']]);
$inventory=new App\Commerce\Inventory\InventoryService($db);
$inventory->directory($fixture['store'],'warehouse','Склад проверки');
$inventory->directory($fixture['store'],'supplier','Поставщик проверки','Local contact');
$view=(new App\Tenant\Application\UseCase\ShowStoreSettingsUseCase(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em)))->execute($fixture['email']);
(new App\Commerce\Notifications\NotificationRecipients($db,'local-ui-secret'))->add($view,'Получатель проверки',$fixture['email']);
echo json_encode($fixture,JSON_THROW_ON_ERROR);
