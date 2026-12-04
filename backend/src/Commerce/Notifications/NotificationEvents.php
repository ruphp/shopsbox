<?php
declare(strict_types=1);
namespace App\Commerce\Notifications;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
final readonly class NotificationEvents
{
    public const LABELS=['order_created'=>'Новый заказ','order_status'=>'Изменение статуса заказа','buyer_registered'=>'Регистрация покупателя','test'=>'Проверка уведомлений'];
    public function __construct(private Connection $db,private MessageBusInterface $bus) {}
    public function record(string $store,string $kind,string $key,?string $order=null): void
    {
        if (!isset(self::LABELS[$kind])) throw new \InvalidArgumentException('Unsupported notification event.');
        $this->db->transactional(function () use($store,$kind,$key,$order):void {
            $id=Uuid::v7()->toRfc4122();
            $inserted=$this->db->executeStatement('INSERT INTO notification_events(id,store_id,event_key,kind,order_id) VALUES (?,?,?,?,?) ON CONFLICT(store_id,event_key) DO NOTHING',[$id,$store,$key,$kind,$order]);
            if ($inserted) $this->bus->dispatch(new DeliverEvent($id));
        });
    }
}
