<?php
declare(strict_types=1);
use App\Kernel;
use App\Commerce\Promotions\CouponService;
use App\Catalog\Domain\{ProductStatus,ProductPricingMode};
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\{Product,ProductVariant};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant,Store,User,Role,UserRoleAssignment};
use App\Sales\Domain\DeliverySettings;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev') throw new RuntimeException('Dedicated local promotion QA only');
$kernel=new Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$id=static fn():string=>Uuid::v7()->toRfc4122();$tag=bin2hex(random_bytes(4));$result=[];
$role=$em->getRepository(Role::class)->findOneBy(['code'=>'store_owner','scope'=>'store']);
if(!$role){$role=new Role($id(),'store_owner','Владелец','store',[]);$em->persist($role);$em->flush();}
foreach(['a','b'] as $letter) {
    $slug='promo-'.$tag.'-'.$letter;$email=$slug.'@example.test';$tenant=new Tenant($id(),'Promotion QA','active',$email);
    $store=new Store($id(),$tenant,'Мастерская цветов',$slug,$slug.'.shopsbox.local','active','RUB','Asia/Yekaterinburg');$store->approvePublication(null);
    $user=new User($id(),$tenant,$email,'QA owner','active',false);$user->setPasswordHash(password_hash('Workflow-local-2026!',PASSWORD_BCRYPT,['cost'=>4]));
    $product=new Product($id(),$tenant,$store,null,'Букет Тёплый вечер','warm-evening','Локальный тестовый товар',ProductStatus::ACTIVE,'1200.00');$product->approvePublication(null);
    $variable=new Product($id(),$tenant,$store,null,'Букет Нежность','tenderness','Локальный тест вариантов',ProductStatus::ACTIVE,'0.00',ProductPricingMode::INDIVIDUAL);$variable->approvePublication(null);
    $variant=new ProductVariant($id(),$tenant,$store,$variable,'Большой','QA-'.$tag.'-'.$letter,'1500.00',true);
    foreach([$tenant,$store,$user,new UserRoleAssignment($id(),$user,$role,$tenant,$store),$product,$variable,$variant] as $entity)$em->persist($entity);
    $em->flush();
    (new DoctrineDeliverySettingsRepository($db))->saveForOwner($email,$store->id(),new DeliverySettings(true,'Пермь, тестовый пункт 1','10:00-19:00','',true,'Пермь',35000,300000,true,''));
    $coupons=new CouponService($db);$codes=[];
    foreach(['DEMO10'=>['percent','10.00','1000.00',''],'FIX200'=>['fixed','200.00','0.00',''],'ONCE'=>['percent','10.00','0.00','1'],'ROLLBACK'=>['fixed','100.00','0.00','1']] as $code=>[$kind,$value,$minimum,$maximum]) $codes[$code]=$coupons->save($store->id(),'UTC',['code'=>$code,'kind'=>$kind,'value'=>$value,'minimum'=>$minimum,'enabled'=>'1','max_orders'=>$maximum,'ends_at'=>gmdate('Y-m-d\TH:i',time()+172800)]);
    $document=(new \App\Tenant\Application\Service\LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[['id'=>'section-promo','label'=>'Акция','rows'=>[['id'=>'row-promo','columns'=>[['id'=>'column-promo','span'=>12,'elements'=>[['id'=>'element-promo','type'=>'promotion','title'=>'Подарок начинается с букета','text'=>'Локальный пример промокода на товары.','coupon_code'=>'DEMO10','button_label'=>'Выбрать букет']]]]]]]]],[],[]);
    $theme=['sections'=>['layout:section-promo','featured'],'layout_document'=>$document,'primary_color'=>'#306b4d','button_text_color'=>'#ffffff','color_scheme'=>'light','configured'=>true];
    $db->executeStatement('UPDATE stores SET theme_settings=?::jsonb WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store->id()]);
    $result[$letter]=['store'=>$store->id(),'tenant'=>$tenant->id(),'slug'=>$slug,'email'=>$email,'actor'=>$user->id(),'product'=>$product->id(),'variable'=>$variable->id(),'variant'=>$variant->id(),'coupons'=>$codes];
}
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
