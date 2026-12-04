<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261204050000 extends AbstractMigration
{
    public function getDescription(): string { return 'Cumulative CommerceML upload budget and retention indexes'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE one_c_uploads ADD received_bytes INT NOT NULL DEFAULT 0');
        $this->addSql('UPDATE one_c_uploads SET received_bytes=octet_length(data)');
        $this->addSql('CREATE INDEX idx_one_c_upload_quota ON one_c_uploads(store_id,created_at)');
        $this->addSql('CREATE INDEX idx_notification_connections_store ON notification_connections(store_id,recipient_id,expires_at)');
        $this->addSql('CREATE INDEX idx_notification_events_retention ON notification_events(created_at)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Additive hardening is retained on rollback.'); }
}
