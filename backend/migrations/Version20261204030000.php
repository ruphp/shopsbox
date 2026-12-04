<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261204030000 extends AbstractMigration
{
    public function getDescription(): string { return 'Transactional seller notification outbox and separate Messenger queues'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE messenger_messages (id BIGSERIAL PRIMARY KEY, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL)');
        $this->addSql('CREATE INDEX idx_messenger_queue ON messenger_messages(queue_name,available_at,delivered_at,id)');
        $this->addSql("CREATE TABLE notification_recipients (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, name VARCHAR(120) NOT NULL, email VARCHAR(180) DEFAULT NULL, disabled_events JSONB NOT NULL DEFAULT '[]', created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(store_id,id))");
        $this->addSql("CREATE TABLE notification_connections (id UUID PRIMARY KEY, store_id UUID NOT NULL, recipient_id UUID NOT NULL, channel VARCHAR(16) NOT NULL, token_hash VARCHAR(64) NOT NULL UNIQUE, candidate_id VARCHAR(180) DEFAULT NULL, candidate_name VARCHAR(120) DEFAULT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, consumed BOOLEAN NOT NULL DEFAULT FALSE, FOREIGN KEY(store_id,recipient_id) REFERENCES notification_recipients(store_id,id) ON DELETE CASCADE)");
        $this->addSql("CREATE TABLE notification_events (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, event_key VARCHAR(180) NOT NULL, kind VARCHAR(40) NOT NULL, order_id UUID DEFAULT NULL REFERENCES customer_orders(id) ON DELETE CASCADE, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(store_id,event_key))");
        $this->addSql("CREATE TABLE notification_deliveries (event_id UUID NOT NULL REFERENCES notification_events(id) ON DELETE CASCADE, recipient_id UUID NOT NULL REFERENCES notification_recipients(id) ON DELETE CASCADE, channel VARCHAR(16) NOT NULL, state VARCHAR(20) NOT NULL DEFAULT 'pending', error_code VARCHAR(40) DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(event_id,recipient_id,channel))");
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Keep queue/outbox and delivery evidence on rollback.'); }
}
