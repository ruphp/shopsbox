<?php

declare(strict_types=1);

use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Uid\Uuid;

ob_start();
require __DIR__ . '/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$storeId = $fixture['a']['store'];
$fileId = Uuid::v7()->toRfc4122();
$file = new MediaFile($fileId, $em->find(Store::class, $storeId), 'qa/layout-only.jpg', '/assets/demo/hoodie-1.jpg', 'Layout only', 'image/jpeg', 1024);
$em->persist($file);
$em->flush();
$check = static function (bool $value, string $message): void { if (!$value) throw new RuntimeException($message); };
$layout = ['version' => 1, 'sections' => [['id' => 'section-media', 'label' => 'Media check', 'rows' => [['id' => 'row-media', 'columns' => [['id' => 'column-media', 'span' => 12, 'elements' => [['id' => 'element-media', 'type' => 'image', 'image_id' => $fileId]]]]]]]]];
foreach ([['layout_document' => $layout], ['appearance_draft' => ['layout_document' => $layout]]] as $theme) {
    $db->executeStatement('UPDATE stores SET theme_settings=:theme WHERE id=:id', ['theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'id' => $storeId]);
    $em->clear();
    $repository = new DoctrineStoreMediaLibraryRepository($em);
    $view = $repository->findByStore($storeId, $fileId);
    $check($view !== null && $view->usageCount === 1 && str_contains($view->usage, 'Свободная секция'), 'Layout media usage missing');
    $check($repository->deleteIfUnused($storeId, $fileId) === null, 'Used layout media deletable');
    $em->flush();
}
$db->executeStatement("UPDATE stores SET theme_settings='{}'::jsonb WHERE id=:id", ['id' => $storeId]);
$em->clear();
$repository = new DoctrineStoreMediaLibraryRepository($em);
$check($repository->deleteIfUnused($fixture['b']['store'], $fileId) === null, 'Foreign store can delete media');
$check($repository->deleteIfUnused($storeId, $fileId) === 'qa/layout-only.jpg', 'Unreferenced media remains locked');
$em->flush();
$check($repository->findByStore($storeId, $fileId) === null, 'Deleted media still selectable');
echo "PASS synthetic database: published/draft layout media locked, foreign store denied, unreferenced media deletable\n";
