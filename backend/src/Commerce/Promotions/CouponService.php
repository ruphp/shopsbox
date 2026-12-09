<?php
declare(strict_types=1);
namespace App\Commerce\Promotions;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Exception\InvalidCheckout;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class CouponService
{
    public function __construct(private Connection $db) {}
    public function apply(CartView $cart,string $code): CartView
    {
        try {
            $code=CouponRule::code($code);
            $rule=$this->db->fetchAssociative('SELECT * FROM store_coupons WHERE store_id=? AND code=?',[$cart->store->id,$code]);
            if(!$rule) throw new \DomainException('Промокод не найден.');
            $discount=CouponRule::discount($rule,$cart->totalMinor,$cart->currency);
            return new CartView($cart->store,$cart->items,$cart->totalMinor,$cart->currency,$cart->deliverySettings,$discount,$code);
        } catch(\DomainException $error) { return new CartView($cart->store,$cart->items,$cart->totalMinor,$cart->currency,$cart->deliverySettings,null,$code,$error->getMessage()); }
    }
    public function claim(CartView $cart): void
    {
        if($cart->discount===null) return;
        if(!$this->db->isTransactionActive()) throw new \LogicException('Coupon claims require the order transaction.');
        $rule=$this->db->fetchAssociative('SELECT * FROM store_coupons WHERE id=? AND store_id=? FOR UPDATE',[$cart->discount->id,$cart->store->id]);
        try {
            if(!$rule) throw new \DomainException('Промокод недоступен.');
            $current=CouponRule::discount($rule,$cart->totalMinor,$cart->currency);
            if($current->snapshot()!==$cart->discount->snapshot()) throw new \DomainException('Условия промокода изменились. Обновите корзину.');
        } catch(\DomainException $error) { throw new InvalidCheckout('coupon',$error->getMessage()); }
        $this->db->executeStatement('UPDATE store_coupons SET used_count=used_count+1 WHERE id=?',[$cart->discount->id]);
    }
    public function record(CartView $cart,string $order): void
    {
        if($cart->discount!==null && !$this->db->isTransactionActive()) throw new \LogicException('Coupon history requires the order transaction.');
        if($cart->discount!==null) $this->db->insert('coupon_redemptions',['order_id'=>$order,'coupon_id'=>$cart->discount->id,'store_id'=>$cart->store->id,'discount_minor'=>$cart->discount->amountMinor]);
    }
    public function save(string $store,string $timezone,array $input,?string $id=null): string
    {
        $rule=CouponRule::input($input,$timezone);
        return $this->db->transactional(function()use($store,$rule,$input,$id):string{
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['coupons:'.$store]);
            if($id!==null) {
                if(!Uuid::isValid($id)) throw new \DomainException('Промокод не найден.');
                $current=$this->db->fetchAssociative('SELECT * FROM store_coupons WHERE id=? AND store_id=? FOR UPDATE',[$id,$store]);
                if(!$current) throw new \DomainException('Промокод не найден.');
                if(!is_string($input['revision'] ?? null) || !hash_equals($current['revision'],$input['revision'])) throw new \DomainException('Промокод изменён в другой вкладке. Обновите страницу.');
                if($rule['code']!==$current['code']) throw new \DomainException('Код существующего промокода менять нельзя.');
                if($rule['max_orders']!==null && $rule['max_orders']<(int)$current['used_count']) throw new \DomainException('Лимит не может быть меньше уже созданных заказов.');
            } elseif($this->db->fetchOne('SELECT id FROM store_coupons WHERE store_id=? AND code=?',[$store,$rule['code']])) throw new \DomainException('Такой промокод уже существует в магазине.');
            $rule['revision']=Uuid::v7()->toRfc4122();$rule['enabled']=$rule['enabled']?'true':'false';
            if($id===null) { $id=Uuid::v7()->toRfc4122();$this->db->insert('store_coupons',array_merge($rule,['id'=>$id,'store_id'=>$store])); }
            else { $rule['updated_at']=gmdate('Y-m-d H:i:s');$this->db->update('store_coupons',$rule,['id'=>$id,'store_id'=>$store]); }
            return $id;
        });
    }
    public function page(string $store,int $page): array
    {
        $count=(int)$this->db->fetchOne('SELECT COUNT(*) FROM store_coupons WHERE store_id=?',[$store]);
        $page=max(1,min(max(1,(int)ceil($count/20)),$page));
        return ['items'=>$this->db->fetchAllAssociative('SELECT * FROM store_coupons WHERE store_id=? ORDER BY created_at DESC,id DESC LIMIT 20 OFFSET '.(($page-1)*20),[$store]),'page'=>$page,'pages'=>max(1,(int)ceil($count/20)),'count'=>$count];
    }
    public function offer(string $store,string $code): ?array
    {
        try { $code=CouponRule::code($code); } catch(\DomainException) { return null; }
        $rule=$this->db->fetchAssociative('SELECT c.*,s.timezone,s.default_currency FROM store_coupons c JOIN stores s ON s.id=c.store_id WHERE c.store_id=? AND c.code=?',[$store,$code]);
        if(!$rule) return null;
        try { CouponRule::available($rule,$rule['default_currency']);$active=true; } catch(\DomainException) { $active=false; }
        return ['code'=>$rule['code'],'kind'=>$rule['kind'],'value'=>(int)$rule['value'],'minimumMinor'=>(int)$rule['minimum_minor'],'endsAt'=>$rule['ends_at']===null?null:(new \DateTimeImmutable($rule['ends_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'timezone'=>$rule['timezone'],'active'=>$active];
    }
}
