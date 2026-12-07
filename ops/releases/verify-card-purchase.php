<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
 $store=$db->fetchAssociative("SELECT s.id,s.slug FROM stores s WHERE s.status='active' AND s.publication_status='published' AND EXISTS(SELECT 1 FROM products p WHERE p.store_id=s.id AND p.status='active' AND p.publication_status='published') ORDER BY s.created_at LIMIT 1");
 if(!$store)throw new RuntimeException('Published read-only catalog context unavailable');
 $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/s/'.$store['slug'].'/products');$request->headers->set('X-ShopsBox-Catalog','1');$request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
 $response=$kernel->handle($request);$kernel->terminate($request,$response);if($response->getStatusCode()!==200)throw new RuntimeException('Catalog fragment failed');
 $data=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);if(!str_contains($data['html'],'data-catalog-component'))throw new RuntimeException('Catalog fragment mismatch');
 $settings=(new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize([]);if($settings['catalog']['image_fit']!=='cover'||$settings['catalog']['image_ratio']!=='square'||$settings['catalog']['purchase_controls']!=='compact')throw new RuntimeException('Defaults mismatch');
 foreach(['compact','separate','button','none']as$mode)if((new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize(['catalog'=>['purchase_controls'=>$mode]])['catalog']['purchase_controls']!==$mode)throw new RuntimeException('Choice missing');
 echo "PASS production catalog JSON/cart route context and configurable purchase/photo defaults; read-only, no cart/order/message writes\n";
}finally{$db->rollBack();}
