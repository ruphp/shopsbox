<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || !str_contains($_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: '','/shopsbox_promotion_migration_qa?'))throw new RuntimeException('Dedicated migration-check database required');
$kernel=new Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
if(($argv[1] ?? '')==='before'){
    if($db->fetchOne("SELECT 1 FROM information_schema.columns WHERE table_name='store_inquiries' AND column_name='answers_snapshot'"))throw new RuntimeException('Pre-quiz schema required');
    $store=$db->fetchOne("SELECT id FROM stores WHERE slug LIKE 'migration-%' LIMIT 1");if(!$store)throw new RuntimeException('Legacy migration fixture missing');
    $db->insert('store_inquiries',['id'=>Uuid::v7()->toRfc4122(),'store_id'=>$store,'receipt'=>bin2hex(random_bytes(16)),'actor_hash'=>str_repeat('a',64),'payload_hash'=>str_repeat('b',64),'form_ref'=>'legacy:quiz-migration','kind'=>'inquiry','title'=>'Legacy inquiry','customer_name'=>'QA','contact'=>'qa@example.test','message'=>'Keep legacy message','preferred_time'=>'','source_path'=>'/','consent_snapshot'=>'{"version":1,"documents":[]}']);
    echo "PASS legacy inquiry inserted before quiz schema\n";
}else{
    $rows=$db->fetchAllAssociative("SELECT message,answers_snapshot FROM store_inquiries WHERE form_ref='legacy:quiz-migration'");if(!$rows)throw new RuntimeException('Legacy inquiry missing');
    foreach($rows as $row)if($row['message']!=='Keep legacy message' || $row['answers_snapshot']!==null)throw new RuntimeException('Legacy inquiry changed');
    echo "PASS legacy inquiries retain message and null quiz answers\n";
}
