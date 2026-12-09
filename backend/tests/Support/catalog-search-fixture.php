<?php
declare(strict_types=1);
use App\Kernel;
use App\Catalog\Domain\{ProductStatus,ProductPricingMode};
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\{Product,ProductVariant,Category};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant,Store,User,Role,UserRoleAssignment};
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev')throw new RuntimeException('Dedicated local catalog QA required');
$kernel=new Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$id=static fn():string=>Uuid::v7()->toRfc4122();$tag=bin2hex(random_bytes(4));$result=[];
$role=$em->getRepository(Role::class)->findOneBy(['code'=>'store_owner','scope'=>'store']);if(!$role){$role=new Role($id(),'store_owner','Владелец','store',[]);$em->persist($role);$em->flush();}
foreach(['a','b'] as $letter){
    $slug='catalog-'.$tag.'-'.$letter;$email=$slug.'@example.test';$tenant=new Tenant($id(),'Catalog QA','active',$email);$store=new Store($id(),$tenant,'Цветочная мастерская',$slug,$slug.'.shopsbox.local','active','RUB','Asia/Yekaterinburg');$store->approvePublication(null);$user=new User($id(),$tenant,$email,'QA owner','active',false);$user->setPasswordHash(password_hash('Workflow-local-2026!',PASSWORD_BCRYPT,['cost'=>4]));$category=new Category($id(),$tenant,$store,'Букеты','bouquets');$other=new Category($id(),$tenant,$store,'Подарки','gifts');
    foreach([$tenant,$store,$user,new UserRoleAssignment($id(),$user,$role,$tenant,$store),$category,$other] as $entity)$em->persist($entity);$em->flush();$products=[];
    $create=function(string $key,string $name,string $price,string $sku,?Category $cat=null,ProductPricingMode $mode=ProductPricingMode::SIMPLE,bool $published=true)use($id,$tenant,$store,$em,&$products):Product{$p=new Product($id(),$tenant,$store,$cat,$name,$key,'Локальный пример каталога',ProductStatus::ACTIVE,$price,$mode);$p->changeSku($sku);if($published)$p->approvePublication(null);$em->persist($p);$products[$key]=$p->id();return $p;};
    $create('roses','Букет Розы','1000.00','ROSE-S',$category);$create('lilies','Букет Лилии','1800.00','LILY-S',$category);$create('percent','100% подарок','50.00','PERCENT_100',$other);$create('percent-decoy','Другое предложение','60.00','PERCENTX100',$other);
    $variable=$create('variable','Букет с вариантами','0.00','BOUQUET-V',$category,ProductPricingMode::INDIVIDUAL);$cheap=new ProductVariant($id(),$tenant,$store,$variable,'Маленький','VAR-CHEAP','500.00',true);$premium=new ProductVariant($id(),$tenant,$store,$variable,'Большой','VAR-PREMIUM','2500.00',true);$hidden=new ProductVariant($id(),$tenant,$store,$variable,'Скрытый','SECRET-VARIANT','1.00',false);
    $shared=$create('shared','Букет с общей ценой','1500.00','SHARED',$category,ProductPricingMode::SHARED);$inherited=new ProductVariant($id(),$tenant,$store,$shared,'Обычный','SHARED-BASE','0.00',true);$inherited->useCommonPrice();$override=new ProductVariant($id(),$tenant,$store,$shared,'Особый','SHARED-OWN','200.00',true);
    foreach([$cheap,$premium,$hidden,$inherited,$override] as $entity)$em->persist($entity);
    $create('empty-variants','Букет без активных вариантов','0.00','EMPTY-V',$category,ProductPricingMode::INDIVIDUAL);$create('secret','Секретный неопубликованный','999.00','SECRET-PUBLIC',$category,published:false);
    if($letter==='b')$create('foreign','Товар другого магазина','75.00','FOREIGN-ONLY',$other);
    for($n=1;$n<=18;$n++)$create('collection-'.$n,'Коллекция '.str_pad((string)$n,2,'0',STR_PAD_LEFT),(100+$n).'.00','COL-'.$n,$category);
    $sample=new Product($id(),$tenant,$store,$category,'Черновой учебный пример','starter-sample','Private sample',ProductStatus::DRAFT,'123.00');$em->persist($sample);$em->flush();
    $warehouse=$id();$db->insert('stock_warehouses',['id'=>$warehouse,'store_id'=>$store->id(),'name'=>'QA warehouse']);
    foreach([[$variable->id(),$cheap->id(),0],[$variable->id(),$premium->id(),5]] as [$product,$variant,$quantity]){$item=$id();$db->insert('stock_items',['id'=>$item,'store_id'=>$store->id(),'product_id'=>$product,'variant_key'=>$variant,'tracked'=>true],['tracked'=>\Doctrine\DBAL\ParameterType::BOOLEAN]);$db->insert('stock_balances',['store_id'=>$store->id(),'item_id'=>$item,'warehouse_id'=>$warehouse,'on_hand'=>$quantity,'reserved'=>0]);}
    $theme=['sections'=>['featured'],'starter_product_ids'=>[$sample->id()],'configured'=>true,'primary_color'=>'#306b4d','button_text_color'=>'#ffffff','commerce_templates'=>['catalog'=>['search_enabled'=>true,'filters_enabled'=>true,'sort_enabled'=>true,'per_page'=>12]]];$db->executeStatement('UPDATE stores SET theme_settings=?::jsonb WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store->id()]);
    $result[$letter]=['store'=>$store->id(),'slug'=>$slug,'email'=>$email,'products'=>$products,'cheap'=>$cheap->id(),'premium'=>$premium->id(),'inherited'=>$inherited->id(),'override'=>$override->id()];
}
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
