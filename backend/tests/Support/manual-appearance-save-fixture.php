<?php
declare(strict_types=1);
ob_start();require __DIR__.'/thematic-start-fixture.php';$fixtures=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$target=$fixtures['flowers'];
$theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$target['store']]),true,512,JSON_THROW_ON_ERROR);
$theme['configured']=true;$theme['starter_preset']=false;unset($theme['appearance_draft']);
$db->executeStatement("UPDATE stores SET status='active',publication_status='published',public_subdomain=:slug,theme_settings=CAST(:theme AS jsonb) WHERE id=:id AND tenant_id=:tenant",['slug'=>$target['slug'],'theme'=>json_encode($theme,JSON_THROW_ON_ERROR),'id'=>$target['store'],'tenant'=>$target['tenant']]);
$target['revisionCount']=(int)$db->fetchOne('SELECT count(*) FROM store_appearance_revisions WHERE store_id=?',[$target['store']]);
echo json_encode($target,JSON_THROW_ON_ERROR).PHP_EOL;
