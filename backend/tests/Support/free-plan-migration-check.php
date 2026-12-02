<?php

declare(strict_types=1);

use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

ob_start();
require __DIR__ . '/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
require dirname(__DIR__, 2) . '/migrations/Version20261202230000.php';
$db = $em->getConnection();
$check = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$db->beginTransaction();
try {
    $db->executeStatement("UPDATE stores SET plan='paid',plan_expires_at='2030-01-01' WHERE id=:id", ['id' => $fixture['b']['store']]);
    $paid = $db->fetchAssociative('SELECT * FROM stores WHERE id=:id', ['id' => $fixture['b']['store']]);
    foreach (['2020-01-11', '2030-01-11'] as $expiry) {
        $db->executeStatement("UPDATE stores SET plan='trial',trial_started_at='2020-01-01',plan_expires_at=:expiry WHERE id=:id", ['id' => $fixture['a']['store'], 'expiry' => $expiry]);
        $before = $db->fetchAssociative('SELECT * FROM stores WHERE id=:id', ['id' => $fixture['a']['store']]);
        $migration = new DoctrineMigrations\Version20261202230000($db, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) $db->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        $after = $db->fetchAssociative('SELECT * FROM stores WHERE id=:id', ['id' => $fixture['a']['store']]);
        $check($after['plan'] === 'free' && $after['plan_expires_at'] === null, 'Trial did not become indefinite Free');
        foreach (['plan', 'plan_expires_at', 'updated_at'] as $key) { unset($before[$key], $after[$key]); }
        $check($before === $after, 'Unrelated store data changed');
        $check($paid === $db->fetchAssociative('SELECT * FROM stores WHERE id=:id', ['id' => $fixture['b']['store']]), 'Paid store changed');
    }
} finally { $db->rollBack(); }
echo "PASS expired/active trial migration, preserved trial history and store fields, byte-equivalent paid row; test transaction rolled back\n";
