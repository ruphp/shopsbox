<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) {
    throw new RuntimeException('Isolated development database required');
}
$kernel = new App\Kernel('dev', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
require dirname(__DIR__, 2).'/migrations/Version20261207020000.php';
$db->beginTransaction();
try {
    $db->executeStatement('CREATE TEMP TABLE products (id TEXT PRIMARY KEY, price NUMERIC(12,2) NOT NULL) ON COMMIT DROP');
    $db->executeStatement('CREATE TEMP TABLE product_variants (id TEXT PRIMARY KEY, product_id TEXT NOT NULL, sku TEXT NOT NULL, price_adjustment NUMERIC(12,2)) ON COMMIT DROP');
    $db->executeStatement("INSERT INTO products VALUES ('p',50.00)");
    $db->executeStatement("INSERT INTO product_variants VALUES ('a','p','10001',300),('b','p','10002',100),('c','p','10003',-100),('d','p','10004',NULL)");
    $before = $db->fetchAllAssociative('SELECT id,product_id,sku FROM product_variants ORDER BY id');
    $migration = new DoctrineMigrations\Version20261207020000($db, new Psr\Log\NullLogger());
    $migration->up(new Doctrine\DBAL\Schema\Schema());
    foreach ($migration->getSql() as $query) $db->executeStatement($query->getStatement(), $query->getParameters());
    $expected = ['350.00','150.00','0.00','50.00'];
    if ($db->fetchFirstColumn('SELECT price FROM product_variants ORDER BY id') !== $expected) throw new RuntimeException('Legacy payable prices changed');
    if ($db->fetchAllAssociative('SELECT id,product_id,sku FROM product_variants ORDER BY id') !== $before) throw new RuntimeException('Variant identity changed');
    $db->executeStatement('UPDATE products SET price=999');
    if ($db->fetchFirstColumn('SELECT price FROM product_variants ORDER BY id') !== $expected) throw new RuntimeException('Parent price changed variant prices');
    $db->createSavepoint('negative_price');
    try {
        $db->executeStatement("UPDATE product_variants SET price=-1 WHERE id='a'");
        throw new RuntimeException('Negative price accepted');
    } catch (Doctrine\DBAL\Exception\DriverException) {
        $db->rollbackSavepoint('negative_price');
    }
} finally {
    $db->rollBack();
}
echo "PASS actual PostgreSQL migration: payable prices and identities preserved, independent prices and nonnegative constraint verified; rolled back\n";
