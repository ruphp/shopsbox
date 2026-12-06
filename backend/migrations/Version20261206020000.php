<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261206020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Product article independent of optional variants'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('ALTER TABLE products ADD sku VARCHAR(120) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_products_store_sku ON products(store_id,sku)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Product articles are retained on source rollback.'); }
}
