<?php

declare(strict_types=1);

namespace App\Tenant\Application\Dto;

final readonly class RegisterOwnerInput
{
    public function __construct(
        public string $ownerName,
        public string $email,
        public string $phone,
        public string $storeName,
        public string $storeSlug,
        public string $timezone = 'Asia/Yekaterinburg',
        public string $password = '',
        public string $passwordConfirmation = '',
        public ?string $publicDescription = null,
        public string $contactCity = '',
        public string $contactAddress = '',
        public string $sellerLegalName = '',
        public string $sellerInn = '',
        public string $deliveryText = '',
        public string $paymentText = '',
        public bool $accountOnly = false,
    ) {
    }
}
