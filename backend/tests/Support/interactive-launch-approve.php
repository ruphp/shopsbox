<?php

declare(strict_types=1);

use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) throw new RuntimeException('Isolated workflow development database required');
$storeId = $argv[1] ?? '';
if (!preg_match('/^[a-f0-9-]{36}$/', $storeId)) throw new RuntimeException('Fixture store ID required');
$kernel = new Kernel('dev', false); $kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$store = $em->find(Store::class, $storeId);
if (!$store instanceof Store || !str_starts_with($store->slug(), 'checkout-') || !in_array($store->publicationStatus(), ['pending_review', 'published'], true)) throw new RuntimeException('Submitted local checkout fixture required');
$decision = $argv[2] ?? 'approve';
if ($decision === 'reject') {
    $store->rejectPublication(null, 'Уточните данные заявки');
} elseif ($decision === 'approve') {
    $store->approvePublication(null);
} else {
    throw new RuntimeException('Unsupported fixture decision');
}
$em->flush();
echo "PASS simulated moderation decision for isolated fixture\n";
