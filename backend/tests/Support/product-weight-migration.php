<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev' || !str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?')) throw new RuntimeException('Isolated development database required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
require dirname(__DIR__,2).'/migrations/Version20261206010000.php';
$db->beginTransaction();
try {
    $db->executeStatement('CREATE TEMP TABLE products (id TEXT PRIMARY KEY, name TEXT NOT NULL) ON COMMIT DROP');
    $db->executeStatement("INSERT INTO products VALUES ('old','Unchanged')");
    $migration=new DoctrineMigrations\Version20261206010000($db,new Psr\Log\NullLogger());
    $migration->up(new Doctrine\DBAL\Schema\Schema());
    foreach($migration->getSql() as $query) $db->executeStatement($query->getStatement(),$query->getParameters());
    $row=$db->fetchAssociative("SELECT * FROM products WHERE id='old'");
    if($row['weight_value']!==null || $row['weight_unit']!=='g' || $row['name']!=='Unchanged') throw new RuntimeException('Existing product changed');
    $db->executeStatement("INSERT INTO products VALUES ('valid','Valid',0.25,'kg')");
    foreach([[0,'g'],[-1,'g'],[1,'lb']] as $bad) {
        $db->createSavepoint('invalid_weight');
        try {$db->executeStatement("INSERT INTO products VALUES ('bad','Invalid',?,?)",$bad);throw new RuntimeException('Invalid database weight accepted');}
        catch(Doctrine\DBAL\Exception\DriverException) {$db->rollbackSavepoint('invalid_weight');}
    }
} finally {$db->rollBack();}
echo "PASS actual additive migration in isolated PostgreSQL temp table, existing row preserved and invalid weights rejected; rolled back\n";
