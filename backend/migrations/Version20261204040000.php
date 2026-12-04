<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261204040000 extends AbstractMigration
{
    public function getDescription(): string { return 'Bounded background imports, exports and scoped CommerceML connection'; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE commerce_jobs (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, kind VARCHAR(24) NOT NULL, source VARCHAR(16) NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'pending', total INT NOT NULL DEFAULT 0, processed INT NOT NULL DEFAULT 0, errors INT NOT NULL DEFAULT 0, checkpoint INT NOT NULL DEFAULT 0, input_format VARCHAR(16) NOT NULL, input_text TEXT NOT NULL DEFAULT '', output_text TEXT NOT NULL DEFAULT '', created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, actor VARCHAR(180) NOT NULL, error_message VARCHAR(500) DEFAULT NULL, UNIQUE(store_id,id))");
        $this->addSql("CREATE UNIQUE INDEX uniq_commerce_store_active_job ON commerce_jobs(store_id) WHERE status IN ('pending','running','waiting')");
        $this->addSql('CREATE INDEX idx_commerce_jobs_recent ON commerce_jobs(store_id,created_at DESC)');
        $this->addSql("CREATE TABLE commerce_job_rows (job_id UUID NOT NULL REFERENCES commerce_jobs(id) ON DELETE CASCADE, position INT NOT NULL, payload JSONB NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'pending', error_message VARCHAR(500) DEFAULT NULL, PRIMARY KEY(job_id,position))");
        $this->addSql("CREATE TABLE one_c_connections (store_id UUID PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE, password_hash VARCHAR(255) NOT NULL, credential_version UUID NOT NULL, warehouse_id UUID NOT NULL, enabled BOOLEAN NOT NULL DEFAULT FALSE, stock_source VARCHAR(16) NOT NULL DEFAULT 'manual' CHECK(stock_source IN ('manual','one_c')), price_type_id VARCHAR(160) NOT NULL DEFAULT '', last_full_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_update_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_error VARCHAR(500) DEFAULT NULL, FOREIGN KEY(store_id,warehouse_id) REFERENCES stock_warehouses(store_id,id))");
        $this->addSql("CREATE TABLE one_c_uploads (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, session_key VARCHAR(64) NOT NULL, filename VARCHAR(100) NOT NULL, data BYTEA NOT NULL DEFAULT ''::bytea, job_id UUID DEFAULT NULL REFERENCES commerce_jobs(id), created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(store_id,session_key,filename))");
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Retain jobs and integration audit on code rollback.'); }
}
