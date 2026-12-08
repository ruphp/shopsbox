<?php
declare(strict_types=1);
ob_start();require __DIR__.'/variant-media-fixture.php';$fixture=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$a=$fixture['a'];$b=$fixture['b'];$folders=new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($db);
$check=static function(bool $ok,string $label):void { if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label."\n"; };
$folder=$folders->forProduct($a['store'],$a['tenant'],$a['product']);
$check($folder['name']===$a['productSlug'],'root alias name');
$check($folders->forProduct($a['store'],$a['tenant'],$a['product'])['id']===$folder['id'],'idempotent folder ensure');
try {$folders->forProduct($b['store'],$b['tenant'],$a['product']);throw new RuntimeException('foreign allowed');}catch(InvalidArgumentException){$check(true,'foreign product denied');}
$db->executeStatement('UPDATE products SET slug=? WHERE id=?',[str_repeat('long-alias-',7).'test',$a['product']]);
$renamed=$folders->forProduct($a['store'],$a['tenant'],$a['product']);
$check($renamed['id']===$folder['id']&&strlen($renamed['name'])>48,'same folder follows long alias without moving file URLs');
$files=new App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository($em);
$productRepo=new App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductRepository($kernel->getContainer()->get('doctrine'));
$images=new App\Catalog\Infrastructure\Persistence\Doctrine\Repository\DoctrineProductImageRepository($em);
$storage=new class implements App\FileStorage\Application\Contracts\FileStorage {
 public function write(string $key,string $contents,?string $contentType=null):App\FileStorage\Application\Dto\StoredFile{return new App\FileStorage\Application\Dto\StoredFile($key,'/files/'.$key);}
 public function read(string $key):string{throw new RuntimeException('not used');}public function delete(string $key):void{}
};
$flusher=new class($em) implements App\Catalog\Application\Contracts\EntityFlusher {public function __construct(private Doctrine\ORM\EntityManagerInterface $em){}public function flush():void{$this->em->flush();}};
$uuid=new class implements App\Catalog\Application\Contracts\UuidGenerator {public function generate():string{return Symfony\Component\Uid\Uuid::v7()->toRfc4122();}};
$em->clear();
$useCase=new App\Catalog\Application\UseCase\UploadProductImageUseCase($productRepo,$images,$storage,$flusher,$uuid,new App\FileStorage\Application\UseCase\StoreFileUsagePolicy($files),$files,$folders);
$uploaded=$useCase->execute(new App\Catalog\Application\Dto\UploadProductImageInput($a['store'],$a['product'],'general.jpg','image/jpeg',12,'local-test'));
$check($db->fetchOne('SELECT m.folder_id FROM product_images i JOIN media_files m ON m.id=i.media_file_id WHERE i.id=?',[$uploaded->id])===$folder['id'],'general product upload shares product folder');
$check($db->fetchOne('SELECT folder_id FROM media_files WHERE id=?',[$a['media']])===null,'existing shared file not moved');
$check((int)$db->fetchOne('SELECT count(*) FROM store_media_folders WHERE store_id=?',[$a['store']])===1,'no extra parent folder');
