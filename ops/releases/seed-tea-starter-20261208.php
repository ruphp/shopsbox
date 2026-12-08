<?php
declare(strict_types=1);
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$dir='var/private/starter-content-tea-20261208';$mode=$argv[1]??'';
if(!is_dir($dir))throw new RuntimeException('Private receipt directory required');
$rows=$db->fetchAllAssociative("SELECT * FROM stores WHERE slug='ivan-tea' AND public_subdomain='tea'");
if(count($rows)!==1||$rows[0]['publication_status']!=='published')throw new RuntimeException('Exact published tea shop required');
$id=$rows[0]['id'];
$snapshot=static function()use($db,$id):array{
    $result=['store'=>$db->fetchAssociative('SELECT * FROM stores WHERE id=?',[$id])];
    foreach(['products','product_variants','media_files','store_media_folders']as$table){
        $columns=$table==='products'?"to_jsonb(t)-'view_count'":'to_jsonb(t)';
        $result[$table]=$db->fetchFirstColumn('SELECT ('.$columns.')::text FROM '.$table.' t WHERE store_id=? ORDER BY id',[$id]);
    }
    $result['product_images']=$db->fetchFirstColumn('SELECT to_jsonb(i)::text FROM product_images i JOIN products p ON p.id=i.product_id WHERE p.store_id=? ORDER BY i.id',[$id]);
    return $result;
};
if($mode==='snapshot'){
    if(file_exists($dir.'/before.json'))throw new RuntimeException('Snapshot already exists');
    file_put_contents($dir.'/before.json',json_encode($snapshot(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));chmod($dir.'/before.json',0600);
    echo 'PASS exact tea before snapshot '.hash_file('sha256',$dir.'/before.json').PHP_EOL;exit;
}
if($mode!=='apply'||!preg_match('/^[a-f0-9]{64}$/D',$argv[2]??'')||!hash_equals($argv[2],hash_file('sha256',$dir.'/before.json')))throw new RuntimeException('Downloaded snapshot SHA required');
if(trim((string)@file_get_contents('var/editor-maintenance.flag'))!=='starter-content-tea-20261208')throw new RuntimeException('Targeted maintenance guard required');
$before=json_decode(file_get_contents($dir.'/before.json'),true,512,JSON_THROW_ON_ERROR);
$em->wrapInTransaction(function()use($em,$db,$id,$snapshot,$before,$dir):void{
    $db->executeQuery('SELECT id FROM stores WHERE id=? FOR UPDATE',[$id]);
    if($snapshot()!==$before)throw new RuntimeException('Tea changed since downloaded snapshot');
    $store=$em->find(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class,$id);
    $ids=(new App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent($em,new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($db)))->seed($store,true);
    if(count($ids)!==4)throw new RuntimeException('Expected exactly four new samples');
    $after=$snapshot();$oldTheme=json_decode($before['store']['theme_settings'],true,512,JSON_THROW_ON_ERROR);$newTheme=json_decode($after['store']['theme_settings'],true,512,JSON_THROW_ON_ERROR);
    unset($oldTheme['appearance_draft'],$oldTheme['starter_product_ids'],$newTheme['appearance_draft'],$newTheme['starter_product_ids']);
    if($oldTheme!==$newTheme)throw new RuntimeException('Published theme changed');
    $oldStore=$before['store'];$newStore=$after['store'];unset($oldStore['theme_settings'],$oldStore['updated_at'],$newStore['theme_settings'],$newStore['updated_at']);
    if($oldStore!==$newStore)throw new RuntimeException('Store publication/settings changed');
    foreach(['products'=>4,'product_variants'=>2,'media_files'=>4,'store_media_folders'=>4,'product_images'=>4]as$table=>$added){
        if(array_diff($before[$table],$after[$table])!==[]||count($after[$table])!==count($before[$table])+$added)throw new RuntimeException('Existing '.$table.' changed or wrong additions');
    }
    foreach($ids as$productId)if(!$db->fetchOne("SELECT id FROM products WHERE id=? AND store_id=? AND status='draft' AND publication_status='draft'",[$productId,$id]))throw new RuntimeException('Sample accidentally public');
    file_put_contents($dir.'/after.json',json_encode(['ids'=>$ids,'after'=>$after,'published_theme_preserved'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));chmod($dir.'/after.json',0600);
});
echo "PASS tea: four draft examples, draft home blocks, original catalog/photos/public design preserved\n";
