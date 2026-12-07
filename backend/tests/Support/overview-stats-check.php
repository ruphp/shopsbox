<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);$db=$em->getConnection();$db->beginTransaction();
try{
 foreach([['a','new',10000,'RUB'],['a','cancelled',30000,'RUB'],['a','processing',20000,'RUB'],['a','new',1000,'USD'],['b','new',999999,'RUB']]as[$owner,$status,$total,$currency]){
  $id=Symfony\Component\Uid\Uuid::v7()->toRfc4122();$db->insert('customer_orders',['id'=>$id,'tenant_id'=>$fixture[$owner]['tenant'],'store_id'=>$fixture[$owner]['store'],'number'=>'OV-'.substr(str_replace('-','',$id),-16),'status'=>$status,'customer_name'=>'Local buyer','customer_email'=>'buyer@example.test','customer_phone'=>'+70000000000','total_minor'=>$total,'currency'=>$currency,'created_at'=>gmdate('Y-m-d H:i:s')]);
 }
 $settings=(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em))->findSettingsByOwnerEmail($fixture['a']['email']);$snapshot=(new App\Commerce\Dashboard\StoreDashboard($db))->snapshot($settings,7);
 if($snapshot['orders']['period_count']!==4||$snapshot['orders']['period_total_minor']!==30000||$snapshot['orders']['new_count']!==2||$snapshot['orders']['active_count']!==1||count($snapshot['recentOrders'])!==4||$snapshot['products']['published']!==1)throw new RuntimeException('PostgreSQL overview isolation/aggregate mismatch');
 echo "PASS PostgreSQL overview real schema: store/tenant scope, period, cancelled exclusion, currency, statuses and products\n";
}finally{$db->rollBack();}
