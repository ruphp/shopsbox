<?php
declare(strict_types=1);
ob_start();require __DIR__.'/manual-appearance-save-fixture.php';$target=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$target['store']]),true,512,JSON_THROW_ON_ERROR);
$theme=\App\Tenant\Application\Service\StorefrontKitBlueprint::build($theme,'Тест фона','flowers','orchid');
$db->executeStatement('UPDATE stores SET theme_settings=CAST(? AS jsonb) WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$target['store']]);
echo json_encode($target,JSON_THROW_ON_ERROR).PHP_EOL;
