<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Infrastructure\Adapters;

use App\Tenant\Infrastructure\Adapters\EmailAuthCodeDelivery;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class EmailAuthCodeDeliveryTest extends TestCase
{
    public function testNullTransportDoesNotClaimDelivery(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $delivery = new EmailAuthCodeDelivery($mailer, 'shopsbox@example.test', 'null://null');

        $this->expectException(RuntimeException::class);
        $delivery->deliver('request-id', 'email', 'owner@example.test', '123456', new DateTimeImmutable());
    }

    public function testConfiguredTransportReceivesRecoveryEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(
            static fn (Email $message): bool => $message->getTo()[0]->getAddress() === 'owner@example.test'
                && str_contains($message->getTextBody(), '123456')
                && str_contains($message->getTextBody(), '5 минут с момента запроса'),
        ));
        $delivery = new EmailAuthCodeDelivery($mailer, 'shopsbox@example.test', 'smtp://example.test');

        $delivery->deliver('request-id', 'email', 'owner@example.test', '123456', new DateTimeImmutable());
    }
}
