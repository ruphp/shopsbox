<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store-isolated storefront inquiries and submission receipts'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql("CREATE TABLE store_inquiries (
            id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id),
            receipt VARCHAR(64) NOT NULL, actor_hash CHAR(64) NOT NULL, payload_hash CHAR(64) NOT NULL,
            form_ref VARCHAR(140) NOT NULL, kind VARCHAR(20) NOT NULL, title VARCHAR(120) NOT NULL,
            customer_name VARCHAR(120) NOT NULL, contact VARCHAR(180) NOT NULL,
            message TEXT NOT NULL, preferred_time VARCHAR(120) NOT NULL, source_path VARCHAR(500) NOT NULL,
            consent_snapshot JSONB NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'new',
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT inquiry_kind CHECK (kind IN ('inquiry','question','callback')),
            CONSTRAINT inquiry_status CHECK (status IN ('new','processing','closed')),
            CONSTRAINT inquiry_receipt UNIQUE(store_id,actor_hash,receipt))");
        $this->addSql('CREATE INDEX idx_inquiry_store_date ON store_inquiries(store_id,created_at DESC,id)');
        $this->addSql('CREATE INDEX idx_inquiry_actor_date ON store_inquiries(store_id,actor_hash,created_at)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM store_inquiries LIMIT 1'), 'Retain inquiry and consent history.');
        $this->addSql('DROP TABLE store_inquiries');
    }
}
