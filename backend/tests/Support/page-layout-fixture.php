<?php

declare(strict_types=1);

use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Uid\Uuid;

ob_start(); require __DIR__.'/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
foreach (['a', 'b'] as $key) {
    $id = Uuid::v7()->toRfc4122();
    $em->persist(new MediaFile($id, $em->find(Store::class, $fixture[$key]['store']), 'qa/page-'.$id.'.jpg', '/assets/demo/hoodie-1.jpg', 'Page image '.$key, 'image/jpeg', 1024));
    $fixture[$key]['pageImage'] = $id;
}
$em->flush();
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
