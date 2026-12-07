<?php
declare(strict_types=1);
ob_start();require __DIR__.'/variant-gallery-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$a=$fixture['a'];$db=$em->getConnection();$checks=0;
$ok=static function(bool $pass,string $label)use(&$checks):void{if(!$pass)throw new RuntimeException($label);$checks++;};
$repo=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
$repo->update($a['store'],$a['product'],null,'Batch','test-product',null,'100.00',pricingMode:App\Catalog\Domain\ProductPricingMode::SHARED);
$rows=$structure->view($a['store'],$a['product'])->variants;$input=[];
foreach($rows as $row)$input[$row['id']]=['name'=>$row['name'],'sku'=>$row['sku'],'priceAdjustment'=>null,'active'=>true,'optionValueIds'=>$row['optionValueIds'],'gallerySettings'=>$row['gallerySettings'],'price'=>'0.00','useCommonPrice'=>false];
$ids=array_keys($input);$input[$ids[0]]['name']='Saved together';$input[$ids[1]]['useCommonPrice']=true;$input[$ids[1]]['price']=null;
$structure->updateVariants($a['store'],$a['product'],$input);
$ok($db->fetchOne('SELECT price FROM product_variants WHERE id=?',[$ids[0]])==='0.00','zero own price');
$ok($db->fetchOne('SELECT price FROM product_variants WHERE id=?',[$ids[1]])===null,'common inheritance');
$snapshot=static fn()=>[$db->fetchAllAssociative('SELECT * FROM product_variants WHERE product_id=? ORDER BY id',[$a['product']]),$db->fetchAllAssociative('SELECT l.* FROM product_variant_option_values l JOIN product_variants v ON v.id=l.variant_id WHERE v.product_id=? ORDER BY l.id',[$a['product']])];
$before=$snapshot();$bad=$input;$bad[$ids[0]]['name']='Must roll back';$bad[$ids[1]]['sku']=$bad[$ids[0]]['sku'];
try{$structure->updateVariants($a['store'],$a['product'],$bad);throw new RuntimeException('Duplicate SKU accepted');}catch(App\Catalog\Application\Exception\InvalidProductInput $e){$ok($e->field===$ids[1],'bad row identified');}
$ok($snapshot()===$before,'all rows and links rolled back after later failure');
$bad=$input;$bad[$ids[1]]['optionValueIds']=[];
try{$structure->updateVariants($a['store'],$a['product'],$bad);throw new RuntimeException('Missing property accepted');}catch(App\Catalog\Application\Exception\InvalidProductInput){$ok(true,'property validation reused');}
$ok($snapshot()===$before,'property error rolls back all');
$bad=$input;$bad[$fixture['b']['variant']]=array_pop($bad);
try{$structure->updateVariants($a['store'],$a['product'],$bad);throw new RuntimeException('Foreign row accepted');}catch(App\Catalog\Application\Exception\InvalidProductInput){$ok(true,'foreign variant denied');}
$ok($snapshot()===$before,'foreign row has no partial writes');
$large=[];for($i=0;$i<21;$i++)$large[Symfony\Component\Uid\Uuid::v7()->toRfc4122()]=$input[$ids[0]];
foreach([[],$large] as $batch){try{$structure->updateVariants($a['store'],$a['product'],$batch);throw new RuntimeException('Invalid batch size accepted');}catch(InvalidArgumentException){$ok(true,'bounded batch');}}
$ok($snapshot()===$before,'invalid sizes preserve data');
echo json_encode(['checks'=>$checks,'allPassed'=>true],JSON_THROW_ON_ERROR)."\n";
