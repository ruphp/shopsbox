<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261207010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Persist first store launch completion and one-time overview introduction claim'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('CREATE TABLE store_launch_state (store_id UUID PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE, completed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, overview_claimed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('First launch completion history is retained on source rollback.'); }
}
