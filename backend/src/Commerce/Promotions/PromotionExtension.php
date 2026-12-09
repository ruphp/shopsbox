<?php
declare(strict_types=1);
namespace App\Commerce\Promotions;
use App\Storefront\Application\Dto\StorefrontStoreView;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
final class PromotionExtension extends AbstractExtension
{
    public function __construct(private readonly CouponService $coupons,private readonly RequestStack $requests) {}
    public function getFunctions(): array {return [new TwigFunction('store_promotion',$this->context(...))];}
    public function context(StorefrontStoreView $store,array $element): array
    {
        $this->requests->getCurrentRequest()?->attributes->set('store_dynamic_pricing',true);
        return ['offer'=>$this->coupons->offer($store->id,$element['coupon_code'] ?? ''),'serverNow'=>time()];
    }
}
