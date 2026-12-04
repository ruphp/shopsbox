<?php

declare(strict_types=1);

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;

ob_start(); require __DIR__.'/page-layout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$account = $fixture['a'];
$section = static fn (string $id, string $surface, array $elements): array => [
    'id' => 'section-'.$id, 'label' => $id === 'home' ? '<img src=x onerror=alert(1)>' : $id, 'surface' => $surface,
    'rows' => [['id' => 'row-'.$id, 'columns' => [['id' => 'column-'.$id, 'span' => 12, 'elements' => $elements]]]],
];
$document = ['version' => 1, 'sections' => [
    $section('home', 'home', [
        ['id' => 'element-heading', 'type' => 'heading', 'text' => ''],
        ['id' => 'element-image', 'type' => 'image', 'image_id' => $account['pageImage']],
        ['id' => 'element-button', 'type' => 'button', 'label' => '', 'url' => ''],
        ['id' => 'element-html', 'type' => 'html', 'html' => ''],
    ]),
    $section('catalog', 'catalog', [['id' => 'element-catalog', 'type' => 'text', 'text' => '']]),
    $section('hidden', 'home', [['id' => 'element-hidden', 'type' => 'heading', 'text' => '']]),
]];
$media = new StoreMediaFileView($account['pageImage'], 'QA photo', '/assets/demo/hoodie-1.jpg', 'image/jpeg', 'image', 1024, '', '2026-12-04');
$document = (new LayoutDocumentNormalizer())->normalize($document, [$account['pageImage'] => $media], ['featured']);
$db = $em->getConnection();
$theme = json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id', ['id' => $account['store']]), true, flags: JSON_THROW_ON_ERROR);
$theme['layout_document'] = $document;
$theme['sections'] = ['hero', 'product:featured', 'layout:section-home', 'layout:section-catalog'];
$db->executeStatement('UPDATE stores SET theme_settings=:theme WHERE id=:id', ['theme' => json_encode($theme, JSON_THROW_ON_ERROR), 'id' => $account['store']]);
echo json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
