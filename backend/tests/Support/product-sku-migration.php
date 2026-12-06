<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev' || !str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?')) throw new RuntimeException('Isolated development database required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
require dirname(__DIR__,2).'/migrations/Version20261206020000.php';
$db->beginTransaction();
try {
    $db->executeStatement('CREATE TEMP TABLE products (id TEXT PRIMARY KEY,store_id TEXT NOT NULL,name TEXT NOT NULL) ON COMMIT DROP');
    $db->executeStatement("INSERT INTO products VALUES ('old','a','Unchanged')");
    $migration=new DoctrineMigrations\Version20261206020000($db,new Psr\Log\NullLogger());
    $migration->up(new Doctrine\DBAL\Schema\Schema());
    foreach($migration->getSql() as $query) $db->executeStatement($query->getStatement(),$query->getParameters());
    if($db->fetchOne("SELECT sku FROM products WHERE id='old'")!==null) throw new RuntimeException('Existing product got an invented article');
    $db->executeStatement("INSERT INTO products VALUES ('a1','a','First','CHAY-250'),('b1','b','Other store','CHAY-250')");
    $db->createSavepoint('duplicate_sku');
    try {$db->executeStatement("INSERT INTO products VALUES ('a2','a','Duplicate','CHAY-250')");throw new RuntimeException('Duplicate article accepted');}
    catch(Doctrine\DBAL\Exception\UniqueConstraintViolationException) {$db->rollbackSavepoint('duplicate_sku');}
} finally {$db->rollBack();}
echo "PASS actual product article migration: old rows unchanged, store isolation and duplicate constraint; rolled back\n";
