<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated development database required');
$k=new App\Kernel('dev',false);$k->boot();$db=$k->getContainer()->get('doctrine')->getConnection();require dirname(__DIR__,2).'/migrations/Version20261207030000.php';
$db->beginTransaction();
try{
 $db->executeStatement('CREATE TEMP TABLE products(id TEXT PRIMARY KEY,price NUMERIC(12,2)) ON COMMIT DROP');
 $db->executeStatement('CREATE TEMP TABLE product_variants(id TEXT PRIMARY KEY,product_id TEXT,active BOOLEAN,sku TEXT,price NUMERIC(12,2) NOT NULL) ON COMMIT DROP');
 $db->executeStatement("INSERT INTO products VALUES('simple',100),('variants',50),('inactive',80)");
 $db->executeStatement("INSERT INTO product_variants VALUES('a','variants',TRUE,'10001',150),('b','variants',TRUE,'10002',350),('c','inactive',FALSE,'10003',90)");
 $before=$db->fetchAllAssociative('SELECT * FROM product_variants ORDER BY id');
 $migration=new DoctrineMigrations\Version20261207030000($db,new Psr\Log\NullLogger());$migration->up(new Doctrine\DBAL\Schema\Schema());foreach($migration->getSql()as$q)$db->executeStatement($q->getStatement(),$q->getParameters());
 if($before!==$db->fetchAllAssociative('SELECT * FROM product_variants ORDER BY id'))throw new RuntimeException('Variant identity/price/active changed');
 if($db->fetchOne("SELECT pricing_mode FROM products WHERE id='simple'")!=='simple')throw new RuntimeException('Simple mode missing');
 if($db->fetchOne("SELECT COUNT(*) FROM products WHERE id IN ('variants','inactive') AND pricing_mode='individual'")!==2)throw new RuntimeException('Variant mode missing');
 $db->executeStatement("UPDATE products SET pricing_mode='shared' WHERE id='variants'");$db->executeStatement("UPDATE product_variants SET price=NULL WHERE id='a'");
 if($db->fetchOne("SELECT COALESCE(v.price,p.price) FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id='a'")!=='50.00')throw new RuntimeException('Inheritance failed');
 $db->createSavepoint('bad_mode');try{$db->executeStatement("UPDATE products SET pricing_mode='invalid'");throw new RuntimeException('Invalid mode accepted');}catch(Doctrine\DBAL\Exception\DriverException){$db->rollbackSavepoint('bad_mode');}
}finally{$db->rollBack();}
echo "PASS actual additive PostgreSQL migration: modes include inactive variants, all IDs/SKUs/prices retained, inheritance/constraint; rolled back\n";
