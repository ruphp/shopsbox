<?php
declare(strict_types=1);
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
$root=dirname(__DIR__,2); require $root.'/vendor/autoload.php'; (new Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev') throw new RuntimeException('Dedicated lead QA only');
$kernel=new Kernel('dev',false); $kernel->boot(); $db=$kernel->getContainer()->get('doctrine')->getConnection();
$action=$argv[1] ?? ''; $store=$argv[2] ?? '';
if (!\Symfony\Component\Uid\Uuid::isValid($store) || !$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'lead-%'",[$store])) throw new RuntimeException('Local lead fixture required');
if ($action==='styles') echo json_encode(\App\Tenant\Application\Service\StoreStylePresets::all(),JSON_THROW_ON_ERROR);
elseif ($action==='count') echo json_encode(['count'=>(int)$db->fetchOne('SELECT COUNT(*) FROM store_inquiries WHERE store_id=?',[$store]),'id'=>$db->fetchOne('SELECT id FROM store_inquiries WHERE store_id=? ORDER BY created_at,id LIMIT 1',[$store])]);
elseif ($action==='change-document') $db->executeStatement("UPDATE store_merchant_pages SET published_body=published_body || ' Updated' WHERE store_id=? AND slug='data-consent'",[$store]);
elseif ($action==='unpublish') $db->executeStatement("UPDATE stores SET publication_status='draft' WHERE id=?",[$store]);
elseif ($action==='widget-off') $db->executeStatement("UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,'{storefront_tools,feedback,enabled}','false') WHERE id=?",[$store]);
elseif(in_array($action,['quiz-change','quiz-off','quiz-popup'],true)) {
    $theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$store]),true,32,JSON_THROW_ON_ERROR);
    foreach($theme['layout_document']['sections'] as &$section)foreach($section['rows'] as &$row)foreach($row['columns'] as &$column)foreach($column['elements'] as &$element)if($element['type']==='quiz') {
        if($action==='quiz-off')$element['enabled']=false;
        elseif($action==='quiz-popup'){$element['display']='popup';$element['trigger_label']='Подобрать букет';}
        else $element['questions'][0]['options'][0]['label'].=' UPDATED';
    }
    unset($section,$row,$column,$element);
    $db->executeStatement('UPDATE stores SET theme_settings=?::jsonb WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store]);
}
elseif($action==='answers')echo json_encode($db->fetchAllAssociative('SELECT form_ref,answers_snapshot FROM store_inquiries WHERE store_id=? ORDER BY created_at,id',[$store]),JSON_THROW_ON_ERROR);
elseif ($action==='popups') {
    $theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$store]),true,32,JSON_THROW_ON_ERROR);
    foreach($theme['layout_document']['sections'] as &$section) foreach($section['rows'] as &$row) foreach($row['columns'] as &$column) foreach($column['elements'] as &$element) {
        if($element['id']==='lead-question') { $element['display']='popup';$element['trigger_label']='Задать вопрос'; }
    }
    unset($section,$row,$column,$element);
    $theme['storefront_tools']['feedback']=\App\Commerce\Leads\ContactWidgetSettings::normalize(['enabled'=>true,'title'=>'Связаться с мастерской','consent_slug'=>'data-consent']);
    $db->executeStatement('UPDATE stores SET theme_settings=?::jsonb WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store]);
}
elseif ($action==='dark') {
    $preset=\App\Tenant\Application\Service\StoreStylePresets::all()['mint-night'];
    $style=array_intersect_key($preset,array_flip(['primary_color','font_family','color_scheme','button_text_color','design_tokens']));
    $db->executeStatement('UPDATE stores SET theme_settings=theme_settings::jsonb || ?::jsonb WHERE id=?',[json_encode($style,JSON_THROW_ON_ERROR),$store]);
}
else throw new RuntimeException('Unsupported probe');
