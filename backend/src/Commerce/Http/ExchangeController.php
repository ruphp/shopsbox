<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\OwnerContext;
use App\Commerce\Exchange\CommerceJobs;
use App\Commerce\Exchange\ImportParser;
use App\Commerce\Inventory\InventoryService;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;
final readonly class ExchangeController
{
    public function __construct(private OwnerContext $owner,private CommerceJobs $jobs,private InventoryService $inventory,private Connection $db,private Environment $twig) {}
    #[Route('/owner/exchange',name:'owner_exchange',methods:['GET','POST'])]
    public function index(Request $request): Response
    {
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        if ($request->isMethod('POST')) {
            try {
                $action=$request->request->getString('action');
                if ($action==='import') {
                    $file=$request->files->get('file');
                    if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile || !$file->isValid() || $file->getSize()>5242880 || !in_array(strtolower($file->getClientOriginalExtension()),['csv','xml'],true)) throw new \DomainException('Выберите CSV или XML до 5 МБ.');
                    $this->jobs->create($settings->storeId,(string)$request->getSession()->get('shopsbox_auth_email'),'import',strtolower($file->getClientOriginalExtension()),(string)file_get_contents($file->getPathname()),'file',$request->request->getString('warehouse') ?: null);
                } elseif ($action==='export') $this->jobs->create($settings->storeId,(string)$request->getSession()->get('shopsbox_auth_email'),'export','csv','');
                elseif (in_array($action,['cancel','retry'],true)) $this->jobs->action($settings->storeId,$request->request->getString('job'),$action);
                elseif ($action==='one_c') {
                    if (OwnerContext::plan($settings)==='free') throw new \DomainException('Обмен 1С доступен на платном тарифе.');
                    $warehouse=$request->request->getString('warehouse');
                    if (!Uuid::isValid($warehouse) || !$this->db->fetchOne('SELECT id FROM stock_warehouses WHERE store_id=? AND id=?',[$settings->storeId,$warehouse])) throw new \DomainException('Выберите склад.');
                    $type=trim($request->request->getString('price_type')); if (mb_strlen($type)>160) throw new \DomainException('Ид типа цены слишком длинный.');
                    $enabled=$request->request->getBoolean('enabled');
                    if ($enabled && !$request->request->getBoolean('physical_stock')) throw new \DomainException('Подтвердите, что 1С передаёт физический остаток, а не свободный остаток после резервов.');
                    $password=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');
                    $this->db->executeStatement("INSERT INTO one_c_connections(store_id,password_hash,credential_version,warehouse_id,enabled,stock_source,price_type_id) VALUES (?,?,?,?,?,?,?) ON CONFLICT(store_id) DO UPDATE SET password_hash=EXCLUDED.password_hash,credential_version=EXCLUDED.credential_version,warehouse_id=EXCLUDED.warehouse_id,enabled=EXCLUDED.enabled,stock_source=EXCLUDED.stock_source,price_type_id=EXCLUDED.price_type_id",[$settings->storeId,password_hash($password,PASSWORD_BCRYPT),Uuid::v7()->toRfc4122(),$warehouse,$enabled,$enabled ? 'one_c' : 'manual',$type],[\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::BOOLEAN,\Doctrine\DBAL\ParameterType::STRING,\Doctrine\DBAL\ParameterType::STRING]);
                    $request->getSession()->getFlashBag()->add('one_c_password',$password);
                } else throw new \DomainException('Неизвестная операция.');
                $request->getSession()->getFlashBag()->add('commerce_success','Запрос принят.');
            } catch (\DomainException $e) { $request->getSession()->getFlashBag()->add('commerce_error',$e->getMessage()); }
            return new RedirectResponse('/owner/exchange',303);
        }
        $selected=$request->query->getString('job'); $job=$selected!=='' ? $this->jobs->get($settings->storeId,$selected) : null;
        return $this->private($this->twig->render('commerce/exchange.html.twig',[
            'settings'=>$settings,'plan'=>OwnerContext::plan($settings),'limit'=>CommerceJobs::rowLimit(OwnerContext::plan($settings)),
            'jobs'=>$this->jobs->list($settings->storeId),'selectedJob'=>$job,'errors'=>$job ? $this->jobs->errors($settings->storeId,$job['id']) : [],
            'directories'=>$this->inventory->directories($settings->storeId),'connection'=>$this->db->fetchAssociative('SELECT warehouse_id,enabled,stock_source,price_type_id FROM one_c_connections WHERE store_id=?',[$settings->storeId]),
        ]));
    }
    #[Route('/owner/exchange/template',name:'owner_exchange_template',methods:['GET'])]
    public function template(Request $request): Response
    {
        $this->owner->require($request);
        return $this->private(implode(';',ImportParser::COLUMNS)."\r\n",['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="shopsbox-stock-template.csv"']);
    }
    #[Route('/owner/exchange/{id}/download',name:'owner_exchange_download',requirements:['id'=>'[0-9a-f-]{36}'],methods:['GET'])]
    public function download(Request $request,string $id): Response
    {
        $settings=$this->owner->require($request);$job=$this->jobs->get($settings->storeId,$id);
        if (!$job || $job['kind']!=='export' || $job['status']!=='completed') return new Response('Файл не готов или не найден.',404);
        return $this->private($job['output_text'],['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="shopsbox-stock.csv"']);
    }
    private function private(string $body,array $headers=[]): Response { return new Response($body,200,$headers+['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer']); }
}
