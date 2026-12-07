<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated workflow database required');
$k=new App\Kernel('dev',false);$k->boot();$db=$k->getContainer()->get('doctrine')->getManager()->getConnection();$store=$argv[1]??'';$product=$argv[2]??'';$mode=$argv[3]??'';
if(!in_array($mode,['zero','three','untracked'],true)||!$db->fetchOne("SELECT p.id FROM products p JOIN stores s ON s.id=p.store_id WHERE p.id=? AND p.store_id=? AND s.slug LIKE 'checkout-%'",[$product,$store]))throw new RuntimeException('Local fixture product required');
$db->executeStatement("INSERT INTO stock_items(id,store_id,product_id,variant_key,tracked) VALUES (?,?,?,'',TRUE) ON CONFLICT(store_id,product_id,variant_key) DO UPDATE SET tracked=TRUE",[Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$store,$product]);
$item=$db->fetchOne("SELECT id FROM stock_items WHERE store_id=? AND product_id=? AND variant_key=''",[$store,$product]);$db->executeStatement('DELETE FROM stock_balances WHERE store_id=? AND item_id=?',[$store,$item]);
if($mode==='untracked')$db->executeStatement('UPDATE stock_items SET tracked=FALSE WHERE id=?',[$item]);
if($mode==='three'){$warehouse=Symfony\Component\Uid\Uuid::v7()->toRfc4122();$db->insert('stock_warehouses',['id'=>$warehouse,'store_id'=>$store,'name'=>'Purchase QA '.substr($warehouse,-6)]);$db->insert('stock_balances',['store_id'=>$store,'item_id'=>$item,'warehouse_id'=>$warehouse,'on_hand'=>3,'reserved'=>0]);}
echo "PASS local stock state\n";
