<?php
declare(strict_types=1);

define('YII_DEBUG', false); define('YII_ENV', 'prod');
$root = '/var/www/sitewidget';
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
require $root.'/vendor/yiisoft/yii2/Yii.php';
new yii\console\Application(require $root.'/config/console.php');
$db = Yii::$app->db; $mode = $argv[1] ?? 'snapshot'; $file = $argv[2] ?? '';
$copy = [
    24 => 'Укажите своё описание магазина, контакты и данные продавца. Проверьте доставку и оплату, затем сохраните изменения.',
    26 => 'Выберите готовый стиль и замените тексты блоков своими. Нажмите «Опубликовать» в редакторе, чтобы применить оформление. Сам магазин пока закрыт.',
    25 => 'Замените примеры своими товарами или добавьте новые. Проверьте фотографии, цены и варианты, затем опубликуйте хотя бы один товар. Тестовые черновики шаг не завершают.',
    27 => 'Проверьте свои данные, подтвердите телефон и выберите публичный адрес. Отправьте магазин на проверку. Шаг завершится после успешной отправки заявки.',
];
if (!preg_match('#^/var/www/sitewidget/runtime/private/starter-tour-20261208/[a-z-]+\.json$#D', $file)) throw new RuntimeException('Private receipt path required');
$read = static function (bool $lock = false) use ($db): array {
    $tour = $db->createCommand('SELECT * FROM sw_onboardings WHERE id=6 AND public_key=14'.($lock ? ' FOR UPDATE' : ''))->queryOne();
    $steps = $db->createCommand('SELECT st.* FROM sw_onboarding_steps st JOIN sw_onboarding_sections s ON s.id=st.section_id WHERE s.onboarding_id=6 ORDER BY st.id'.($lock ? ' FOR UPDATE OF st' : ''))->queryAll();
    if (!$tour || array_column($steps, 'id') !== [24,25,26,27]) throw new RuntimeException('Exact four-step tour required');
    return ['tour' => $tour, 'steps' => $steps];
};
if ($mode === 'snapshot') {
    if (file_exists($file)) throw new RuntimeException('Snapshot already exists');
    $before = $read(); file_put_contents($file, json_encode($before, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)); chmod($file,0600);
    echo json_encode($before, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL; exit;
}
if ($mode === 'fixture') {
    $snapshot = $read(); $byId = array_column($snapshot['steps'], null, 'id');
    $content = [];
    foreach ($copy as $id => $text) {
        $step = $byId[$id];
        $content[] = ['id'=>$id,'onbording_part_id'=>$step['section_id'],'text'=>$text,'selector'=>$step['selector'],'position'=>$step['position'],'completion'=>['selector'=>$step['completion_selector'],'attribute'=>$step['completion_attribute'],'equals'=>$step['completion_value']]];
    }
    $tour=$snapshot['tour'];$tour['is_blur']=(int)$tour['is_blur'];$tour['repeat_count']=0;$tour['count_viewed']=0;$tour['count_unviewed']=4;
    $tour['data']=[['id'=>8,'onboarding_id'=>6,'content'=>$content,'next_url'=>'','start_step'=>0,'step_offset'=>0,'total_steps'=>4]];
    echo json_encode([$tour],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;exit;
}
if ($mode !== 'apply') throw new RuntimeException('Known mode required');
$before = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
$tx = $db->beginTransaction();
try {
    if ($read(true) !== $before) throw new RuntimeException('Tour changed since downloaded snapshot');
    $progress = $db->createCommand("SELECT md5(COALESCE(jsonb_agg(to_jsonb(p) ORDER BY p.id)::text,'')) FROM sw_onboarding_progress p WHERE onboarding_id=6")->queryScalar();
    $expected = $before;
    foreach ($expected['steps'] as &$step) {
        $id = $step['id']; $step['text'] = $copy[$id];
        $step['sort_order'] = (array_search($id, [24,26,25,27], true) + 1) * 10;
        if ($db->createCommand()->update('sw_onboarding_steps', ['text' => $step['text'], 'sort_order' => $step['sort_order']], ['id' => $id])->execute() !== 1) throw new RuntimeException('Step update failed');
    }
    unset($step);
    if ($read() !== $expected) throw new RuntimeException('Unexpected tour field changed');
    if ($progress !== $db->createCommand("SELECT md5(COALESCE(jsonb_agg(to_jsonb(p) ORDER BY p.id)::text,'')) FROM sw_onboarding_progress p WHERE onboarding_id=6")->queryScalar()) throw new RuntimeException('Progress changed concurrently');
    $receipt = ['before_sha256' => hash_file('sha256',$file), 'after' => $expected, 'progress_unchanged' => true];
    file_put_contents(dirname($file).'/after.json',json_encode($receipt,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)); chmod(dirname($file).'/after.json',0600);
    $tx->commit(); echo "PASS exact tour 6 copy/order only; stable step IDs/selectors/completion rules; progress untouched\n";
} catch (Throwable $error) { $tx->rollBack(); throw $error; }
