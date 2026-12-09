<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208030000 extends AbstractMigration
{
    public function getDescription(): string { return 'Bounded, hashed storefront inquiry request limits'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('CREATE TABLE store_inquiry_limits (store_id UUID NOT NULL REFERENCES stores(id),bucket CHAR(64) NOT NULL,hits INT NOT NULL,expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,PRIMARY KEY(store_id,bucket))');
        $this->addSql('CREATE INDEX idx_inquiry_limits_expiry ON store_inquiry_limits(store_id,expires_at)');
    }
    public function down(Schema $schema): void { $this->addSql('DROP TABLE store_inquiry_limits'); }
}
