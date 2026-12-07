<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261207040000 extends AbstractMigration
{
    public function getDescription(): string { return 'One durable generation cooldown row per store, without modifying catalog data'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('CREATE TABLE store_variant_generation_state (store_id UUID PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE, last_run_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL)');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE store_variant_generation_state'); }
}
