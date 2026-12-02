<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store manual delivery settings per store and immutable delivery quotes on orders.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE store_delivery_settings (store_id UUID NOT NULL, configuration JSON NOT NULL, PRIMARY KEY (store_id))');
        $this->addSql('ALTER TABLE store_delivery_settings ADD CONSTRAINT fk_store_delivery_settings_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE customer_orders ADD items_total_minor INT DEFAULT NULL, ADD delivery_method VARCHAR(32) DEFAULT NULL, ADD delivery_label VARCHAR(120) DEFAULT NULL, ADD delivery_price_minor INT DEFAULT NULL, ADD delivery_address TEXT DEFAULT NULL, ADD delivery_instructions TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE store_delivery_settings');
        $this->addSql('ALTER TABLE customer_orders DROP items_total_minor, DROP delivery_method, DROP delivery_label, DROP delivery_price_minor, DROP delivery_address, DROP delivery_instructions');
    }
}
