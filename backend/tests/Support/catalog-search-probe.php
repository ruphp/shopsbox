<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev')throw new RuntimeException('Dedicated local catalog QA required');
$kernel=new Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();$store=$argv[2] ?? '';
if(!\Symfony\Component\Uid\Uuid::isValid($store) || !$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'catalog-%'",[$store]))throw new RuntimeException('Local catalog fixture required');
if(($argv[1] ?? '')==='off'){$theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$store]),true,32,JSON_THROW_ON_ERROR);foreach(['search_enabled','filters_enabled','sort_enabled'] as $key)$theme['commerce_templates']['catalog'][$key]=false;$db->executeStatement('UPDATE stores SET theme_settings=?::jsonb WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store]);}
elseif(($argv[1] ?? '')==='dark'){$preset=\App\Tenant\Application\Service\StoreStylePresets::all()['mint-night'];$style=array_intersect_key($preset,array_flip(['primary_color','font_family','color_scheme','button_text_color','design_tokens']));$db->executeStatement('UPDATE stores SET theme_settings=theme_settings::jsonb || ?::jsonb WHERE id=?',[json_encode($style,JSON_THROW_ON_ERROR),$store]);}
elseif(($argv[1] ?? '')==='bag')$db->executeStatement("UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,'{storefront_tools}',COALESCE(theme_settings::jsonb->'storefront_tools','{}'::jsonb) || '{\"icon_set\":\"bag\"}'::jsonb) WHERE id=?",[$store]);
elseif(in_array($argv[1] ?? '',['reserve-all','release-all'],true))$db->executeStatement('UPDATE stock_balances SET reserved='.($argv[1]==='reserve-all'?'on_hand':'0').' WHERE store_id=?',[$store]);
elseif(in_array($argv[1] ?? '',['favorites-on','favorites-off'],true))$db->executeStatement("UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,'{commerce_templates,catalog,favorites_enabled}',?::jsonb) WHERE id=?",[$argv[1]==='favorites-on'?'true':'false',$store]);
elseif(in_array($argv[1] ?? '',['hide-roses','show-roses'],true))$db->executeStatement('UPDATE products SET publication_status=? WHERE store_id=? AND slug=?',[$argv[1]==='hide-roses'?'draft':'published',$store,'roses']);
else throw new RuntimeException('Unsupported action');
