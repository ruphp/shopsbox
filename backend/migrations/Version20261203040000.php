<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203040000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store-private reusable section library'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_section_library (id UUID NOT NULL PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE, name VARCHAR(80) NOT NULL, section JSONB NOT NULL, revision UUID NOT NULL, created_at TIMESTAMP WITH TIME ZONE NOT NULL, updated_at TIMESTAMP WITH TIME ZONE NOT NULL)');
        $this->addSql('CREATE INDEX idx_section_library_store_updated ON store_section_library (store_id,updated_at DESC,id DESC)');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE store_section_library'); }
}
