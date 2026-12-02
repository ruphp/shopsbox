<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Security;

use App\Sales\Application\Contracts\CredentialCipher;
use App\Sales\Application\Exception\ShippingUnavailable;
use SensitiveParameter;

final readonly class SodiumCredentialCipher implements CredentialCipher
{
    public function __construct(private string $keyFile)
    {
    }

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    public function encrypt(#[SensitiveParameter] string $plaintext, string $context): string
    {
        $key = $this->key() ?? throw new ShippingUnavailable('key_missing', 'Защищенное хранилище подключений не настроено. Обратитесь в поддержку ShopsBox.');
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $context, $nonce, $key);
        sodium_memzero($key);

        return 'v1:' . base64_encode($nonce . $encrypted);
    }

    public function decrypt(string $ciphertext, string $context): string
    {
        $key = $this->key() ?? throw new ShippingUnavailable('key_missing', 'Защищенное хранилище подключений не настроено. Обратитесь в поддержку ShopsBox.');
        $data = str_starts_with($ciphertext, 'v1:') ? base64_decode(substr($ciphertext, 3), true) : false;
        if ($data === false || strlen($data) < SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            throw new ShippingUnavailable('credential_corrupt', 'Подключение не удалось прочитать. Укажите токен повторно.');
        }
        $nonce = substr($data, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($data, strlen($nonce)), $context, $nonce, $key);
        sodium_memzero($key);
        if ($plaintext === false) {
            throw new ShippingUnavailable('credential_corrupt', 'Подключение не удалось прочитать. Укажите токен повторно.');
        }

        return $plaintext;
    }

    private function key(): ?string
    {
        if (!extension_loaded('sodium') || $this->keyFile === '' || !is_file($this->keyFile) || !is_readable($this->keyFile) || filesize($this->keyFile) > 256) {
            return null;
        }
        $encoded = file_get_contents($this->keyFile);
        $key = is_string($encoded) ? base64_decode(trim($encoded), true) : false;

        return is_string($key) && strlen($key) === 32 ? $key : null;
    }
}
