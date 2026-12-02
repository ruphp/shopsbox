<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\AuthCodeDelivery;
use App\Tenant\Application\Contracts\AuthCodeRepository;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\UuidGenerator;
use App\Tenant\Application\Dto\RequestAuthCodeInput;
use App\Tenant\Application\Exception\InvalidAuthCodeInput;
use App\Tenant\Application\UseCase\RequestAuthCodeUseCase;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\AuthCode;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RequestAuthCodeUseCaseTest extends TestCase
{
    public function testItReturnsTheOriginalExpiryWithoutSendingAnotherCode(): void
    {
        $phone = '+79990000000';
        $expiresAt = new DateTimeImmutable('+2 minutes');
        $openCode = new AuthCode('code-id', '', 'hash', $expiresAt, 5, $phone, 'phone');
        $repository = $this->createMock(AuthCodeRepository::class);
        $repository->expects(self::once())->method('findLatestOpenByRecipient')
            ->with('phone', $phone)->willReturn($openCode);
        $repository->expects(self::never())->method('persist');
        $delivery = $this->createMock(AuthCodeDelivery::class);
        $delivery->expects(self::never())->method('deliver');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');

        $useCase = new RequestAuthCodeUseCase(
            $repository,
            $delivery,
            $flusher,
            $this->createStub(UuidGenerator::class),
            'test-secret',
            'dev_flash',
            'dev_flash',
        );

        try {
            $useCase->execute(new RequestAuthCodeInput('', '+7 (999) 000-00-00', 'phone', true));
            self::fail('An active code must prevent a repeat send.');
        } catch (InvalidAuthCodeInput $exception) {
            self::assertSame('phone', $exception->field);
            self::assertSame($expiresAt, $exception->activeCodeExpiresAt);
        }
    }
}
