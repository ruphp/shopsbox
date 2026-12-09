<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1'||($_SERVER['APP_ENV']??'')!=='dev')throw new RuntimeException('Dedicated local QA only');
$store=$argv[1]??'';$mode=$argv[2]??'';if(!Uuid::isValid($store)||!in_array($mode,['free','start','business','expired'],true))throw new RuntimeException('Invalid fixture plan');
$kernel=new Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
if(!$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'kit-flowers-%'",[$store]))throw new RuntimeException('Flowers QA store required');
$db->executeStatement('UPDATE stores SET plan=?,plan_expires_at=? WHERE id=?',[$mode==='expired'?'start':$mode,$mode==='expired'?'2000-01-01 00:00:00':null,$store]);echo "PASS isolated fixture plan set\n";
