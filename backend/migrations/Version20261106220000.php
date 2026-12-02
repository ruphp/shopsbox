<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261106220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Install role definitions required for registration and platform administration without demo fixtures.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO roles (id, code, name, scope, permissions, created_at) VALUES
                ('33333333-0001-4333-8333-333333333333', 'platform_admin', 'Platform Admin', 'platform',
                    '["platform.tenants.manage","platform.stores.manage","platform.ops.manage"]', NOW()),
                ('33333333-0003-4333-8333-333333333333', 'store_owner', 'Store Owner', 'store',
                    '["store.settings.manage","store.users.manage","store.products.manage","store.inventory.manage","store.orders.manage","store.customers.manage","store.storefront.manage","store.files.manage","store.backups.request","store.billing.manage","store.audit.view"]', NOW())
            ON CONFLICT (code) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Role definitions can predate this migration and be in use.');
    }
}
