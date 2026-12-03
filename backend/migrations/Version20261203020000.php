<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Private store appearance revision history'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_appearance_revisions (id UUID NOT NULL PRIMARY KEY,store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE,tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,theme JSONB NOT NULL,action VARCHAR(16) NOT NULL,created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL)');
        $this->addSql('CREATE INDEX idx_appearance_revision_store_date ON store_appearance_revisions (store_id,created_at DESC,id DESC)');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE store_appearance_revisions'); }
}
