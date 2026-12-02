<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202210000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store-owned draft and published informational pages'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_merchant_pages (store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, slug VARCHAR(64) NOT NULL, revision UUID NOT NULL, draft_title VARCHAR(180) NOT NULL, draft_body TEXT NOT NULL, published_title VARCHAR(180) DEFAULT NULL, published_body TEXT DEFAULT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(store_id,slug))');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE store_merchant_pages'); }
}
