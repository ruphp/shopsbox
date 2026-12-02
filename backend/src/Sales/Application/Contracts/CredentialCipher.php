<?php

declare(strict_types=1);

namespace App\Sales\Application\Contracts;

use SensitiveParameter;

interface CredentialCipher
{
    public function configured(): bool;

    public function encrypt(#[SensitiveParameter] string $plaintext, string $context): string;

    public function decrypt(string $ciphertext, string $context): string;
}
