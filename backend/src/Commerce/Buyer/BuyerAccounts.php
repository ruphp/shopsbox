<?php
declare(strict_types=1);
namespace App\Commerce\Buyer;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class BuyerAccounts
{
    public function __construct(private Connection $db, private MailerInterface $mailer,
        #[Autowire('%kernel.secret%')] private string $secret,
        #[Autowire('%env(NOTIFICATION_EMAIL_FROM)%')] private string $from,
        #[Autowire('%kernel.environment%')] private string $environment,
        #[Autowire('%env(AUTH_EMAIL_PROVIDER)%')] private string $emailProvider,
        #[Autowire('%env(MAILER_DSN)%')] private string $mailerDsn,
        private ?\App\Commerce\Notifications\NotificationEvents $events=null) {}

    public function store(string $slug): ?array
    {
        return $this->db->fetchAssociative("SELECT id,name,slug FROM stores WHERE slug=? AND status='active' AND publication_status='published'",[$slug]) ?: null;
    }

    public function settings(string $store): array
    {
        return $this->db->fetchAssociative('SELECT account_enabled,guest_allowed FROM buyer_settings WHERE store_id=?',[$store]) ?: ['account_enabled'=>false,'guest_allowed'=>true];
    }

    public function saveSettings(string $store,bool $account,bool $guest): void
    {
        if (!$account && !$guest) throw new \DomainException('Без кабинета покупателя нужно разрешить заказы без регистрации.');
        $this->db->executeStatement('INSERT INTO buyer_settings (store_id,account_enabled,guest_allowed) VALUES (?,?,?) ON CONFLICT(store_id) DO UPDATE SET account_enabled=EXCLUDED.account_enabled,guest_allowed=EXCLUDED.guest_allowed',[$store,$account,$guest],[\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::BOOLEAN,\Doctrine\DBAL\ParameterType::BOOLEAN]);
    }

    public function current(Request $request,string $store): ?array
    {
        if (!$this->settings($store)['account_enabled']) return null;
        $auth=$request->getSession()->get('shopsbox_buyer_'.$store);
        if (!is_array($auth) || !is_string($auth['id'] ?? null) || !Uuid::isValid($auth['id']) || (int)($auth['until'] ?? 0)<time()) return null;
        return $this->db->fetchAssociative('SELECT * FROM store_buyers WHERE store_id=? AND id=?',[$store,$auth['id']]) ?: null;
    }

    public function requestCode(Request $request,array $store,string $email): void
    {
        $email=strtolower(trim($email));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>180) throw new \DomainException('Укажите корректный email.');
        $challenge=Uuid::v7()->toRfc4122(); $code=(string)random_int(100000,999999);
        $this->db->transactional(function () use ($request,$store,$email,$challenge,$code): void {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['buyer-email:'.$store['id'].':'.$email]);
            $last=$this->db->fetchOne('SELECT created_at FROM buyer_login_codes WHERE store_id=? AND email=? ORDER BY created_at DESC LIMIT 1',[$store['id'],$email]);
            if ($last && strtotime($last.' UTC')>time()-60) throw new \DomainException('Повторный код можно запросить через минуту.');
            $bucket=hash_hmac('sha256',$store['id'].':'.($request->getClientIp() ?? '').':'.gmdate('Y-m-d-H'),$this->secret);
            $count=$this->db->fetchOne("INSERT INTO buyer_login_limits(bucket,count,expires_at) VALUES (?,1,CURRENT_TIMESTAMP+INTERVAL '2 hours') ON CONFLICT(bucket) DO UPDATE SET count=buyer_login_limits.count+1 RETURNING count",[$bucket]);
            if ((int)$count>20) throw new \DomainException('Слишком много запросов. Повторите позже.');
            $emailCount=$this->db->fetchOne("SELECT COUNT(*) FROM buyer_login_codes WHERE store_id=? AND email=? AND created_at>CURRENT_TIMESTAMP-INTERVAL '1 hour'",[$store['id'],$email]);
            if ((int)$emailCount>=5) throw new \DomainException('Слишком много запросов. Повторите позже.');
            $this->db->executeStatement('UPDATE buyer_login_codes SET consumed=TRUE WHERE store_id=? AND email=?',[$store['id'],$email]);
            $this->db->insert('buyer_login_codes',['id'=>$challenge,'store_id'=>$store['id'],'email'=>$email,'code_hash'=>$this->codeHash($challenge,$code),'expires_at'=>gmdate('Y-m-d H:i:s',time()+300)]);
        });
        if ($this->environment==='dev' && $this->emailProvider==='dev_flash') $request->getSession()->getFlashBag()->add('buyer_dev_code',$code);
        else {
            if ($this->mailerDsn==='' || str_starts_with($this->mailerDsn,'null:')) throw new \DomainException('Письма временно недоступны. Свяжитесь с магазином.');
            try { $this->mailer->send((new Email())->from($this->from)->to($email)->subject('Код входа - '.$store['name'])->text('Код входа в магазин «'.$store['name'].'»: '.$code."\nОн действует 5 минут. Никому не сообщайте код. Если вы его не запрашивали, проигнорируйте письмо.")); }
            catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) { throw new \DomainException('Не удалось отправить письмо. Повторите позже.'); }
        }
        $request->getSession()->set('shopsbox_buyer_challenge_'.$store['id'],$challenge);
    }

    public function verify(Request $request,array $store,string $code): bool
    {
        $challenge=$request->getSession()->get('shopsbox_buyer_challenge_'.$store['id']);
        if (!is_string($challenge) || !Uuid::isValid($challenge)) return false;
        $buyer=$this->db->transactional(function () use($store,$challenge,$code): ?string {
            $row=$this->db->fetchAssociative('SELECT * FROM buyer_login_codes WHERE id=? AND store_id=? FOR UPDATE',[$challenge,$store['id']]);
            if (!$row || $row['consumed'] || (int)$row['attempts']>=5 || strtotime($row['expires_at'].' UTC')<time()) return null;
            $this->db->executeStatement('UPDATE buyer_login_codes SET attempts=attempts+1 WHERE id=?',[$challenge]);
            if (!preg_match('/^[0-9]{6}$/D',$code) || !hash_equals($row['code_hash'],$this->codeHash($challenge,$code))) return null;
            $this->db->executeStatement('UPDATE buyer_login_codes SET consumed=TRUE WHERE id=?',[$challenge]);
            $id=Uuid::v7()->toRfc4122();
            $created=$this->db->executeStatement('INSERT INTO store_buyers(id,store_id,email) VALUES (?,?,?) ON CONFLICT(store_id,email) DO NOTHING',[$id,$store['id'],$row['email']]);
            if ($created) $this->events?->record($store['id'],'buyer_registered','buyer:'.$id);
            return (string)$this->db->fetchOne('SELECT id FROM store_buyers WHERE store_id=? AND email=?',[$store['id'],$row['email']]);
        });
        if ($buyer===null) return false;
        $request->getSession()->migrate(true);
        $request->getSession()->set('shopsbox_buyer_'.$store['id'],['id'=>$buyer,'until'=>time()+86400*30]);
        $request->getSession()->remove('shopsbox_buyer_challenge_'.$store['id']);
        return true;
    }

    public function saveProfile(string $store,string $buyer,string $name,string $phone,string $address): void
    {
        if (mb_strlen($name)>120 || mb_strlen($phone)>40 || mb_strlen($address)>1000) throw new \DomainException('Проверьте длину имени, телефона и адреса.');
        $this->db->update('store_buyers',['name'=>trim($name),'phone'=>trim($phone),'address'=>trim($address)],['store_id'=>$store,'id'=>$buyer]);
    }

    public function linkOrder(string $store,string $buyer,string $order): void
    {
        $this->db->executeStatement('INSERT INTO buyer_order_links(order_id,store_id,buyer_id) SELECT o.id,o.store_id,b.id FROM customer_orders o JOIN store_buyers b ON b.store_id=o.store_id AND b.email=o.customer_email WHERE o.id=? AND o.store_id=? AND b.id=? ON CONFLICT DO NOTHING',[$order,$store,$buyer]);
    }

    public function orders(string $store,string $buyer): array
    {
        return $this->db->fetchAllAssociative('SELECT o.id,o.number,o.status,o.total_minor,o.currency,o.created_at FROM customer_orders o JOIN buyer_order_links l ON l.order_id=o.id AND l.store_id=o.store_id WHERE l.store_id=? AND l.buyer_id=? ORDER BY o.created_at DESC LIMIT 100',[$store,$buyer]);
    }

    public function buyers(string $store): array
    {
        return $this->db->fetchAllAssociative('SELECT b.id,b.email,b.name,b.created_at,COUNT(l.order_id) AS orders FROM store_buyers b LEFT JOIN buyer_order_links l ON l.buyer_id=b.id AND l.store_id=b.store_id WHERE b.store_id=? GROUP BY b.id ORDER BY b.created_at DESC LIMIT 100',[$store]);
    }

    private function codeHash(string $id,string $code): string { return hash_hmac('sha256',$id.':'.$code,$this->secret); }
}
