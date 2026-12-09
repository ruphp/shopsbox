<?php
declare(strict_types=1);
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant,Store,User,Role,UserRoleAssignment};
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

$root=dirname(__DIR__,2);
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
if (($_SERVER['APP_ENV'] ?? '')!=='dev' || getenv('SHOPSBOX_LEADS_QA')!=='1') throw new RuntimeException('Dedicated lead-forms QA environment required');
$kernel=new Kernel('dev',false); $kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager(); $db=$em->getConnection();
$id=static fn():string=>Uuid::v7()->toRfc4122();
$role=$em->getRepository(Role::class)->findOneBy(['code'=>'store_owner']);
if (!$role) { $role=new Role($id(),'store_owner','Владелец','store',[]); $em->persist($role); $em->flush(); }
$tag=bin2hex(random_bytes(4)); $fixture=[];
$popups=in_array('--popups',$argv,true);
$quiz=in_array('--quiz',$argv,true);
foreach (['a','b'] as $letter) {
    $email='lead-'.$tag.'-'.$letter.'@example.test'; $slug='lead-'.$tag.'-'.$letter;
    $tenant=new Tenant($id(),'Leads QA','active',$email);
    $store=new Store($id(),$tenant,'Мастерская цветов',$slug,$slug.'.shopsbox.local','active','RUB','Asia/Yekaterinburg');
    $store->approvePublication(null);
    $user=new User($id(),$tenant,$email,'QA owner','active',false);
    $user->setPasswordHash(password_hash('Workflow-local-2026!',PASSWORD_BCRYPT,['cost'=>4]));
    foreach ([$tenant,$store,$user,new UserRoleAssignment($id(),$user,$role,$tenant,$store)] as $entity) $em->persist($entity);
    $em->flush();
    $elements=[];
    foreach (['inquiry'=>'Поможем выбрать букет','question'=>'Вопрос о товаре','callback'=>'Жду звонка'] as $kind=>$title) $elements[]=['id'=>'lead-'.$kind,'type'=>'form','kind'=>$kind,'title'=>$title,'description'=>'','submit_label'=>'Отправить','privacy_slug'=>'privacy','consent_slug'=>'data-consent','enabled'=>true];
    if($quiz) $elements=[['id'=>'quiz-bouquet','type'=>'quiz','title'=>'Подберём букет','description'=>'Расскажите о пожеланиях, и флорист поможет с выбором.','submit_label'=>'Передать флористу','privacy_slug'=>'privacy','consent_slug'=>'data-consent','questions'=>[
        ['id'=>'occasion','title'=>'Для какого повода выбираете?','options'=>[['id'=>'birthday','label'=>'День рождения'],['id'=>'thanks','label'=>'Поблагодарить'],['id'=>'just-because','label'=>'Без повода']]],
        ['id'=>'budget','title'=>'На какой бюджет ориентироваться?','options'=>[['id'=>'up-to-three','label'=>'До 3 000 ₽'],['id'=>'three-five','label'=>'3 000 - 5 000 ₽'],['id'=>'discuss','label'=>'Обсудить с флористом']]],
    ]]];
    $elements[]=['id'=>'lead-disabled','type'=>'form','kind'=>'inquiry','title'=>'DISABLED_FORM_MUST_NOT_RENDER','enabled'=>false];
    $document=(new LayoutDocumentNormalizer())->normalize(['version'=>1,'sections'=>[['id'=>'section-leads','label'=>'Связаться с нами','rows'=>array_map(static fn(array $element):array=>['id'=>'row-'.$element['id'],'columns'=>[['id'=>'col-'.$element['id'],'span'=>12,'elements'=>[$element]]]],$elements)]]],[],[]);
    $theme=['sections'=>['layout:section-leads'],'layout_document'=>$document,'primary_color'=>'#286649','button_text_color'=>'#ffffff','color_scheme'=>'light'];
    if ($popups) {
        $theme['layout_document']['sections'][0]['rows'][1]['columns'][0]['elements'][0]['display']='popup';
        $theme['layout_document']['sections'][0]['rows'][1]['columns'][0]['elements'][0]['trigger_label']='Задать вопрос';
        $theme['storefront_tools']['feedback']=\App\Commerce\Leads\ContactWidgetSettings::normalize(['enabled'=>$letter==='a','title'=>'Связаться с мастерской','consent_slug'=>'data-consent']);
        $db->executeStatement('UPDATE stores SET contact_email=?,contact_phone=? WHERE id=?',['shop@example.test','+79000000001',$store->id()]);
    }
    $db->executeStatement('UPDATE stores SET theme_settings=CAST(? AS jsonb) WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store->id()]);
    foreach (['privacy'=>'Политика локальной QA-демонстрации. Не для реального сбора данных.','data-consent'=>'Отдельное тестовое согласие для проверки формы. Не юридический шаблон.'] as $slugPage=>$body) {
        $db->insert('store_merchant_pages',['store_id'=>$store->id(),'slug'=>$slugPage,'revision'=>$id(),'draft_title'=>$slugPage,'draft_body'=>$body,'published_title'=>$slugPage,'published_body'=>$body,'published_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
    }
    $pageLayout=$document;
    $pageLayout['sections'][0]['rows']=[$document['sections'][0]['rows'][$quiz ? 0 : 2]];
    $db->insert('store_merchant_pages',['store_id'=>$store->id(),'slug'=>'contact-us','revision'=>$id(),'draft_title'=>'Связаться','draft_body'=>'','draft_layout'=>json_encode($pageLayout,JSON_THROW_ON_ERROR),'published_title'=>'Связаться','published_body'=>'','published_layout'=>json_encode($pageLayout,JSON_THROW_ON_ERROR),'published_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
    $fixture[$letter]=['email'=>$email,'store'=>$store->id(),'slug'=>$slug,'tenant'=>$tenant->id()];
}
echo json_encode($fixture,JSON_THROW_ON_ERROR).PHP_EOL;
