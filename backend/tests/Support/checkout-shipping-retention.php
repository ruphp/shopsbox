<?php

declare(strict_types=1);

use App\Kernel;
use App\Sales\Presentation\Console\PurgeShippingOffersCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'test') throw new RuntimeException('Test environment required.');
$kernel = new Kernel('test', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if ($db->getDatabase() !== 'shopsbox_workflow_test') throw new RuntimeException('Isolated shipping database required.');
$ids = $db->fetchFirstColumn('SELECT id FROM store_shipping_offers ORDER BY expires_at DESC LIMIT 2');
if (count($ids) < 2) throw new RuntimeException('Run shipping browser fixtures first.');
$hashSql = "SELECT md5(COALESCE(jsonb_agg(to_jsonb(o) ORDER BY id)::text,'[]')) FROM customer_orders o";
$before = $db->fetchOne($hashSql);
$db->executeStatement("UPDATE store_shipping_offers SET expires_at=CURRENT_TIMESTAMP - INTERVAL '1 second' WHERE id=:id", ['id' => $ids[0]]);
$db->executeStatement("UPDATE store_shipping_offers SET expires_at=CURRENT_TIMESTAMP + INTERVAL '15 minutes' WHERE id=:id", ['id' => $ids[1]]);
$output = new BufferedOutput();
$exit = (new PurgeShippingOffersCommand($db))->run(new ArrayInput([]), $output);
if ($exit !== 0 || $db->fetchOne('SELECT id FROM store_shipping_offers WHERE id=:id', ['id' => $ids[0]]) !== false
    || $db->fetchOne('SELECT id FROM store_shipping_offers WHERE id=:id', ['id' => $ids[1]]) !== $ids[1] || $before !== $db->fetchOne($hashSql)) {
    throw new RuntimeException('Offer retention changed active offers or order snapshots.');
}
echo "PASS expired offers removed, active offer retained, all order snapshots unchanged.\n";
