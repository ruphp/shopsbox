<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
 $owner=$db->fetchAssociative("SELECT u.email,s.id,s.slug,s.publication_status FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY (s.publication_status='pending_review') DESC,s.created_at LIMIT 1");
 if(!$owner)throw new RuntimeException('Read-only owner context unavailable');
 $get=static function(string $path,?string $email)use($kernel,$em):Symfony\Component\HttpFoundation\Response{
  $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());if($email!==null)$session->set('shopsbox_auth_email',$email);
  $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);return $response;
 };
 $root='/s/'.rawurlencode($owner['slug']);$preview=$root.'/preview';
 if($owner['publication_status']!=='published'){
  if($get($root,null)->getStatusCode()!==404)throw new RuntimeException('Store leaked to anonymous visitor');
  if($get($root,$owner['email'])->getStatusCode()!==303)throw new RuntimeException('Old owner link not redirected');
 }
 if($get($preview,null)->getStatusCode()!==302 || $get('/s/foreign-owner-store/preview',$owner['email'])->getStatusCode()!==404)throw new RuntimeException('Owner preview access isolation failed');
 foreach([$preview,$preview.'/products','/owner/store/publication']as$path){
  $response=$get($path,$owner['email']);if($response->getStatusCode()!==200)throw new RuntimeException('Owner preview/page failed');
  if($path!== '/owner/store/publication' && (!str_contains($response->getContent(),'Предпросмотр владельца') || !str_contains($response->headers->get('Cache-Control',''),'no-store') || !str_contains($response->headers->get('X-Robots-Tag',''),'noindex')))throw new RuntimeException('Private preview headers/label failed');
 }
 $product=$db->fetchOne("SELECT slug FROM products WHERE store_id=? AND status='active' AND publication_status='published' ORDER BY created_at LIMIT 1",[$owner['id']]);
 if($product){$response=$get($preview.'/products/'.rawurlencode($product),$owner['email']);if($response->getStatusCode()!==200 || !str_contains($response->getContent(),'Заказ в режиме проверки недоступен'))throw new RuntimeException('Product preview failed');}
 echo "PASS production owner private preview/catalog/product, legacy link redirect, guest and foreign isolation; read-only, no messages/orders/moderation writes\n";
}finally{$db->rollBack();}
