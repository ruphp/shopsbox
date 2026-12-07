<?php
declare(strict_types=1);
namespace App\Commerce\Exchange;
use App\Commerce\Inventory\InventoryService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Uid\Uuid;
#[AsMessageHandler]
final readonly class RunJobHandler
{
    public function __construct(private Connection $db,private ImportParser $parser,private InventoryService $inventory,private CommerceJobs $jobs,private MessageBusInterface $bus,#[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.environment%')] private string $environment='prod') {}
    public function __invoke(RunJob $message): void
    {
        $locked=$this->db->fetchOne('SELECT pg_try_advisory_lock(741159830)');
        if (!$locked) { $this->later($message,15000); return; }
        try {
            $job=$this->db->fetchAssociative('SELECT * FROM commerce_jobs WHERE id=?',[$message->id]);
            if (!$job || !in_array($job['status'],['pending','running','waiting'],true)) return;
            if ($this->busy()) { $this->db->update('commerce_jobs',['status'=>'waiting'],['id'=>$message->id]);$this->later($message,30000);return; }
            if ($job['source']!=='file' && $this->jobs->plan($job['store_id'])==='free') { $this->fail($message->id,'Платный тариф закончился. Возобновите его и повторите задание.');return; }
            $config=$this->db->fetchAssociative('SELECT * FROM one_c_connections WHERE store_id=?',[$job['store_id']]);
            if ($job['source']!=='file' && (!$config || !$config['enabled'] || $config['stock_source']!=='one_c')) { $this->fail($message->id,'Обмен выключен или источником остатков выбран ручной учёт.');return; }
            $this->db->update('commerce_jobs',['status'=>'running'],['id'=>$message->id]);
            if ($job['kind']==='export') { $this->export($job); return; }
            if ((int)$job['total']===0) {
                try {
                    $input=str_starts_with($job['input_text'],'{') ? json_decode($job['input_text'],true,16,JSON_THROW_ON_ERROR) : ['body'=>$job['input_text'],'warehouse'=>null];
                    $text=base64_decode($input['body'],true);
                    if ($text===false) throw new \DomainException('Повреждённое задание импорта.');
                    $rows=$job['input_format']==='csv' ? $this->parser->csv($text,CommerceJobs::rowLimit($this->jobs->plan($job['store_id']))) : $this->parser->commerceMl($text,CommerceJobs::rowLimit($this->jobs->plan($job['store_id'])),$config['price_type_id'] ?? '');
                    if ($input['warehouse']!==null) foreach ($rows as &$row) if (($row['warehouse_id'] ?? '')==='') $row['warehouse_id']=$input['warehouse'];
                    unset($row);
                    $this->db->transactional(function () use($rows,$job):void {
                        foreach ($rows as $i=>$row) $this->db->insert('commerce_job_rows',['job_id'=>$job['id'],'position'=>$i+1,'payload'=>json_encode($row,JSON_THROW_ON_ERROR)]);
                        $this->db->update('commerce_jobs',['total'=>count($rows),'input_text'=>''],['id'=>$job['id']]);
                    });
                } catch (\DomainException $e) { $this->fail($job['id'],$e->getMessage());return; }
            }
            $rows=$this->db->fetchAllAssociative("SELECT position,payload FROM commerce_job_rows WHERE job_id=? AND status='pending' ORDER BY position LIMIT 50",[$job['id']]);
            foreach ($rows as $row) {
                if ($this->db->fetchOne('SELECT status FROM commerce_jobs WHERE id=?',[$job['id']])==='cancelled') return;
                try {
                    $this->db->transactional(function () use($job,$row):void {
                        $this->apply($job,(int)$row['position'],json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR));
                        $this->db->executeStatement("UPDATE commerce_job_rows SET status='done' WHERE job_id=? AND position=?",[$job['id'],$row['position']]);
                        $this->db->executeStatement('UPDATE commerce_jobs SET processed=processed+1,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$job['id']]);
                    });
                } catch (\DomainException $e) { $this->db->executeStatement("UPDATE commerce_job_rows SET status='failed',error_message=? WHERE job_id=? AND position=?",[mb_substr($e->getMessage(),0,500),$job['id'],$row['position']]); }
            }
            $counts=$this->db->fetchAssociative("SELECT COUNT(*) FILTER(WHERE status='done') AS done, COUNT(*) FILTER(WHERE status='failed') AS failed,COUNT(*) FILTER(WHERE status='pending') AS pending FROM commerce_job_rows WHERE job_id=?",[$job['id']]);
            $status=(int)$counts['pending']>0 ? 'pending' : ((int)$counts['failed']>0 ? 'completed_errors' : 'completed');
            $this->db->executeStatement("UPDATE commerce_jobs SET processed=?,errors=?,status=CASE WHEN status='cancelled' THEN status ELSE ? END,updated_at=CURRENT_TIMESTAMP WHERE id=?",[(int)$counts['done'],(int)$counts['failed'],$status,$job['id']]);
            if ($status==='pending') $this->later($message,1000);
        } catch (\Throwable) {
            $this->fail($message->id,'Обработка прервана. Уже проведённые строки сохранены. Повторите необработанное; при повторной ошибке обратитесь в поддержку.');
        } finally { $this->db->executeQuery('SELECT pg_advisory_unlock(741159830)'); }
    }
    private function apply(array $job,int $position,array $row): void
    {
        $store=$job['store_id']; $product=(string)($row['product_id'] ?? '');$variant=(string)($row['variant_id'] ?? '');$warehouse=(string)($row['warehouse_id'] ?? '');$external=(string)($row['external_id'] ?? '');
        if ($product==='') {
            $item=$this->db->fetchAssociative('SELECT product_id,variant_key FROM stock_items WHERE store_id=? AND external_id=?',[$store,$external]);
            if (!$item) throw new \DomainException('Внешний Ид не сопоставлен с товаром. Загрузите CSV с product_id и external_id.');
            $product=$item['product_id'];$variant=$item['variant_key'];
        }
        if (!Uuid::isValid($product) || ($variant!=='' && !Uuid::isValid($variant))) throw new \DomainException('Некорректный идентификатор товара или варианта.');
        $productMode=$this->db->fetchOne('SELECT pricing_mode FROM products WHERE store_id=? AND id=? FOR UPDATE',[$store,$product]);
        if (!$productMode) throw new \DomainException('Товар не найден в этом магазине.');
        if ($warehouse==='') $warehouse=(string)$this->db->fetchOne('SELECT warehouse_id FROM one_c_connections WHERE store_id=?',[$store]);
        $raw=(string)($row['on_hand'] ?? '');
        $qty=$raw==='' ? null : filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000000]]);
        if ($qty===false || ($qty!==null && !Uuid::isValid($warehouse))) throw new \DomainException('Количество должно быть целым неотрицательным числом; укажите склад.');
        $price=(string)($row['price'] ?? '');
        if ($price!=='' && !preg_match('/^[0-9]{1,9}(\.[0-9]{1,2})?$/D',$price)) throw new \DomainException('Цена должна быть в рублях с точкой, до двух знаков после точки.');
        $key=Uuid::v5(Uuid::fromString($job['id']),'row:'.$position)->toRfc4122();
        $this->inventory->importSnapshot($store,$product,$variant,$warehouse,$qty,$external,$key,$job['actor']);
        if ($price!=='') {
            if ($variant==='') $this->db->executeStatement('UPDATE products SET price=?,updated_at=CURRENT_TIMESTAMP WHERE store_id=? AND id=?',[$price,$store,$product]);
            else $this->db->executeStatement('UPDATE product_variants SET price=CAST(? AS NUMERIC),price_adjustment=CAST(? AS NUMERIC)-p.price,updated_at=CURRENT_TIMESTAMP FROM products p WHERE product_variants.product_id=p.id AND p.store_id=? AND p.id=? AND product_variants.id=?',[$price,$price,$store,$product,$variant]);
        }
    }
    private function export(array $job): void
    {
        $rows=$this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.id AS product_id,COALESCE(CAST(v.id AS TEXT),'') AS variant_id,w.id AS warehouse_id,
                CASE WHEN i.tracked=TRUE THEN b.on_hand ELSE NULL END AS on_hand,
                CASE WHEN v.id IS NULL THEN p.price WHEN p.pricing_mode='shared' THEN COALESCE(v.price,p.price) ELSE v.price END AS price,
                COALESCE(i.external_id,'') AS external_id
            FROM products p LEFT JOIN product_variants v ON v.product_id=p.id AND p.pricing_mode<>'simple' AND (v.active=TRUE OR EXISTS(
                SELECT 1 FROM stock_items old WHERE old.store_id=p.store_id AND old.product_id=p.id AND old.variant_key=CAST(v.id AS text)))
            LEFT JOIN stock_items i ON i.product_id=p.id AND i.store_id=p.store_id AND i.variant_key=COALESCE(CAST(v.id AS TEXT),'')
            LEFT JOIN stock_balances b ON b.item_id=i.id LEFT JOIN stock_warehouses w ON w.id=b.warehouse_id
            WHERE p.store_id=? AND (p.pricing_mode='simple' OR v.id IS NOT NULL) ORDER BY p.id,v.id,w.id LIMIT 50 OFFSET ?
            SQL,[$job['store_id'],(int)$job['checkpoint']],[\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::INTEGER]);
        $stream=fopen('php://temp','r+');if ((int)$job['checkpoint']===0) fputcsv($stream,ImportParser::COLUMNS,';','"','');
        foreach ($rows as $row) fputcsv($stream,array_map(static fn($v)=>is_string($v) && preg_match('/^[=+\-@\t\r]/',$v) ? "'".$v : $v,array_values($row)),';','"','');
        rewind($stream);$chunk=stream_get_contents($stream);fclose($stream);
        $this->db->executeStatement("UPDATE commerce_jobs SET output_text=output_text || ?,checkpoint=checkpoint+?,processed=processed+?,status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?",[$chunk,count($rows),count($rows),count($rows)<50 ? 'completed' : 'pending',$job['id']]);
        if (count($rows)===50) $this->later(new RunJob($job['id']),1000);
    }
    private function busy(): bool
    {
        if ($this->environment==='test') return false;
        $load=sys_getloadavg(); if ($load!==false && $load[0]>2.5) return true;
        $memory=@file_get_contents('/proc/meminfo');
        return is_string($memory) && preg_match('/MemAvailable:\s+(\d+)/',$memory,$m) && (int)$m[1]<262144;
    }
    private function later(RunJob $job,int $delay): void { $this->bus->dispatch($job,[new DelayStamp($delay)]); }
    private function fail(string $id,string $message): void { $this->db->executeStatement("UPDATE commerce_jobs SET status='failed',error_message=?,updated_at=CURRENT_TIMESTAMP WHERE id=?",[mb_substr($message,0,500),$id]); }
}
