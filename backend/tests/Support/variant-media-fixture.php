<?php
declare(strict_types=1);
ob_start(); require __DIR__.'/variant-gallery-fixture.php';
$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$commerce=(new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize(['catalog'=>['purchase_controls'=>'compact','show_variant_picker'=>true,'variant_picker'=>'select']]);
$db=$em->getConnection();
$db->executeStatement('UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,\'{commerce_templates}\',CAST(? AS jsonb)) WHERE id=?',[json_encode($commerce,JSON_THROW_ON_ERROR),$fixture['a']['store']]);
$fixture['a']['productSlug']=$db->fetchOne('SELECT slug FROM products WHERE id=?',[$fixture['a']['product']]);
echo json_encode($fixture,JSON_THROW_ON_ERROR)."\n";
