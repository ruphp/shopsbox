<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Protect checkout retries per store without changing existing order snapshots.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_orders ADD checkout_key VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE customer_orders ADD checkout_fingerprint VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_orders_store_checkout ON customer_orders (store_id, checkout_key)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_customer_orders_store_checkout');
        $this->addSql('ALTER TABLE customer_orders DROP checkout_key, DROP checkout_fingerprint');
    }
}
