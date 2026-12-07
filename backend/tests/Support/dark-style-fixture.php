<?php
declare(strict_types=1);
ob_start();require __DIR__.'/appearance-preview-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$preset=App\Tenant\Application\Service\StoreStylePresets::all()[$argv[1]??'violet-night']??null;
if(!$preset||$preset['color_scheme']!=='dark')throw new RuntimeException('Dark preset required');
$storedTheme=$db->fetchOne('SELECT theme_settings::text FROM stores WHERE id=?',[$fixture['a']['store']]);
$theme=array_replace($storedTheme?json_decode($storedTheme,true,512,JSON_THROW_ON_ERROR):[],App\Tenant\Application\Service\StoreStylePresets::initialTheme('Магазин QA',$preset['id']));
unset($theme['starter_preset']);$theme['configured']=true;$custom=($argv[2]??'')==='custom';
if($custom){$theme['chrome']=['header'=>App\Tenant\Application\Service\StoreChromeNormalizer::HEADER,'footer'=>App\Tenant\Application\Service\StoreChromeNormalizer::FOOTER];$theme['chrome']['header']['background']='#ffffff';$theme['chrome']['footer']['background']='#ffffff';}
$db->executeStatement('UPDATE stores SET theme_settings=? WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$fixture['a']['store']]);
$db->executeStatement('INSERT INTO buyer_settings(store_id,account_enabled,guest_allowed) VALUES (?,TRUE,TRUE) ON CONFLICT(store_id) DO UPDATE SET account_enabled=TRUE,guest_allowed=TRUE',[$fixture['a']['store']]);
echo json_encode(['owner'=>$fixture['a'],'preset'=>$preset,'custom'=>$custom],JSON_THROW_ON_ERROR)."\n";
