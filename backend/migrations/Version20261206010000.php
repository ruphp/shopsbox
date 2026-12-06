<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261206010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Optional product weight, independent of shipping packaging'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('ALTER TABLE products ADD weight_value NUMERIC(12,3) DEFAULT NULL, ADD weight_unit VARCHAR(2) NOT NULL DEFAULT \'g\'');
        $this->addSql("ALTER TABLE products ADD CONSTRAINT chk_product_weight CHECK (weight_unit IN ('g','kg') AND (weight_value IS NULL OR weight_value>0))");
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Product weight data is retained on source rollback.'); }
}
