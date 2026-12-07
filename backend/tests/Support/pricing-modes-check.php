<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$a=$fixture['a'];$db=$em->getConnection();$checks=0;
$ok=static function(bool $pass,string $label)use(&$checks):void{if(!$pass)throw new RuntimeException($label);$checks++;};
$repo=$em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class);
$structure=new App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductStructureRepository($em);
$inventory=new App\Commerce\Inventory\InventoryService($db);
$sales=new App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineSalesRepository($em,new App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository($db),inventory:$inventory);
$change=static function(string $mode,string $price)use($repo,$a):void{$repo->update($a['store'],$a['product'],null,'Fish','test-product',null,$price,pricingMode:App\Catalog\Domain\ProductPricingMode::from($mode));};
$get=static function()use($em,$a):App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant{$em->clear();return $em->find(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant::class,$a['variant']);};
$ok($get()->price()==='1200.00','initial final price');
$change('shared','100.00');$ok($get()->price()==='1200.00','switch to shared retains explicit override');
$v=$get();$structure->updateVariant($a['store'],$a['product'],$v->id(),$v->name(),$v->sku(),null,true,[],useCommonPrice:true);
$ok($get()->ownPrice()===null && $get()->price()==='100.00','inherit explicit shared price');
$change('shared','110.00');$ok($get()->price()==='110.00','common price updates inherited variant');
$v=$get();$structure->updateVariant($a['store'],$a['product'],$v->id(),$v->name(),$v->sku(),null,true,[],price:'0.00');
$change('shared','200.00');$ok($get()->price()==='0.00' && $get()->ownPrice()==='0.00','zero override is not inheritance');
$v=$get();$structure->updateVariant($a['store'],$a['product'],$v->id(),$v->name(),$v->sku(),null,true,[],useCommonPrice:true);
$change('individual','200.00');$ok($get()->ownPrice()==='200.00','individual transition materializes common price');
$change('shared','300.00');$ok($get()->price()==='200.00','materialized override stays independent');
try{$change('simple','20.00');throw new RuntimeException('Variants silently collapsed to base product');}catch(InvalidArgumentException){$ok(true,'simple mode denied with variant rows');}
$ok($get()->product()->pricingMode()===App\Catalog\Domain\ProductPricingMode::SHARED,'failed transition leaves persisted mode intact');
$cart=$sales->buildCart($a['slug'],[new App\Sales\Application\Dto\CartLineInput($a['product'],$a['variant'],2)]);$ok($cart->totalMinor===40000,'cart uses effective variant price');
$ok($sales->buildCart($a['slug'],[new App\Sales\Application\Dto\CartLineInput($a['product'],null,1)])->items===[],'base purchase denied for variants');
$db->executeStatement('UPDATE product_variants SET active=FALSE WHERE product_id=?',[$a['product']]);$em->clear();
$ok($repo->countPublishedByStore($a['store'])===0,'launch counts only available variant products');
$ok($sales->buildCart($a['slug'],[new App\Sales\Application\Dto\CartLineInput($a['product'],null,1)])->items===[],'all inactive does not create base SKU');
$ok($sales->buildCart($a['slug'],[new App\Sales\Application\Dto\CartLineInput($a['product'],$a['variant'],1)])->items===[],'inactive variant denied');
$ok($inventory->catalogue($a['store'])===[],'no invented parent stock item');
try{$inventory->tracking($a['store'],$a['product'],'',true);throw new RuntimeException('Parent stock tracking accepted');}catch(DomainException){$ok(true,'parent stock creation denied');}
$ok($repo->update($fixture['b']['store'],$a['product'],null,'Foreign','foreign',null,'1.00',pricingMode:App\Catalog\Domain\ProductPricingMode::SIMPLE)===null,'foreign product mode denied');
echo json_encode(['checks'=>$checks,'allPassed'=>true],JSON_THROW_ON_ERROR)."\n";
