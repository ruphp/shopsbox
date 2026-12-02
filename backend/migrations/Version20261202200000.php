<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store-scoped checkout shipping setup and private expiring offers; order shipping snapshot';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_checkout_shipping (store_id UUID NOT NULL PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE, revision UUID NOT NULL, configuration JSON NOT NULL)');
        $this->addSql('CREATE TABLE store_shipping_offers (id VARCHAR(64) NOT NULL PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, session_hash VARCHAR(64) NOT NULL, cart_signature VARCHAR(64) NOT NULL, settings_revision UUID NOT NULL, connection_revision UUID NOT NULL, snapshot JSON NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL)');
        $this->addSql('CREATE INDEX idx_shipping_offers_store_session ON store_shipping_offers (store_id, session_hash, expires_at)');
        $this->addSql('ALTER TABLE customer_orders ADD shipping_snapshot JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_orders DROP shipping_snapshot');
        $this->addSql('DROP TABLE store_shipping_offers');
        $this->addSql('DROP TABLE store_checkout_shipping');
    }
}
