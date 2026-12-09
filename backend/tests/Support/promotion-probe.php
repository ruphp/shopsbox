<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev')throw new RuntimeException('Dedicated promotion QA only');
$kernel=new Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$action=$argv[1] ?? '';$store=$argv[2] ?? '';
if(!Uuid::isValid($store) || !$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'promo-%'",[$store]))throw new RuntimeException('Local promotion fixture required');
if($action==='inspect')echo json_encode(['coupons'=>$db->fetchAllAssociative('SELECT id,code,used_count,revision FROM store_coupons WHERE store_id=? ORDER BY code',[$store]),'orders'=>$db->fetchAllAssociative('SELECT id,total_minor,items_total_minor,discount_minor,discount_snapshot FROM customer_orders WHERE store_id=? ORDER BY created_at,id',[$store]),'redemptions'=>(int)$db->fetchOne('SELECT COUNT(*) FROM coupon_redemptions WHERE store_id=?',[$store])],JSON_THROW_ON_ERROR);
elseif(in_array($action,['expire','change','off'],true)) {
    $code=\App\Commerce\Promotions\CouponRule::code($argv[3] ?? 'DEMO10');
    $update=match($action){'expire'=>"ends_at=CURRENT_TIMESTAMP-INTERVAL '1 minute'",'change'=>'value=2000',default=>'enabled=FALSE'};
    $db->executeStatement('UPDATE store_coupons SET '.$update.',revision=? WHERE store_id=? AND code=?',[Uuid::v7()->toRfc4122(),$store,$code]);
} elseif(in_array($action,['track-zero','untrack'],true)) {
    $product=$argv[3] ?? '';(new \App\Commerce\Inventory\InventoryService($db))->tracking($store,$product,'',$action==='track-zero');
} elseif(in_array($action,['progress-on','progress-off'],true)) {
    $db->executeStatement("UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,'{storefront_tools}',COALESCE(theme_settings::jsonb->'storefront_tools','{}'::jsonb) || ?::jsonb) WHERE id=?",[json_encode(['delivery_progress'=>$action==='progress-on'],JSON_THROW_ON_ERROR),$store]);
} elseif($action==='dark') {
    $preset=\App\Tenant\Application\Service\StoreStylePresets::all()['mint-night'];$style=array_intersect_key($preset,array_flip(['primary_color','font_family','color_scheme','button_text_color','design_tokens']));
    $db->executeStatement('UPDATE stores SET theme_settings=theme_settings::jsonb || ?::jsonb WHERE id=?',[json_encode($style,JSON_THROW_ON_ERROR),$store]);
} else throw new RuntimeException('Unsupported probe');
