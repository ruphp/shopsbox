<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208040000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store coupons, atomic redemption history and immutable order discount snapshots'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql("CREATE TABLE store_coupons(id UUID PRIMARY KEY,store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE,code VARCHAR(40) NOT NULL,kind VARCHAR(12) NOT NULL,value INT NOT NULL,minimum_minor INT NOT NULL DEFAULT 0,enabled BOOLEAN NOT NULL DEFAULT TRUE,starts_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,ends_at TIMESTAMP(0) WITHOUT TIME ZONE NULL,max_orders INT NULL,used_count INT NOT NULL DEFAULT 0,revision UUID NOT NULL,created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(store_id,code),CHECK(kind IN ('percent','fixed')),CHECK(value>0 AND (kind<>'percent' OR value<=10000)),CHECK(minimum_minor>=0),CHECK(used_count>=0),CHECK(max_orders IS NULL OR max_orders>0),CHECK(ends_at IS NULL OR starts_at IS NULL OR ends_at>starts_at))");
        $this->addSql('CREATE INDEX idx_coupon_store_date ON store_coupons(store_id,created_at DESC,id)');
        $this->addSql('ALTER TABLE customer_orders ADD discount_minor INT NOT NULL DEFAULT 0, ADD discount_snapshot JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE customer_orders ADD CONSTRAINT order_discount_nonnegative CHECK(discount_minor>=0)');
        $this->addSql('CREATE TABLE coupon_redemptions(order_id UUID PRIMARY KEY REFERENCES customer_orders(id) ON DELETE CASCADE,coupon_id UUID NOT NULL REFERENCES store_coupons(id),store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE,discount_minor INT NOT NULL CHECK(discount_minor>=0),created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->addSql('CREATE INDEX idx_coupon_redemptions_coupon ON coupon_redemptions(coupon_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM store_coupons LIMIT 1') || (bool)$this->connection->fetchOne('SELECT 1 FROM customer_orders WHERE discount_minor<>0 OR discount_snapshot IS NOT NULL LIMIT 1'),'Retain coupon and order discount history.');
        $this->addSql('DROP TABLE coupon_redemptions');
        $this->addSql('ALTER TABLE customer_orders DROP CONSTRAINT order_discount_nonnegative, DROP discount_minor, DROP discount_snapshot');
        $this->addSql('DROP TABLE store_coupons');
    }
}
