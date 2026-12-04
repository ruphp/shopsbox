<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Optional inventory, warehouses, suppliers, immutable movements and order reservations'; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE stock_warehouses (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, name VARCHAR(120) NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, UNIQUE(store_id,id), UNIQUE(store_id,name))");
        $this->addSql("CREATE TABLE stock_suppliers (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, name VARCHAR(160) NOT NULL, contact VARCHAR(250) NOT NULL DEFAULT '', active BOOLEAN NOT NULL DEFAULT TRUE, UNIQUE(store_id,id), UNIQUE(store_id,name))");
        $this->addSql("CREATE TABLE stock_items (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, product_id UUID NOT NULL REFERENCES products(id) ON DELETE CASCADE, variant_key VARCHAR(36) NOT NULL DEFAULT '', tracked BOOLEAN NOT NULL DEFAULT FALSE, external_id VARCHAR(160) DEFAULT NULL, UNIQUE(store_id,id), UNIQUE(store_id,product_id,variant_key), UNIQUE(store_id,external_id))");
        $this->addSql("CREATE TABLE stock_balances (store_id UUID NOT NULL, item_id UUID NOT NULL, warehouse_id UUID NOT NULL, on_hand INT NOT NULL DEFAULT 0 CHECK(on_hand BETWEEN 0 AND 100000000), reserved INT NOT NULL DEFAULT 0 CHECK(reserved >= 0 AND reserved <= on_hand), PRIMARY KEY(item_id,warehouse_id), FOREIGN KEY(store_id,item_id) REFERENCES stock_items(store_id,id) ON DELETE CASCADE, FOREIGN KEY(store_id,warehouse_id) REFERENCES stock_warehouses(store_id,id))");
        $this->addSql("CREATE TABLE stock_documents (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, request_key UUID NOT NULL, kind VARCHAR(24) NOT NULL, reason VARCHAR(500) NOT NULL, supplier_id UUID DEFAULT NULL, purchase_cost_minor INT DEFAULT NULL CHECK(purchase_cost_minor >= 0), created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, actor VARCHAR(180) NOT NULL, fingerprint VARCHAR(64) NOT NULL, UNIQUE(store_id,id), UNIQUE(store_id,request_key), FOREIGN KEY(store_id,supplier_id) REFERENCES stock_suppliers(store_id,id))");
        $this->addSql("CREATE TABLE stock_movements (id BIGSERIAL PRIMARY KEY, store_id UUID NOT NULL, item_id UUID NOT NULL, warehouse_id UUID NOT NULL, document_id UUID DEFAULT NULL, order_id UUID DEFAULT NULL REFERENCES customer_orders(id) ON DELETE SET NULL, kind VARCHAR(24) NOT NULL, quantity_delta INT NOT NULL DEFAULT 0, reserved_delta INT NOT NULL DEFAULT 0, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(store_id,item_id) REFERENCES stock_items(store_id,id), FOREIGN KEY(store_id,warehouse_id) REFERENCES stock_warehouses(store_id,id), FOREIGN KEY(store_id,document_id) REFERENCES stock_documents(store_id,id))");
        $this->addSql('CREATE INDEX idx_stock_movements_store ON stock_movements(store_id,id DESC)');
        $this->addSql("CREATE TABLE stock_reservations (store_id UUID NOT NULL, order_id UUID NOT NULL REFERENCES customer_orders(id) ON DELETE CASCADE, item_id UUID NOT NULL, warehouse_id UUID NOT NULL, quantity INT NOT NULL CHECK(quantity > 0), state VARCHAR(16) NOT NULL DEFAULT 'reserved' CHECK(state IN ('reserved','released','consumed')), PRIMARY KEY(order_id,item_id,warehouse_id), FOREIGN KEY(store_id,item_id) REFERENCES stock_items(store_id,id), FOREIGN KEY(store_id,warehouse_id) REFERENCES stock_warehouses(store_id,id))");
    }
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Stock history must not be deleted during code rollback.');
    }
}
