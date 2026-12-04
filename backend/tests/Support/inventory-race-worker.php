<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
(new \Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if (($_SERVER['APP_ENV'] ?? '')!=='dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) throw new RuntimeException('Isolated QA database required.');
$p=json_decode(base64_decode($argv[1],true),true,flags:JSON_THROW_ON_ERROR);
$kernel=new \App\Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$repo=new \App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineSalesRepository($em,new \App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository($db),null,new \App\Commerce\Inventory\InventoryService($db));
$lines=[new \App\Sales\Application\Dto\CartLineInput($p['product'],$p['variant'],3)];$cart=$repo->buildCart($p['slug'],$lines);
try {$order=$repo->create(\Symfony\Component\Uid\Uuid::v7()->toRfc4122(),'RACE-'.bin2hex(random_bytes(8)),new \App\Sales\Application\Dto\CheckoutInput($p['slug'],$lines,'QA buyer','race@example.test','+79990000000',null,bin2hex(random_bytes(32)),$cart->signature(),'pickup'),$cart);echo json_encode(['status'=>'created','id'=>$order->id]);}
catch(\App\Sales\Application\Exception\InvalidCheckout){echo json_encode(['status'=>'insufficient']);}
