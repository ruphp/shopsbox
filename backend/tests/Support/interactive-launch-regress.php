<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated workflow database required');
$k=new App\Kernel('dev',false);$k->boot();$db=$k->getContainer()->get('doctrine')->getManager()->getConnection();$store=$argv[1]??'';
if(!$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'checkout-%'",[$store]))throw new RuntimeException('Local fixture store required');
$db->executeStatement("UPDATE products SET status='archived' WHERE store_id=?",[$store]);echo "PASS local archived products fixture\n";
