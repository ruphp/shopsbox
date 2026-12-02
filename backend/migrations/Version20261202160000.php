<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store encrypted shipping credentials separately per store, provider and environment.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_shipping_connections (store_id UUID NOT NULL, provider VARCHAR(32) NOT NULL, mode VARCHAR(8) NOT NULL, revision UUID NOT NULL, encrypted_token TEXT NOT NULL, providers JSON NOT NULL, status VARCHAR(24) NOT NULL, checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, error_code VARCHAR(32) DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(store_id,provider,mode))');
        $this->addSql('ALTER TABLE store_shipping_connections ADD CONSTRAINT fk_shipping_connections_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE store_shipping_connections');
    }
}
