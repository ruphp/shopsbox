<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$owners=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$db=$em->getConnection();
foreach($owners as $key=>$owner)$db->executeStatement('UPDATE users SET display_name=?,verified_phone=?,phone_verified_at=CURRENT_TIMESTAMP WHERE email=?',['Owner '.strtoupper($key).' </script><script>window.__profile_xss=1</script>','+7'.random_int(9000000000,9999999999),$owner['email']]);
$aStore=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class,$owners['a']['store']);
$aUser=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User::class,$owners['a']['actor']);
$secondSlug='support-'.bin2hex(random_bytes(6));
$second=new App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$aStore->tenant(),'Second store',$secondSlug,$secondSlug.'.example.test','draft','RUB','UTC');
$em->persist($second);$em->persist(new App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment(Symfony\Component\Uid\Uuid::v7()->toRfc4122(),$aUser,$role,$aStore->tenant(),$second));$em->flush();
$db->executeStatement("UPDATE stores SET created_at='2001-01-01 00:00:00' WHERE id=?",[$owners['a']['store']]);
$db->executeStatement("UPDATE stores SET created_at='2002-01-01 00:00:00' WHERE id=?",[$second->id()]);
$render=static function(?string $email,string $url)use($kernel,$em,$db):array{
    $em->clear();$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());if($email!==null)$session->set('shopsbox_auth_email',$email);
    $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$url);$request->setSession($session);
    $db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
    try{$response=$kernel->handle($request);$kernel->terminate($request,$response);$html=$response->getContent();$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);$node=$xp->query('//script[@data-owner-support-profile]')->item(0);return ['html'=>$html,'status'=>$response->getStatusCode(),'cache'=>$response->headers->get('Cache-Control'),'profile'=>$node?json_decode($node->textContent,true,512,JSON_THROW_ON_ERROR):null];}finally{$db->rollBack();}
};
$pages=[];
foreach($owners as $key=>$owner)$pages[$key]=$render($owner['email'],'/owner/products');
$db->executeStatement("UPDATE stores SET created_at='2000-01-01 00:00:00' WHERE id=?",[$second->id()]);
$pages['c']=$render($owners['a']['email'],'/owner/products');
$db->executeStatement('UPDATE stores SET created_at=CURRENT_TIMESTAMP WHERE id=?',[$second->id()]);
$pages['public']=$render($owners['a']['email'],'/');
$pages['guest']=$render(null,'/auth/login');
echo json_encode(['pages'=>$pages,'owners'=>$owners],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
