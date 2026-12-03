<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203050000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store-private flat media folders; existing file URLs remain unchanged'; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE store_media_folders (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE, media_type VARCHAR(16) NOT NULL CHECK (media_type IN ('image','video','document')), name VARCHAR(48) NOT NULL, revision UUID NOT NULL, UNIQUE (store_id,id), UNIQUE (store_id,media_type,name))");
        $this->addSql('ALTER TABLE media_files ADD folder_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE media_files ADD CONSTRAINT fk_media_folder_store FOREIGN KEY (store_id,folder_id) REFERENCES store_media_folders(store_id,id) ON DELETE NO ACTION DEFERRABLE INITIALLY DEFERRED');
        $this->addSql('CREATE INDEX idx_media_files_folder ON media_files (store_id,folder_id)');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE media_files DROP CONSTRAINT fk_media_folder_store');
        $this->addSql('ALTER TABLE media_files DROP folder_id');
        $this->addSql('DROP TABLE store_media_folders');
    }
}
