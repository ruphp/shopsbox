<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated development database required');
$id=$argv[1]??'';$status=$argv[2]??'';if(!Symfony\Component\Uid\Uuid::isValid($id)||!in_array($status,['draft','pending_review','published','blocked'],true))throw new RuntimeException('Known local status required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();$db->executeStatement('UPDATE stores SET publication_status=? WHERE id=?',[$status,$id]);
