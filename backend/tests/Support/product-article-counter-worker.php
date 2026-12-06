<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev' || !str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?') || !Symfony\Component\Uid\Uuid::isValid($argv[1]??'')) throw new RuntimeException('Isolated development database and store UUID required');
$kernel=new App\Kernel('dev',false);$kernel->boot();
echo $kernel->getContainer()->get('doctrine')->getManager()->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class)->nextSku($argv[1]);
