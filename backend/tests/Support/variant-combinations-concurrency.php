<?php
declare(strict_types=1);
if (($argv[1] ?? '') === '--child') {
    require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
    if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated development database required');
    $kernel=new App\Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();
    $input=json_decode(base64_decode($argv[2],true),true,512,JSON_THROW_ON_ERROR);
    if($input['kind']==='generate'){
        $repo=new App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductStructureRepository($em);
        try {$count=$repo->generateVariantCombinations($input['store'],$input['product'],null);echo json_encode(['created'=>$count],JSON_THROW_ON_ERROR);}
        catch(InvalidArgumentException){echo json_encode(['created'=>0,'rejected'=>true],JSON_THROW_ON_ERROR);}
    }else{
        $repo=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
        $product=$repo->persist($input['id'],$input['tenant'],$input['store'],null,'Одновременный чай','',null,App\Catalog\Domain\ProductStatus::DRAFT,'100.00',sku:$repo->nextSku($input['store']));
        echo json_encode(['slug'=>$product->slug],JSON_THROW_ON_ERROR);
    }
    exit;
}
ob_start();require __DIR__.'/variant-combinations-check.php';$result=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);$a=$result['fixture'];
$parallel=static function(array $inputs):array{
    $processes=[];
    foreach($inputs as $input){$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--child',base64_encode(json_encode($input,JSON_THROW_ON_ERROR))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$processes[]=[$process,$pipes];}
    $outputs=[];
    foreach($processes as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($err);$outputs[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);}
    return $outputs;
};
$groups=$structure->view($a['store'],$a['product'])->optionGroups;
$db->executeStatement("UPDATE stores SET plan='business',plan_expires_at=NULL WHERE id=?",[$a['store']]);$reset();
$structure->createOptionValue($a['tenant'],$a['store'],$a['product'],$groups[0]['id'],'Жёлтый');$em->flush();
$input=['kind'=>'generate','store'=>$a['store'],'product'=>$a['product']];
$outputs=$parallel([$input,$input]);$counts=array_column($outputs,'created');sort($counts);
if($counts!==[0,9])throw new RuntimeException('Concurrent generation duplicated or lost variants');
if((int)$db->fetchOne('SELECT COUNT(*) FROM product_variants WHERE product_id=?',[$a['product']])!==36)throw new RuntimeException('Unexpected final variant count');
$inputs=[];for($i=0;$i<2;$i++)$inputs[]=['kind'=>'slug','id'=>Symfony\Component\Uid\Uuid::v7()->toRfc4122(),'store'=>$a['store'],'tenant'=>$a['tenant']];
$slugs=array_column($parallel($inputs),'slug');
if(count(array_unique($slugs))!==2)throw new RuntimeException('Concurrent automatic slugs duplicated');
echo json_encode(['allPassed'=>true,'concurrentGeneration'=>$counts,'uniqueSlugs'=>count(array_unique($slugs))],JSON_THROW_ON_ERROR)."\n";
