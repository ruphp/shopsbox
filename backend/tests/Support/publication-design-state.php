<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated local workflow database required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getManager()->getConnection();
$store=$argv[1]??'';$status=$argv[2]??'';
if(!in_array($status,['draft','pending_review','published','rejected','blocked'],true)||!$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'checkout-%'",[$store]))throw new RuntimeException('Local fixture store/status required');
$db->executeStatement('UPDATE stores SET publication_status=?,publication_owner_name=?,publication_email=?,publication_phone=?,public_subdomain=slug,publication_review_reason=? WHERE id=?',[$status,'Тестовый владелец','owner@example.test','+70000000000',in_array($status,['rejected','blocked'],true)?'Нет опубликованных товаров':null,$store]);
echo "PASS isolated local display state\n";
