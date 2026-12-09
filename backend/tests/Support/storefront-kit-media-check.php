<?php
declare(strict_types=1);
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1'||($_SERVER['APP_ENV']??'')!=='dev')throw new RuntimeException('Dedicated kit QA only');
$kernel=new Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$storeId=$argv[1]??'';
if(!Uuid::isValid($storeId)||!$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'kit-%'",[$storeId]))throw new RuntimeException('Local kit fixture required');
$db->beginTransaction();
try{
    $store=$em->find(Store::class,$storeId);$original=$store->themeSettings();$id=Uuid::v7()->toRfc4122();
    $file=new MediaFile($id,$store,'qa/mobile-only/'.$id,'/assets/demo/flowers/hero-one.webp','mobile-only.webp','image/webp',0);$em->persist($file);$em->flush();
    $repository=new DoctrineStoreMediaLibraryRepository($em);
    foreach(['published','draft'] as $mode){
        $theme=$original;$theme['hero_slides'][0]['mobile_image_id']=$mode==='published'?$id:null;
        if($mode==='draft')$theme['appearance_draft']=['hero_slides'=>[['title'=>'Draft','mobile_image_id'=>$id]]];
        $store->updateThemeSettings($theme);$em->flush();
        $view=$repository->findByStore($storeId,$id);
        $label=($mode==='draft'?'Черновик: ':'').'Мобильный баннер: слайд 1';
        if(!$view||!in_array($label,$view->usageLabels,true)||$repository->deleteIfUnused($storeId,$id)!==null||$file->deletedAt()!==null)throw new RuntimeException('Mobile-only media deletion guard failed: '.$mode);
    }
}finally{$db->rollBack();$em->clear();}
echo "PASS mobile-only banner usage and deletion guard for published/draft; transaction rolled back\n";
