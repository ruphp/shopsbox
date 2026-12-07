<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $owner=$db->fetchAssociative("SELECT u.email,s.id,s.publication_status FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND u.verified_phone IS NOT NULL AND u.phone_verified_at IS NOT NULL ORDER BY (s.publication_status='pending_review') DESC,u.created_at LIMIT 1");
    if(!$owner)throw new RuntimeException('Read-only owner context unavailable');
    $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);
    $get=static function()use($kernel,$em,$session):Symfony\Component\HttpFoundation\Response{
        $em->clear();$request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner/store/publication');$request->setSession($session);
        $response=$kernel->handle($request);$kernel->terminate($request,$response);if($response->getStatusCode()!==200)throw new RuntimeException('Publication page unavailable');return $response;
    };
    $first=$get();if(str_contains($first->getContent(),'data-publication-support-activation='))throw new RuntimeException('Existing application triggers a retroactive question');
    if(!str_contains($first->getContent(),'sitewidget-embed.js?v=20261207-publication-question'))throw new RuntimeException('Updated integration asset missing');
    $nonce=str_repeat('a',32);$session->set('shopsbox_publication_support_activation',['store'=>$owner['id'],'id'=>$nonce]);
    $next=$get();$expected=$owner['publication_status']==='pending_review';
    if(str_contains($next->getContent(),'data-publication-support-activation="'.$nonce.'"')!==$expected)throw new RuntimeException('Incorrect successful request activation');
    if(str_contains($get()->getContent(),'data-publication-support-activation='))throw new RuntimeException('Activation repeated on reload');
    $session->set('shopsbox_publication_support_activation',['store'=>'different-store','id'=>$nonce]);
    if(str_contains($get()->getContent(),'data-publication-support-activation='))throw new RuntimeException('Activation crossed stores');
    echo "PASS read-only live support hook, no retroactive send, one-time marker, store match, reload protection; no JS execution/messages/database writes\n";
}finally{$db->rollBack();}
