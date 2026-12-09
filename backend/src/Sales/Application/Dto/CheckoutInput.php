<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

final readonly class CheckoutInput
{
    /** @param list<CartLineInput> $lines */
    public function __construct(
        public string $storeSlug,
        public array $lines,
        public string $customerName,
        public string $customerEmail,
        public string $customerPhone,
        public ?string $comment,
        public string $checkoutKey = '',
        public string $cartSignature = '',
        public string $deliveryMethod = 'quote',
        public string $deliveryAddress = '',
        public string $shippingOfferId = '',
        public string $shippingSessionHash = '',
        public string $couponCode = '',
    ) {
    }

    public function fingerprint(): string
    {
        $values = [
            $this->customerName, $this->customerEmail, $this->customerPhone,
            $this->comment, $this->cartSignature, $this->deliveryMethod, $this->deliveryAddress,
        ];
        if ($this->deliveryMethod === 'apiship') {
            $values[] = $this->shippingOfferId;
        }
        if($this->couponCode!=='') $values[]=$this->couponCode;

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
