<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
$kernel = new Kernel($_ENV['APP_ENV'] ?? 'dev', false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if ($kernel->getEnvironment() !== 'dev' || $db->getDatabase() !== 'shopsbox_workflow') throw new RuntimeException('Isolated local QA database required.');
$snapshot = [];
foreach (['stores', 'store_merchant_pages', 'store_appearance_revisions', 'media_files', 'products', 'product_variants', 'customer_orders'] as $table) {
    $rows = $db->fetchFirstColumn('SELECT row_to_json(t)::text FROM '.$table.' t ORDER BY 1');
    $snapshot[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
}
echo json_encode($snapshot, JSON_THROW_ON_ERROR).PHP_EOL;
