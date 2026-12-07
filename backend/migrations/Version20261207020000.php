<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give product variants independent final prices without changing existing payable amounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('ALTER TABLE product_variants ADD price NUMERIC(12, 2) DEFAULT NULL');
        $this->addSql('UPDATE product_variants v SET price = GREATEST(0, p.price + COALESCE(v.price_adjustment, 0)) FROM products p WHERE p.id = v.product_id');
        $this->addSql('ALTER TABLE product_variants ALTER price SET NOT NULL');
        $this->addSql('ALTER TABLE product_variants ADD CONSTRAINT chk_product_variant_price_nonnegative CHECK (price >= 0)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Independent variant prices are retained. Reconcile legacy adjustments before an old-source rollback.');
    }
}
