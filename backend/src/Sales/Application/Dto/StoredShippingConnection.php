<?php

declare(strict_types=1);

namespace App\Sales\Application\Dto;

use App\Sales\Domain\ShippingMode;

final readonly class StoredShippingConnection
{
    public function __construct(
        public ShippingMode $mode,
        public string $revision,
        private string $encryptedToken,
        public array $providers,
        public string $status,
        public ?string $checkedAt,
        public ?string $errorCode,
    ) {
    }

    public function encryptedToken(): string
    {
        return $this->encryptedToken;
    }

    public function view(): array
    {
        return [
            'mode' => $this->mode->value, 'revision' => $this->revision,
            'providers' => $this->providers, 'status' => $this->status,
            'checkedAt' => $this->checkedAt, 'errorCode' => $this->errorCode,
        ];
    }
}
