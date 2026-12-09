<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Promotions\CouponService;
use App\Sales\Application\Dto\{CartView,CartItemView,CheckoutInput};
use App\Storefront\Application\Dto\StorefrontStoreView;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
final class CouponCartTest extends TestCase
{
    public function testDeliveryProgressUsesOriginalSubtotalAndRequiresOptInAndItems(): void
    {
        $store=new StorefrontStoreView('a','tenant-a','Store','a','a.test',['storefront_tools'=>['delivery_progress'=>true]]);
        $settings=new \App\Sales\Domain\DeliverySettings(courierEnabled:true,courierZone:'Пермь',courierPriceMinor:35000,freeFromMinor:30000);
        $items=$this->cart('a')->items;
        $discount=new \App\Sales\Domain\CouponDiscount('id','SALE','rev','fixed',2000,2000,10000,'RUB',0,null,null,null);
        $plain=new CartView($store,$items,10000,'RUB',$settings);
        $priced=new CartView($store,$items,10000,'RUB',$settings,$discount,'SALE');
        self::assertSame($plain->deliveryProgress(),$priced->deliveryProgress());
        self::assertSame(20000,$priced->deliveryProgress()['remainingMinor']);
        self::assertNull((new CartView($store,[],0,'RUB',$settings))->deliveryProgress());
        self::assertNull((new CartView($this->cart('a')->store,$items,10000,'RUB',$settings))->deliveryProgress());
    }
    private function cart(string $store): CartView { return new CartView(new StorefrontStoreView($store,'tenant-'.$store,'Store',$store,$store.'.test'),[new CartItemView('p:base','p',null,'Product','product',null,null,10000,1,10000)],10000,'RUB'); }
    public function testStoreScopeDiscountsAndBaseSignaturesAreIndependent(): void
    {
        $db=DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]);$db->executeStatement('CREATE TABLE store_coupons(id TEXT,store_id TEXT,code TEXT,kind TEXT,value INT,minimum_minor INT,enabled INT,starts_at TEXT,ends_at TEXT,max_orders INT,used_count INT,revision TEXT)');
        foreach(['a'=>1000,'b'=>2000] as $store=>$value)$db->insert('store_coupons',['id'=>'coupon-'.$store,'store_id'=>$store,'code'=>'SALE','kind'=>'percent','value'=>$value,'minimum_minor'=>0,'enabled'=>1,'used_count'=>0,'revision'=>'rev']);
        $service=new CouponService($db);$a=$this->cart('a');$discounted=$service->apply($a,'sale');
        self::assertSame(9000,$discounted->payableItemsMinor());self::assertSame(10000,$discounted->totalMinor);
        self::assertSame($a->baseSignature(),$discounted->baseSignature());self::assertNotSame($a->signature(),$discounted->signature());
        self::assertSame(8000,$service->apply($this->cart('b'),'SALE')->payableItemsMinor());
        self::assertNotNull($service->apply($this->cart('c'),'SALE')->couponError);
        $db->executeStatement('UPDATE store_coupons SET used_count=1,max_orders=1 WHERE store_id=?',['a']);
        self::assertNotNull($service->apply($a,'SALE')->couponError);self::assertSame($a->baseSignature(),$discounted->baseSignature());
    }
    public function testLegacyUnpricedCouponFingerprintAndCartSignatureStayCompatible(): void
    {
        $cart=$this->cart('a');$expected=hash('sha256',json_encode(['a','RUB',[['p',null,1,10000]],$cart->deliverySettings->toArray()],JSON_THROW_ON_ERROR));
        self::assertSame($expected,$cart->signature());
        $input=new CheckoutInput('a',[],'Name','a@example.test','+79990000000',null,'key','signature','pickup','');
        self::assertSame(hash('sha256',json_encode(['Name','a@example.test','+79990000000',null,'signature','pickup',''],JSON_THROW_ON_ERROR)),$input->fingerprint());
    }
}
