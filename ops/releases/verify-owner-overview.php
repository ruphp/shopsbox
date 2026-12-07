<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$k=new App\Kernel('prod',false);$k->boot();$em=$k->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
 if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==51)throw new RuntimeException('Unexpected migration count');
 $repo=new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em);$flow=new App\Tenant\Application\Service\StoreLaunchFlow(new App\Tenant\Application\UseCase\ShowStoreSettingsUseCase($repo),$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class),$db);
 $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND a.store_id IS NOT NULL");
 $count=(int)$db->fetchOne('SELECT COUNT(*) FROM store_launch_state');$checked=0;
 foreach($owners as$email){
  $em->clear();$progress=$flow->progress($email);$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);$q=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner');$q->setSession($session);$r=$k->handle($q);$k->terminate($q,$r);
  if($r->getStatusCode()!==200||!str_contains($r->headers->get('Cache-Control',''),'no-store'))throw new RuntimeException('Owner page failed');
  $html=$r->getContent();if($progress->initialComplete()){if(!str_contains($html,'overview-metrics')||str_contains($html,'class="launch-guide"'))throw new RuntimeException('Operational phase mismatch');}elseif(!str_contains($html,'class="launch-guide"'))throw new RuntimeException('Setup phase mismatch');
  if(str_contains($html,'sitewidget-help-v1.js')||str_contains($html,'sitewidget.ru/widget.js'))throw new RuntimeException('Duplicate widget runtime');$checked++;
 }
 if($count!==(int)$db->fetchOne('SELECT COUNT(*) FROM store_launch_state'))throw new RuntimeException('GET wrote launch metadata');
 echo 'PASS production overview/setup phases for '.$checked." owner contexts, actual dashboard SQL, no GET writes, standard widget only\n";
}finally{$db->rollBack();}
