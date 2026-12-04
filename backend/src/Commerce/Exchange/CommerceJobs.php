<?php
declare(strict_types=1);
namespace App\Commerce\Exchange;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
final readonly class CommerceJobs
{
    public function __construct(private Connection $db,private MessageBusInterface $bus) {}
    public static function rowLimit(string $plan): int { return match($plan){'business'=>10000,'start'=>3000,default=>500}; }
    public function plan(string $store): string
    {
        $s=$this->db->fetchAssociative('SELECT plan,plan_expires_at FROM stores WHERE id=?',[$store]);
        if (!$s || ($s['plan_expires_at'] && strtotime($s['plan_expires_at'].' UTC')<=time())) return 'free';
        return in_array($s['plan'],['start','business'],true) ? $s['plan'] : 'free';
    }
    public function create(string $store,string $actor,string $kind,string $format,string $text,string $source='file',?string $warehouse=null): string
    {
        if (!in_array($kind,['import','export'],true) || !in_array($format,['csv','xml'],true) || !in_array($source,['file','one_c_full','one_c_delta'],true) || strlen($text)>5242880) throw new \DomainException('Недопустимое задание или файл больше 5 МБ.');
        if ($warehouse!==null && (!Uuid::isValid($warehouse) || !$this->db->fetchOne('SELECT id FROM stock_warehouses WHERE store_id=? AND id=? AND active=TRUE',[$store,$warehouse]))) throw new \DomainException('Склад не найден.');
        return $this->db->transactional(function () use($store,$actor,$kind,$format,$text,$source,$warehouse): string {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['commerce-jobs:'.$store]);
            if ($this->db->fetchOne("SELECT id FROM commerce_jobs WHERE store_id=? AND status IN ('pending','running','waiting')",[$store])) throw new \DomainException('Дождитесь завершения текущего задания магазина.');
            $plan=$this->plan($store);
            if ($source!=='file' && $plan==='free') throw new \DomainException('Обмен 1С доступен на платном тарифе.');
            $seconds=$source==='one_c_full' ? ($plan==='business' ? 3600 : 86400) : ($source==='one_c_delta' ? ($plan==='business' ? 300 : 900) : ($plan==='business' ? 120 : ($plan==='start' ? 600 : 1800)));
            $last=$this->db->fetchOne('SELECT created_at FROM commerce_jobs WHERE store_id=? AND source=? AND kind=? ORDER BY created_at DESC LIMIT 1',[$store,$source,$kind]);
            if ($last && strtotime($last.' UTC')>time()-$seconds) throw new \DomainException('Интервал между заданиями ещё не прошёл. Повторите позже или повторите ошибки предыдущего задания.');
            $id=Uuid::v7()->toRfc4122();
            $this->db->insert('commerce_jobs',['id'=>$id,'store_id'=>$store,'kind'=>$kind,'source'=>$source,'input_format'=>$format,'input_text'=>json_encode(['body'=>base64_encode($text),'warehouse'=>$warehouse],JSON_THROW_ON_ERROR),'actor'=>$actor]);
            $this->bus->dispatch(new RunJob($id)); return $id;
        });
    }
    public function get(string $store,string $id): ?array
    {
        if (!Uuid::isValid($id)) return null;
        return $this->db->fetchAssociative('SELECT * FROM commerce_jobs WHERE store_id=? AND id=?',[$store,$id]) ?: null;
    }
    public function list(string $store): array { return $this->db->fetchAllAssociative('SELECT id,kind,source,status,total,processed,errors,created_at,error_message FROM commerce_jobs WHERE store_id=? ORDER BY created_at DESC LIMIT 20',[$store]); }
    public function errors(string $store,string $job): array { return $this->db->fetchAllAssociative("SELECT r.position,r.error_message FROM commerce_job_rows r JOIN commerce_jobs j ON j.id=r.job_id WHERE j.store_id=? AND j.id=? AND r.status='failed' ORDER BY r.position LIMIT 100",[$store,$job]); }
    public function action(string $store,string $id,string $action): void
    {
        if (!$this->get($store,$id)) throw new \DomainException('Задание не найдено.');
        $this->db->transactional(function () use($store,$id,$action):void {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['commerce-jobs:'.$store]);
            $job=$this->db->fetchAssociative('SELECT * FROM commerce_jobs WHERE id=? AND store_id=? FOR UPDATE',[$id,$store]);
            if ($action==='cancel' && in_array($job['status'],['pending','running','waiting'],true)) $this->db->update('commerce_jobs',['status'=>'cancelled'],['id'=>$id]);
            elseif ($action==='retry' && in_array($job['status'],['failed','completed_errors','cancelled'],true)) {
                if ($this->db->fetchOne("SELECT 1 FROM commerce_jobs WHERE store_id=? AND status IN ('pending','running','waiting')",[$store])) throw new \DomainException('Другое задание магазина ещё выполняется.');
                $this->db->executeStatement("UPDATE commerce_job_rows SET status='pending',error_message=NULL WHERE job_id=? AND status='failed'",[$id]);
                $this->db->update('commerce_jobs',['status'=>'pending','errors'=>0,'error_message'=>null],['id'=>$id]); $this->bus->dispatch(new RunJob($id));
            } else throw new \DomainException('Это действие недоступно для текущего состояния задания.');
        });
    }
}
