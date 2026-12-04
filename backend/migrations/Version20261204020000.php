<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261204020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Store-isolated buyer email login, seller checkout policy and saved delivery data'; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE buyer_settings (store_id UUID PRIMARY KEY REFERENCES stores(id) ON DELETE CASCADE, account_enabled BOOLEAN NOT NULL DEFAULT FALSE, guest_allowed BOOLEAN NOT NULL DEFAULT TRUE, CHECK(account_enabled OR guest_allowed))');
        $this->addSql("CREATE TABLE store_buyers (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, email VARCHAR(180) NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', address VARCHAR(1000) NOT NULL DEFAULT '', created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(store_id,id), UNIQUE(store_id,email))");
        $this->addSql('CREATE TABLE buyer_login_codes (id UUID PRIMARY KEY, store_id UUID NOT NULL REFERENCES stores(id) ON DELETE CASCADE, email VARCHAR(180) NOT NULL, code_hash VARCHAR(64) NOT NULL, attempts INT NOT NULL DEFAULT 0, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, consumed BOOLEAN NOT NULL DEFAULT FALSE, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->addSql('CREATE INDEX idx_buyer_login_rate ON buyer_login_codes(store_id,email,created_at)');
        $this->addSql('CREATE TABLE buyer_login_limits (bucket VARCHAR(64) PRIMARY KEY, count INT NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL)');
        $this->addSql('CREATE TABLE buyer_order_links (order_id UUID PRIMARY KEY REFERENCES customer_orders(id) ON DELETE CASCADE, store_id UUID NOT NULL, buyer_id UUID NOT NULL, FOREIGN KEY(store_id,buyer_id) REFERENCES store_buyers(store_id,id) ON DELETE CASCADE)');
        $this->addSql('CREATE INDEX idx_buyer_order_history ON buyer_order_links(store_id,buyer_id)');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Buyer data is retained on code rollback.'); }
}
