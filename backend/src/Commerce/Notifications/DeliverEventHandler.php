<?php
declare(strict_types=1);
namespace App\Commerce\Notifications;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
#[AsMessageHandler]
final readonly class DeliverEventHandler
{
    public function __construct(private Connection $db,private NotificationRecipients $recipients,private NotificationSender $sender) {}
    public function __invoke(DeliverEvent $message): void
    {
        $event=$this->db->fetchAssociative('SELECT e.*,s.name,s.plan,s.plan_expires_at,o.number,o.total_minor,o.currency FROM notification_events e JOIN stores s ON s.id=e.store_id LEFT JOIN customer_orders o ON o.id=e.order_id AND o.store_id=e.store_id WHERE e.id=?',[$message->id]);
        if (!$event) return;
        $plan=$event['plan']; if ($event['plan_expires_at'] && strtotime($event['plan_expires_at'].' UTC')<=time()) $plan='free';
        $text=mb_substr($event['name'],0,160)."\n".(NotificationEvents::LABELS[$event['kind']] ?? 'Событие магазина');
        if ($event['number']) $text.="\nЗаказ ".$event['number']."\n".number_format((int)$event['total_minor']/100,2,',',' ').' '.$event['currency'];
        if ($event['kind']==='order_status') {
            $status=\App\Sales\Domain\OrderStatus::tryFrom(substr($event['event_key'],strrpos($event['event_key'],':')+1));
            if ($status!==null) $text.="\nСтатус: ".$status->label();
        }
        $text.="\nhttps://shopsbox.ru/owner/".match($event['kind']){'buyer_registered'=>'buyers','test'=>'notifications',default=>'orders'};
        $retry=false;
        foreach (array_slice($this->recipients->list($event['store_id']),0,NotificationRecipients::limit($plan)) as $recipient) {
            $disabled=$recipient['disabled_events'];
            if ($event['kind']!=='test' && in_array($event['kind'],$disabled,true)) continue;
            foreach (['email'=>'email'] as $channel=>$column) {
                if (!$recipient[$column]) continue;
                $this->db->executeStatement('INSERT INTO notification_deliveries(event_id,recipient_id,channel) VALUES (?,?,?) ON CONFLICT DO NOTHING',[$message->id,$recipient['id'],$channel]);
                $claimed=$this->db->executeStatement("UPDATE notification_deliveries SET state='sending',updated_at=CURRENT_TIMESTAMP WHERE event_id=? AND recipient_id=? AND channel=? AND state='pending'",[$message->id,$recipient['id'],$channel]);
                if (!$claimed) continue;
                $result=$this->sender->send($channel,$recipient[$column],$text);
                $state=match($result){'sent'=>'sent','rate_limited'=>'pending','delivery_unknown'=>'unknown',default=>'failed'};
                $this->db->executeStatement('UPDATE notification_deliveries SET state=?,error_code=?,updated_at=CURRENT_TIMESTAMP WHERE event_id=? AND recipient_id=? AND channel=?',[$state,$result==='sent' ? null : $result,$message->id,$recipient['id'],$channel]);
                if ($state==='pending') $retry=true;
            }
        }
        if ($retry) throw new \RuntimeException('Notification provider rate limit; retry queued.');
    }
}
