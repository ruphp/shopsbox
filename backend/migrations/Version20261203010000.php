<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add optional gallery settings to product variants'; }
    public function up(Schema $schema): void { $this->addSql("ALTER TABLE product_variants ADD gallery_settings JSONB DEFAULT '{}'::jsonb NOT NULL"); }
    public function down(Schema $schema): void { $this->addSql('ALTER TABLE product_variants DROP gallery_settings'); }
}
