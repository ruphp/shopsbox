<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\Exchange\CommerceJobs;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
final readonly class OneCController
{
    public function __construct(private Connection $db,private CommerceJobs $jobs,#[Autowire('%kernel.secret%')] private string $secret) {}
    #[Route('/commerce/1c/{storeId}',name:'commerce_one_c',requirements:['storeId'=>'[0-9a-f-]{36}'],methods:['GET','POST'])]
    public function exchange(Request $request,string $storeId): Response
    {
        $config=$this->db->fetchAssociative('SELECT * FROM one_c_connections WHERE store_id=?',[$storeId]);
        if (!$config || !$config['enabled'] || $this->jobs->plan($storeId)==='free') return $this->text("failure\nОбмен недоступен.",403);
        $mode=$request->query->getString('mode'); $session=$request->getSession();
        $auth=$session->get('shopsbox_one_c_'.$storeId);
        if ($mode==='checkauth') {
            $bucket=hash_hmac('sha256','one-c-auth:'.$storeId.':'.($request->getClientIp() ?? '').':'.gmdate('Y-m-d-H'),$this->secret);
            $attempts=$this->db->fetchOne("INSERT INTO buyer_login_limits(bucket,count,expires_at) VALUES (?,1,CURRENT_TIMESTAMP+INTERVAL '2 hours') ON CONFLICT(bucket) DO UPDATE SET count=buyer_login_limits.count+1 RETURNING count",[$bucket]);
            if ((int)$attempts>60) return $this->text("failure\nСлишком много попыток входа.",429);
            if ($request->getUser()!==$storeId || !password_verify((string)$request->getPassword(),$config['password_hash'])) return $this->text("failure\nОшибка авторизации.",401);
            $session->migrate(true);
            $auth=['version'=>$config['credential_version'],'until'=>time()+3600,'batch'=>bin2hex(random_bytes(24))]; $session->set('shopsbox_one_c_'.$storeId,$auth);
            return $this->text("success\n".$session->getName()."\n".$session->getId());
        }
        if (!is_array($auth) || ($auth['version'] ?? '')!==$config['credential_version'] || (int)($auth['until'] ?? 0)<time()) return $this->text("failure\nАвторизуйтесь заново.",401);
        if ($request->query->getString('type')!=='catalog') return $this->text("failure\nЭта версия модуля принимает только цены и остатки каталога.");
        if ($mode==='init') return $this->text("zip=no\nfile_limit=1048576");
        $filename=$request->query->getString('filename');
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,90}\.xml$/D',$filename)) return $this->text("failure\nНедопустимое имя XML.",400);
        $sessionKey=hash_hmac('sha256',$storeId.':'.$auth['batch'],$this->secret);
        if ($mode==='file') {
            if (!$request->isMethod('POST') || $request->getContent()==='' || strlen($request->getContent())>1048576) return $this->text("failure\nЧасть файла должна быть от 1 байта до 1 МБ.",413);
            try {
                $this->db->transactional(function () use($storeId,$sessionKey,$filename,$request):void {
                    $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['one-c-upload:'.$storeId]);
                    $quota=$this->db->fetchAssociative("SELECT COALESCE(SUM(received_bytes),0) AS bytes,COUNT(*) AS files FROM one_c_uploads WHERE store_id=? AND created_at>CURRENT_TIMESTAMP-INTERVAL '1 day'",[$storeId]);
                    $bytes=(int)$quota['bytes'];
                    if ((int)$quota['files']>=100) throw new \DomainException('Достигнут суточный лимит файлов обмена.');
                    if ($bytes+strlen($request->getContent())>20971520) throw new \DomainException('Достигнут суточный лимит входящих файлов 20 МБ.');
                    $this->db->executeStatement('INSERT INTO one_c_uploads(id,store_id,session_key,filename) VALUES (?,?,?,?) ON CONFLICT DO NOTHING',[Uuid::v7()->toRfc4122(),$storeId,$sessionKey,$filename]);
                    $updated=$this->db->executeStatement("UPDATE one_c_uploads SET data=data || decode(?,'base64'),received_bytes=received_bytes+? WHERE store_id=? AND session_key=? AND filename=? AND job_id IS NULL AND octet_length(data)+?<=5242880",[base64_encode($request->getContent()),strlen($request->getContent()),$storeId,$sessionKey,$filename,strlen($request->getContent())]);
                    if (!$updated) throw new \DomainException('Файл уже обрабатывается или больше 5 МБ.');
                });
            } catch (\DomainException $e) { return $this->text("failure\n".$e->getMessage()); }
            return $this->text('success');
        }
        if ($mode==='import') {
            try {
                $job=$this->db->transactional(function () use($storeId,$sessionKey,$filename): array {
                    $upload=$this->db->fetchAssociative("SELECT id,job_id,encode(data,'base64') AS data FROM one_c_uploads WHERE store_id=? AND session_key=? AND filename=? FOR UPDATE",[$storeId,$sessionKey,$filename]);
                    if (!$upload) throw new \DomainException('Файл не загружен.');
                    if ($upload['job_id']) return $this->jobs->get($storeId,$upload['job_id']) ?? throw new \DomainException('Задание не найдено.');
                    $text=base64_decode($upload['data'],true); if ($text===false) throw new \DomainException('Повреждённый файл.');
                    $full=$this->full($text);
                    $id=$this->jobs->create($storeId,'1С','import','xml',$text,$full ? 'one_c_full' : 'one_c_delta');
                    $this->db->executeStatement("UPDATE one_c_uploads SET job_id=?,data=''::bytea WHERE id=?",[$id,$upload['id']]);
                    return $this->jobs->get($storeId,$id);
                });
            } catch (\DomainException $e) { return $this->text("failure\n".$e->getMessage()); }
            return $this->text(match($job['status']) {'completed'=>'success','failed','completed_errors','cancelled'=>"failure\nСмотрите отчёт задания в кабинете ShopsBox.",default=>"progress\nЗадание в очереди: ".$job['processed'].' / '.$job['total']});
        }
        return $this->text("failure\nРежим не поддерживается.",400);
    }
    private function full(string $xml): bool
    {
        if (str_contains($xml,"\0") || preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$xml)) throw new \DomainException('DTD и внешние сущности запрещены.');
        $previous=libxml_use_internal_errors(true);$r=new \XMLReader();
        try {
            if (!$r->XML($xml,null,LIBXML_NONET|LIBXML_COMPACT)) throw new \DomainException('Некорректный XML.');
            while ($r->read()) if ($r->nodeType===\XMLReader::ELEMENT && $r->localName==='ПакетПредложений') return !in_array(strtolower((string)$r->getAttribute('СодержитТолькоИзменения')),['true','1'],true);
            throw new \DomainException('Нужен файл предложений с ценами и остатками.');
        } finally { $r->close();libxml_clear_errors();libxml_use_internal_errors($previous); }
    }
    private function text(string $text,int $status=200): Response { return new Response($text."\n",$status,['Content-Type'=>'text/plain; charset=UTF-8','Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer']); }
}
