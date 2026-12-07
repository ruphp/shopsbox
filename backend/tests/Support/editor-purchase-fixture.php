<?php
declare(strict_types=1);
ob_start();require __DIR__.'/card-purchase-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$mode=$argv[1]??'compact';
$commerce=(new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize(['catalog'=>['purchase_controls'=>$mode,'show_variant_picker'=>true,'variant_picker'=>$argv[2]??'buttons']]);
$db=$em->getConnection();
$db->executeStatement('UPDATE stores SET theme_settings=? WHERE id=?',[json_encode(['configured'=>true,'sections'=>['featured'],'commerce_templates'=>$commerce],JSON_THROW_ON_ERROR),$fixture['a']['store']]);
echo json_encode($fixture['a'],JSON_THROW_ON_ERROR)."\n";
