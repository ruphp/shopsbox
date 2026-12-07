<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$receipt=$argv[1]??'';if(!preg_match('~^/var/www/shopsbox/backend/var/private/owner-overview-[a-f0-9]{12}/launch-backfill\.json$~',$receipt)||file_exists($receipt)||file_exists($receipt.'.pending'))throw new RuntimeException('Fresh private receipt path required');
$k=new App\Kernel('prod',false);$k->boot();$em=$k->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$flow=new App\Tenant\Application\Service\StoreLaunchFlow(new App\Tenant\Application\UseCase\ShowStoreSettingsUseCase(new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em)),$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class),$db);
$hash=static fn(string$table)=>$db->fetchOne("SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY t.id),'')) FROM ".$table.' t');
$db->beginTransaction();
try{
 $db->executeStatement("SET LOCAL lock_timeout='5s'");$db->executeStatement('LOCK TABLE stores,products IN SHARE MODE');
 $before=['stores'=>$hash('stores'),'products'=>$hash('products')];$old=$db->fetchFirstColumn('SELECT store_id FROM store_launch_state ORDER BY store_id');
 $emails=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND a.store_id IS NOT NULL");
 foreach($emails as$email){$em->clear();$flow->recordCompleted($email);}
 $after=['stores'=>$hash('stores'),'products'=>$hash('products')];if($before!==$after)throw new RuntimeException('Business data changed during metadata backfill');
 $rows=$db->fetchAllAssociative('SELECT store_id,completed_at,overview_claimed_at FROM store_launch_state ORDER BY store_id');$inserted=array_values(array_filter($rows,static fn(array$row)=>!in_array($row['store_id'],$old,true)));
 $record=['created_at'=>gmdate('c'),'inserted_only'=>$inserted,'business_hashes'=>$after,'existing_count'=>count($old),'final_count'=>count($rows)];
 if(file_put_contents($receipt.'.pending',json_encode($record,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n")===false)throw new RuntimeException('Cannot write receipt');chmod($receipt.'.pending',0600);
 $db->commit();if(!rename($receipt.'.pending',$receipt))throw new RuntimeException('Committed metadata receipt needs inspection');
 echo 'PASS launch metadata backfill: '.count($inserted)." inserted, stores/products unchanged, receipt persisted\n";
}catch(Throwable$e){if($db->isTransactionActive())$db->rollBack();throw$e;}
