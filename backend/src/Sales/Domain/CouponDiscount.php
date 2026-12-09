<?php
declare(strict_types=1);
namespace App\Sales\Domain;
final readonly class CouponDiscount
{
    public function __construct(public string $id,public string $code,public string $revision,public string $kind,public int $value,public int $amountMinor,public int $subtotalMinor,public string $currency,public int $minimumMinor,public ?string $startsAt,public ?string $endsAt,public ?int $maxOrders) {
        if($amountMinor<1 || $amountMinor>$subtotalMinor) throw new \InvalidArgumentException('Invalid discount amount.');
    }
    public function snapshot(): array { return ['version'=>1,'couponId'=>$this->id,'code'=>$this->code,'revision'=>$this->revision,'kind'=>$this->kind,'value'=>$this->value,'amountMinor'=>$this->amountMinor,'subtotalMinor'=>$this->subtotalMinor,'currency'=>$this->currency,'minimumMinor'=>$this->minimumMinor,'startsAt'=>$this->startsAt,'endsAt'=>$this->endsAt,'maxOrders'=>$this->maxOrders]; }
}
