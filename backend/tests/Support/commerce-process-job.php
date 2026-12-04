<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
(new \Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if (($_SERVER['APP_ENV'] ?? '')!=='dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) throw new RuntimeException('Isolated QA database required.');
$kernel=new \App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$bus=new class implements \Symfony\Component\Messenger\MessageBusInterface {public function dispatch(object $message,array $stamps=[]):\Symfony\Component\Messenger\Envelope{return new \Symfony\Component\Messenger\Envelope($message,$stamps);}};
$jobs=new \App\Commerce\Exchange\CommerceJobs($db,$bus);
$handler=new \App\Commerce\Exchange\RunJobHandler($db,new \App\Commerce\Exchange\ImportParser(),new \App\Commerce\Inventory\InventoryService($db),$jobs,$bus,'test');
$handler(new \App\Commerce\Exchange\RunJob((string)($argv[1] ?? '')));echo "processed\n";
