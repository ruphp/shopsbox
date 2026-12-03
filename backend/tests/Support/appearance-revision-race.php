<?php

declare(strict_types=1);

use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Application\Service\AppearanceVersion;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineAppearanceRevisionRepository;

if (($argv[1] ?? '') === 'seed') {
    ob_start(); require __DIR__.'/appearance-preview-fixture.php';
    $fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
    $a = $fixture['a'];
    $theme = json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id', ['id' => $a['store']]), true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(['store' => $a['store'], 'tenant' => $a['tenant'], 'version' => AppearanceVersion::token($theme)], JSON_THROW_ON_ERROR);
    exit;
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
if (($_SERVER['APP_ENV'] ?? getenv('APP_ENV')) !== 'dev' || !str_contains((string) ($_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL')), '/shopsbox_workflow?')) throw new RuntimeException('Synthetic QA only');
$kernel = new App\Kernel('dev', false); $kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
try {
    (new DoctrineAppearanceRevisionRepository($em))->save($argv[1], $argv[2], $argv[3], ['hero_title' => $argv[4]], 'draft');
    echo 'saved';
} catch (AppearanceConflict) { echo 'conflict'; }
