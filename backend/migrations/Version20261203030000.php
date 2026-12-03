<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203030000 extends AbstractMigration
{
    public function getDescription(): string { return 'Independent draft and published layouts for informational pages'; }
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE store_merchant_pages ADD draft_layout JSONB NOT NULL DEFAULT '{\"version\":1,\"sections\":[]}'::jsonb, ADD published_layout JSONB DEFAULT NULL");
    }
    public function down(Schema $schema): void { $this->addSql('ALTER TABLE store_merchant_pages DROP draft_layout, DROP published_layout'); }
}
