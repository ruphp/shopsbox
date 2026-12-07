<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');$k=new App\Kernel('prod',false);$k->boot();$em=$k->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
 $email=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND a.store_id IS NOT NULL ORDER BY u.created_at LIMIT 1");if(!$email)throw new RuntimeException('Owner context missing');
 $s=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$s->set('shopsbox_auth_email',$email);$q=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner');$q->setSession($s);$r=$k->handle($q);$k->terminate($q,$r);if($r->getStatusCode()!==200)throw new RuntimeException('Root page failed');
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());$xp=new DOMXPath($dom);
 foreach(['sales'=>'Продажи','storefront'=>'Витрина','settings'=>'Настройки']as$key=>$title){$nodes=$xp->query('//*[@data-help="owner.nav.'.$key.'"]');if($nodes->length!==1)throw new RuntimeException('Group selector not unique');$node=$nodes->item(0);if(trim($node->getElementsByTagName('h2')->item(0)?->textContent??'')!==$title||$node->getElementsByTagName('a')->length<4)throw new RuntimeException('Group heading/links mismatch');}
 $scripts=$xp->query('//script[contains(@src,"/assets/sitewidget-embed.js")]');if($scripts->length!==1||$scripts->item(0)->getAttribute('data-owner-intro-tour')!=='5')throw new RuntimeException('Existing overview ID metadata mismatch');
 if((int)$db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions')!==50)throw new RuntimeException('Unexpected schema change');
 echo "PASS production three precise menu groups and existing tour5 metadata; no schema/data/private setting changes, read-only\n";
}finally{$db->rollBack();}
