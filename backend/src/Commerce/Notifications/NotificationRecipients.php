<?php
declare(strict_types=1);
namespace App\Commerce\Notifications;
use Doctrine\DBAL\Connection;
use App\Commerce\OwnerContext;
use App\Tenant\Application\Dto\StoreSettingsView;
use Symfony\Component\Uid\Uuid;
final readonly class NotificationRecipients
{
    public function __construct(private Connection $db,#[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.secret%')] private string $secret) {}
    public static function limit(string $plan): int { return $plan==='business' ? 2 : 1; }
    public function list(string $store): array
    {
        $rows=$this->db->fetchAllAssociative('SELECT * FROM notification_recipients WHERE store_id=? ORDER BY created_at,id',[$store]);
        foreach ($rows as &$row) $row['disabled_events']=json_decode($row['disabled_events'],true,16,JSON_THROW_ON_ERROR);
        return $rows;
    }
    public function add(StoreSettingsView $settings,string $name,?string $ownerEmail=null): void
    {
        if (trim($name)==='' || mb_strlen($name)>120) throw new \DomainException('Укажите имя получателя до 120 символов.');
        $this->db->transactional(function () use($settings,$name,$ownerEmail): void {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['notification-recipients:'.$settings->storeId]);
            $existing=$this->list($settings->storeId);
            if (count($existing)>=self::limit(OwnerContext::plan($settings))) throw new \DomainException('Достигнут лимит получателей вашего тарифа.');
            $this->db->insert('notification_recipients',['id'=>Uuid::v7()->toRfc4122(),'store_id'=>$settings->storeId,'name'=>trim($name),'email'=>count($existing)===0 ? $ownerEmail : null]);
        });
    }
    public function save(string $store,string $id,array $disabled): void
    {
        $this->require($store,$id);
        foreach ($disabled as $kind) if (!is_string($kind) || !isset(NotificationEvents::LABELS[$kind]) || $kind==='test') throw new \DomainException('Неизвестный тип события.');
        $this->db->update('notification_recipients',['disabled_events'=>json_encode(array_values(array_unique($disabled)),JSON_THROW_ON_ERROR)],['store_id'=>$store,'id'=>$id]);
    }
    public function remove(string $store,string $id): void { $this->require($store,$id); $this->db->delete('notification_recipients',['store_id'=>$store,'id'=>$id]); }
    public function disconnect(string $store,string $id,string $channel): void
    {
        $this->require($store,$id); $column=match($channel){'email'=>'email',default=>throw new \DomainException('Этот канал пока недоступен.')};
        $this->db->update('notification_recipients',[$column=>null],['store_id'=>$store,'id'=>$id]);
        $this->db->executeStatement('UPDATE notification_connections SET consumed=TRUE WHERE store_id=? AND recipient_id=? AND channel=?',[$store,$id,$channel]);
    }
    public function begin(StoreSettingsView $settings,string $id,string $channel,?string $email=null): array
    {
        $this->require($settings->storeId,$id);
        if ($channel!=='email') throw new \DomainException('Этот канал пока недоступен.');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>180) throw new \DomainException('Укажите корректный email.');
        $token=(string)random_int(100000,999999);
        $nonce=Uuid::v7()->toRfc4122();
        $this->db->transactional(function () use($settings,$id,$channel,$email,$token,$nonce): void {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['notification-connect:'.$id]);
            $last=$this->db->fetchOne('SELECT expires_at FROM notification_connections WHERE store_id=? AND recipient_id=? ORDER BY expires_at DESC LIMIT 1',[$settings->storeId,$id]);
            if ($last && strtotime($last.' UTC')>time()+540) throw new \DomainException('Повторите подключение через минуту.');
            $this->db->executeStatement('UPDATE notification_connections SET consumed=TRUE WHERE store_id=? AND recipient_id=? AND channel=?',[$settings->storeId,$id,$channel]);
            $this->db->insert('notification_connections',['id'=>$nonce,'store_id'=>$settings->storeId,'recipient_id'=>$id,'channel'=>$channel,'token_hash'=>$this->tokenHash($nonce,$token),'candidate_id'=>$email,'expires_at'=>gmdate('Y-m-d H:i:s',time()+600)]);
        });
        return ['id'=>$nonce,'token'=>$token];
    }
    public function pending(string $store): array { return $this->db->fetchAllAssociative("SELECT id,recipient_id,channel,expires_at FROM notification_connections WHERE store_id=? AND channel='email' AND consumed=FALSE AND expires_at>CURRENT_TIMESTAMP ORDER BY expires_at DESC",[$store]); }
    public function confirm(StoreSettingsView $settings,string $connection,string $code=''): void
    {
        if (!Uuid::isValid($connection)) throw new \DomainException('Подключение не найдено.');
        $valid=$this->db->transactional(function () use($settings,$connection,$code):bool {
            $r=$this->db->fetchAssociative('SELECT * FROM notification_connections WHERE id=? AND store_id=? AND consumed=FALSE AND expires_at>CURRENT_TIMESTAMP FOR UPDATE',[$connection,$settings->storeId]);
            if (!$r || !$r['candidate_id'] || $r['channel']!=='email') throw new \DomainException('Подтверждение email не найдено или устарело.');
            if ($r['channel']==='email' && !hash_equals($r['token_hash'],$this->tokenHash($connection,$code))) { $this->db->executeStatement('UPDATE notification_connections SET consumed=TRUE WHERE id=?',[$connection]); return false; }
            $column='email';
            $this->db->update('notification_recipients',[$column=>$r['candidate_id']],['id'=>$r['recipient_id'],'store_id'=>$settings->storeId]);
            $this->db->executeStatement('UPDATE notification_connections SET consumed=TRUE WHERE id=?',[$connection]);
            return true;
        });
        if (!$valid) throw new \DomainException('Код неверен. Запросите новое подтверждение email.');
    }
    private function tokenHash(string $id,string $token): string { return hash_hmac('sha256',$id.':'.$token,$this->secret); }
    private function require(string $store,string $id): array
    {
        if (!Uuid::isValid($id)) throw new \DomainException('Получатель не найден.');
        return $this->db->fetchAssociative('SELECT * FROM notification_recipients WHERE store_id=? AND id=?',[$store,$id]) ?: throw new \DomainException('Получатель не найден.');
    }
}
