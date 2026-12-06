<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261206030000 extends AbstractMigration
{
    public function getDescription(): string {return 'Store-scoped numeric article allocation, shared by products and variants';}
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('CREATE TABLE product_article_counters (store_id UUID PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE,last_value BIGINT NOT NULL DEFAULT 100000 CHECK (last_value BETWEEN 100000 AND 999999999999999999))');
    }
    public function down(Schema $schema): void {$this->throwIrreversibleMigrationException('Allocated article numbers are retained on source rollback.');}
}
