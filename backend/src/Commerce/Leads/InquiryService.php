<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

use App\Storefront\Application\Dto\StorefrontStoreView;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class InquiryService
{
    public function __construct(private Connection $db, private LeadForms $forms) {}

    public function limit(string $store,string $peer): void
    {
        $this->db->executeStatement('DELETE FROM store_inquiry_limits WHERE store_id=? AND expires_at<CURRENT_TIMESTAMP',[$store]);
        foreach (['peer:'.$peer=>30,'store'=>500] as $key=>$maximum) {
            $bucket=hash('sha256',$key.':'.gmdate('Y-m-d-H'));
            $count=(int)$this->db->fetchOne("INSERT INTO store_inquiry_limits(store_id,bucket,hits,expires_at) VALUES (?,?,1,CURRENT_TIMESTAMP+INTERVAL '2 hours') ON CONFLICT(store_id,bucket) DO UPDATE SET hits=store_inquiry_limits.hits+1 RETURNING hits",[$store,$bucket]);
            if ($count>$maximum) throw new \DomainException('Слишком много запросов. Повторите позже.');
        }
    }

    public function submit(StorefrontStoreView $store,string $ref,string $receipt,string $actor,array $input,bool $host): string
    {
        if (!preg_match('/^[a-f0-9]{32,64}$/D',$receipt) || !preg_match('/^[a-f0-9]{64}$/D',$actor)) throw new \DomainException('Обновите страницу формы.');
        return $this->db->transactional(function () use($store,$ref,$receipt,$actor,$input,$host): string {
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['store-inquiries:'.$store->id]);
            $prior=$this->db->fetchAssociative('SELECT id,payload_hash,kind,answers_snapshot FROM store_inquiries WHERE store_id=? AND actor_hash=? AND receipt=?',[$store->id,$actor,$receipt]);
            $snapshot=$prior ? null : $this->forms->snapshot($store,$ref,$host);
            $frozen=$prior && $prior['answers_snapshot']!==null ? (is_string($prior['answers_snapshot']) ? json_decode($prior['answers_snapshot'],true,16,JSON_THROW_ON_ERROR) : $prior['answers_snapshot']) : null;
            $questions=$prior ? ($frozen!==null ? QuizDefinition::frozenQuestions($frozen) : null) : ($snapshot['definition']['questions'] ?? null);
            $values=LeadFormDefinition::submission($input,$prior ? $prior['kind'] : $snapshot['definition']['kind'],$questions!==null);
            $answers=$questions===null ? null : QuizDefinition::answers($input['answers'] ?? null,$questions);
            if(!$prior && $questions!==null && !hash_equals(QuizDefinition::hash($snapshot['definition']),is_string($input['quiz_hash'] ?? null) ? $input['quiz_hash'] : '')) throw new \DomainException('Настройки квиза изменились. Обновите страницу.');
            $parts=[$ref,$values];if($answers!==null)$parts[]=$answers;
            $payload=hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR));
            if ($prior) {
                if (!hash_equals($prior['payload_hash'],$payload)) throw new \DomainException('Эта отправка уже завершена. Обновите страницу для нового обращения.');
                return $prior['id'];
            }
            if (!hash_equals(hash('sha256',json_encode($snapshot['documents'],JSON_THROW_ON_ERROR)),is_string($input['documents_hash'] ?? null) ? $input['documents_hash'] : '')) throw new \DomainException('Документы формы изменились. Обновите страницу и ознакомьтесь с ними перед отправкой.');
            $actorCount=(int)$this->db->fetchOne("SELECT COUNT(*) FROM store_inquiries WHERE store_id=? AND actor_hash=? AND created_at>CURRENT_TIMESTAMP-INTERVAL '10 minutes'",[$store->id,$actor]);
            $storeCount=(int)$this->db->fetchOne("SELECT COUNT(*) FROM store_inquiries WHERE store_id=? AND created_at>CURRENT_TIMESTAMP-INTERVAL '1 hour'",[$store->id]);
            if ($actorCount>=3 || $storeCount>=100) throw new \DomainException('Слишком много обращений. Повторите позже.');
            $id=Uuid::v7()->toRfc4122();
            $this->db->insert('store_inquiries',array_merge($values,[
                'id'=>$id,'store_id'=>$store->id,'receipt'=>$receipt,'actor_hash'=>$actor,'payload_hash'=>$payload,
                'form_ref'=>$ref,'kind'=>$snapshot['definition']['kind'],'title'=>$snapshot['definition']['title'],
                'answers_snapshot'=>$answers===null ? null : json_encode($answers,JSON_THROW_ON_ERROR),
                'source_path'=>$this->sourcePath($input['source_path'] ?? '',$store,$host),
                'consent_snapshot'=>json_encode(['version'=>1,'purpose'=>$snapshot['definition']['kind'],'accepted_at'=>gmdate(DATE_ATOM),'label'=>'Согласен на обработку данных обращения','documents'=>$snapshot['documents']],JSON_THROW_ON_ERROR),
            ]));
            return $id;
        });
    }

    private function sourcePath(mixed $path,StorefrontStoreView $store,bool $host): string
    {
        if (!is_string($path) || strlen($path)>500 || !str_starts_with($path,'/') || str_starts_with($path,'//') || preg_match('/[\x00-\x20\\\\?#]/',$path) || (!$host && !str_starts_with($path,'/s/'.$store->slug.'/') && $path!=='/s/'.$store->slug)) return $host ? '/' : '/s/'.$store->slug;
        return $path;
    }

    public function page(string $store,string $status,int $page): array
    {
        if (!in_array($status,['all','new','processing','closed'],true)) $status='all';
        $where=$status==='all' ? '' : ' AND status=:status';
        $params=['store'=>$store]; if ($status!=='all') $params['status']=$status;
        $count=(int)$this->db->fetchOne('SELECT COUNT(*) FROM store_inquiries WHERE store_id=:store'.$where,$params);
        $page=max(1,min(max(1,(int)ceil($count/20)),$page));
        $rows=$this->db->fetchAllAssociative('SELECT id,kind,title,customer_name,contact,message,preferred_time,source_path,status,created_at,answers_snapshot FROM store_inquiries WHERE store_id=:store'.$where.' ORDER BY created_at DESC,id DESC LIMIT 20 OFFSET '.(($page-1)*20),$params);
        foreach($rows as &$row)$row['answers_snapshot']=is_string($row['answers_snapshot']) ? json_decode($row['answers_snapshot'],true,16,JSON_THROW_ON_ERROR) : $row['answers_snapshot'];unset($row);
        return ['items'=>$rows,'page'=>$page,'pages'=>max(1,(int)ceil($count/20)),'count'=>$count,'status'=>$status];
    }

    public function status(string $store,string $id,string $status): bool
    {
        if (!Uuid::isValid($id) || !in_array($status,['new','processing','closed'],true)) throw new \DomainException('Проверьте статус обращения.');
        return $this->db->executeStatement('UPDATE store_inquiries SET status=?,updated_at=CURRENT_TIMESTAMP WHERE store_id=? AND id=?',[$status,$store,$id])===1;
    }
}
