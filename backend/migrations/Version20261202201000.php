<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202201000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index expiry for private checkout shipping offer retention';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_shipping_offers_expires ON store_shipping_offers (expires_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_shipping_offers_expires');
    }
}
