<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\OwnerContext;
use App\Commerce\Notifications\NotificationRecipients;
use App\Commerce\Notifications\NotificationEvents;
use App\Commerce\Notifications\NotificationSender;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;
final readonly class NotificationController
{
    public function __construct(private OwnerContext $owner,private NotificationRecipients $recipients,private NotificationEvents $events,private NotificationSender $sender,private Connection $db,private Environment $twig) {}
    #[Route('/owner/notifications',name:'owner_notifications',methods:['GET','POST'])]
    public function index(Request $request): Response
    {
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        if ($request->isMethod('POST')) {
            try {
                $id=$request->request->getString('recipient'); $action=$request->request->getString('action');
                if ($action==='add') $this->recipients->add($settings,$request->request->getString('name'),(string)$request->getSession()->get('shopsbox_auth_email'));
                elseif ($action==='save') $this->recipients->save($settings->storeId,$id,$request->request->all('disabled'));
                elseif ($action==='remove') $this->recipients->remove($settings->storeId,$id);
                elseif ($action==='disconnect') $this->recipients->disconnect($settings->storeId,$id,$request->request->getString('channel'));
                elseif ($action==='connect') {
                    $channel=$request->request->getString('channel');
                    if ($channel!=='email') throw new \DomainException('Этот канал пока недоступен.');
                    $email=strtolower(trim($request->request->getString('email')));
                    $connection=$this->recipients->begin($settings,$id,$channel,$channel==='email' ? $email : null);
                    $this->sender->email($email,'Подтверждение уведомлений - ShopsBox','Код подтверждения email для уведомлений: '.$connection['token'].'. Действует 10 минут. Введите его в кабинете магазина. Если вы не подключали уведомления, проигнорируйте письмо.');
                } elseif ($action==='confirm') $this->recipients->confirm($settings,$request->request->getString('connection'),$request->request->getString('code'));
                elseif ($action==='test') {
                    $last=(int)$request->getSession()->get('shopsbox_notification_test',0);
                    if ($last>time()-60) throw new \DomainException('Тест доступен один раз в минуту.');
                    $this->events->record($settings->storeId,'test','test:'.\Symfony\Component\Uid\Uuid::v7()->toRfc4122());
                    $request->getSession()->set('shopsbox_notification_test',time());
                } else throw new \DomainException('Неизвестная операция.');
                $request->getSession()->getFlashBag()->add('commerce_success','Запрос обработан. Статус подключения и доставки показан ниже.');
            } catch (\DomainException $e) {
                $messages=['email_unconfigured'=>'Отправка писем ещё не настроена.','delivery_unknown'=>'Не удалось подтвердить отправку письма. Повторите позже.'];
                $request->getSession()->getFlashBag()->add('commerce_error',$messages[$e->getMessage()] ?? $e->getMessage());
            }
            return new RedirectResponse('/owner/notifications',303);
        }
        return new Response($this->twig->render('commerce/notifications.html.twig',[
            'settings'=>$settings,'plan'=>OwnerContext::plan($settings),'limit'=>NotificationRecipients::limit(OwnerContext::plan($settings)),
            'recipients'=>$this->recipients->list($settings->storeId),'pending'=>$this->recipients->pending($settings->storeId),'events'=>array_diff_key(NotificationEvents::LABELS,['test'=>true]),
            'deliveries'=>$this->db->fetchAllAssociative('SELECT d.state,d.channel,d.error_code,d.updated_at,r.name,e.kind FROM notification_deliveries d JOIN notification_events e ON e.id=d.event_id JOIN notification_recipients r ON r.id=d.recipient_id AND r.store_id=e.store_id WHERE e.store_id=? ORDER BY d.updated_at DESC LIMIT 30',[$settings->storeId]),
        ]),200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer']);
    }
}
