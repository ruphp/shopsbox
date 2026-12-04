<?php
declare(strict_types=1);
namespace App\Commerce\Notifications;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
final readonly class NotificationSender
{
    public function __construct(private MailerInterface $mailer,
        #[Autowire('%env(NOTIFICATION_EMAIL_FROM)%')] private string $from,
        #[Autowire('%env(MAILER_DSN)%')] private string $dsn) {}
    public function email(string $address,string $subject,string $body): void
    {
        if ($this->dsn==='' || str_starts_with($this->dsn,'null:')) throw new \DomainException('email_unconfigured');
        try { $this->mailer->send((new Email())->from($this->from)->to($address)->subject($subject)->text($body)); }
        catch (\Throwable) { throw new \DomainException('delivery_unknown'); }
    }
    public function send(string $channel,string $target,string $text): string
    {
        if ($channel!=='email') return 'channel_unavailable';
        try { $this->email($target,'Уведомление магазина - ShopsBox',$text); return 'sent'; }
        catch (\DomainException $e) { return $e->getMessage(); }
    }
}
