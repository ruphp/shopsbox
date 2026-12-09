<?php
declare(strict_types=1);
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant,Store};
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || !str_contains($_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: '','/shopsbox_promotion_migration_qa?'))throw new RuntimeException('Dedicated migration-check database required');
$kernel=new Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
if(($argv[1] ?? '')==='before') {
    $id=static fn():string=>Uuid::v7()->toRfc4122();$tag=bin2hex(random_bytes(5));$tenant=new Tenant($id(),'Migration QA','active','migration-'.$tag.'@example.test');$store=new Store($id(),$tenant,'Legacy QA','migration-'.$tag,'migration-'.$tag.'.shopsbox.local','active','RUB','UTC');$em->persist($tenant);$em->persist($store);$em->flush();
    $db->insert('customer_orders',['id'=>$id(),'tenant_id'=>$tenant->id(),'store_id'=>$store->id(),'number'=>'LEGACY-'.$tag,'status'=>'new','customer_name'=>'Migration QA','customer_email'=>'qa@example.test','customer_phone'=>'+79990000000','comment'=>null,'total_minor'=>12345,'currency'=>'RUB','created_at'=>gmdate('Y-m-d H:i:s')]);
    echo "PASS legacy row inserted before coupon schema\n";
} else {
    $rows=$db->fetchAllAssociative("SELECT total_minor,discount_minor,discount_snapshot FROM customer_orders WHERE number LIKE 'LEGACY-%'");
    if(!$rows)throw new RuntimeException('Legacy migration row missing');
    foreach($rows as $row)if((int)$row['total_minor']!==12345 || (int)$row['discount_minor']!==0 || $row['discount_snapshot']!==null)throw new RuntimeException('Legacy order changed');
    echo "PASS legacy order totals preserved, zero discount and null snapshot\n";
}
