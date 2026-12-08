<?php
declare(strict_types=1);
require __DIR__.'/verify-storefront-tools.php';
$file=dirname($argv[1]).'/browser.json';$fixture=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$fixture['starterPages']=[];
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try{
    foreach($owners as$owner){
        $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner');
        $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$owner['email']);$request->setSession($session);
        $response=$kernel->handle($request);$kernel->terminate($request,$response);$html=$response->getContent();
        if($response->getStatusCode()!==200)throw new RuntimeException('Owner dashboard failed');
        if(str_contains($html,'id="launch-details"')){
            $positions=array_map(static fn($id)=>strpos($html,'id="launch-'.$id.'"'),['details','appearance','products','publication']);
            $sorted=$positions;sort($sorted);if($positions!==$sorted||in_array(false,$positions,true)||!str_contains($html,'Подготовьте товары'))throw new RuntimeException('Launch order/copy mismatch');
        }
        $fixture['starterPages'][]=['url'=>$request->getUri(),'html'=>$html];
    }
    if(json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR)!==json_decode($db->fetchOne(file_get_contents($argv[2])),true,512,JSON_THROW_ON_ERROR))throw new RuntimeException('Runtime publish changed existing business rows');
}finally{$db->rollBack();}
file_put_contents($file,json_encode($fixture,JSON_THROW_ON_ERROR));chmod($file,0600);
echo "PASS actual owner launch order/copy; no automatic seeding of existing stores; no business writes\n";
