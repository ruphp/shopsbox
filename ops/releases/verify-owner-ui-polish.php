<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');$k=new App\Kernel('prod',false);$k->boot();$em=$k->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
 if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==51)throw new RuntimeException('Unexpected migration count');
 $owners=$db->fetchAllAssociative("SELECT DISTINCT u.email,s.status,s.publication_status FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store'");
 $checked=0;
 foreach($owners as$owner){foreach(['/owner','/owner/inventory','/owner/store/appearance?published=1']as$url){$em->clear();$s=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$s->set('shopsbox_auth_email',$owner['email']);$q=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$url);$q->setSession($s);$r=$k->handle($q);$k->terminate($q,$r);if($r->getStatusCode()!==200)throw new RuntimeException('Owner UI response failed');$html=$r->getContent();$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
  if($url==='/owner'&&str_contains($html,'overview-metrics')){if($xp->query('//section[@data-help="overview.work"]')->length!==1||$xp->query('//*[@data-help="overview.work"]/ancestor::*[@data-help="overview.catalog"]')->length!==0||!str_contains($html,'Быстрые действия'))throw new RuntimeException('Quick actions still attached to catalog');}
  if($url==='/owner/inventory'&&!str_contains($html,'commerce.css?v=20261207-controls'))throw new RuntimeException('Old commerce field styles');
  if(str_contains($url,'appearance')){$public=$owner['publication_status']==='published'&&$owner['status']==='active';$nodes=$xp->query('//*[@data-editor-notice="published"]');if($nodes->length!==1)throw new RuntimeException('Appearance notice missing');$text=$nodes->item(0)->textContent;if($public?!str_contains($text,'Изменения уже видны покупателям'):!str_contains($text,'предпросмотре'))throw new RuntimeException('Appearance notice confuses storefront availability');if(!$public&&$owner['publication_status']==='pending_review'&&!str_contains($text,'ещё на проверке'))throw new RuntimeException('Pending moderation not explained');}
  $checked++;
 }}
 echo 'PASS '.$checked." production owner UI pages, separate quick actions, shared field stylesheet and status-aware appearance messages; read-only\n";
} finally {$db->rollBack();}
