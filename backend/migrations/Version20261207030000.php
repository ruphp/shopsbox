<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Explicit simple/shared/individual product pricing; nullable variant price inherits the shared price';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql("ALTER TABLE products ADD pricing_mode VARCHAR(16) NOT NULL DEFAULT 'simple'");
        $this->addSql("UPDATE products p SET pricing_mode='individual' WHERE EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id)");
        $this->addSql("ALTER TABLE products ADD CONSTRAINT chk_product_pricing_mode CHECK (pricing_mode IN ('simple','shared','individual'))");
        $this->addSql('ALTER TABLE product_variants ALTER price DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Materialize inherited variant prices before returning to an older source version.');
    }
}
