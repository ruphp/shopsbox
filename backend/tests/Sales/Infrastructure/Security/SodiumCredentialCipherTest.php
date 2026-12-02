<?php

declare(strict_types=1);

namespace App\Tests\Sales\Infrastructure\Security;

use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Infrastructure\Security\SodiumCredentialCipher;
use PHPUnit\Framework\TestCase;

final class SodiumCredentialCipherTest extends TestCase
{
    private string $keyFile;

    protected function setUp(): void
    {
        $this->keyFile = tempnam(sys_get_temp_dir(), 'shipping-key-');
        file_put_contents($this->keyFile, base64_encode(str_repeat('k', 32)));
    }

    protected function tearDown(): void
    {
        unlink($this->keyFile);
    }

    public function testAuthenticatedEncryptionUsesFreshNonceAndContext(): void
    {
        $cipher = new SodiumCredentialCipher($this->keyFile);
        $one = $cipher->encrypt('sensitive-test-token', 'store-a:live');
        $two = $cipher->encrypt('sensitive-test-token', 'store-a:live');

        self::assertTrue($cipher->configured());
        self::assertNotSame($one, $two);
        self::assertStringNotContainsString('sensitive-test-token', $one);
        self::assertSame('sensitive-test-token', $cipher->decrypt($one, 'store-a:live'));
        $this->expectException(ShippingUnavailable::class);
        $cipher->decrypt($one, 'store-b:live');
    }

    public function testWrongEnvironmentCannotDecryptCopiedCiphertext(): void
    {
        $cipher = new SodiumCredentialCipher($this->keyFile);
        $token = $cipher->encrypt('sensitive-test-token', 'store-a:test');
        $this->expectException(ShippingUnavailable::class);
        $cipher->decrypt($token, 'store-a:live');
    }

    public function testInvalidOrMissingKeyNeverFallsBackToPlaintext(): void
    {
        file_put_contents($this->keyFile, 'not-a-key');
        $cipher = new SodiumCredentialCipher($this->keyFile);
        self::assertFalse($cipher->configured());
        self::assertFalse((new SodiumCredentialCipher(''))->configured());
        $this->expectException(ShippingUnavailable::class);
        $cipher->encrypt('sensitive-test-token', 'store-a:live');
    }

    public function testCorruptCiphertextIsRejected(): void
    {
        $cipher = new SodiumCredentialCipher($this->keyFile);
        $this->expectException(ShippingUnavailable::class);
        $cipher->decrypt('v1:broken', 'store-a:live');
    }
}
