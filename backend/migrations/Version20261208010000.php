<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Root media folders for product aliases without changing existing files'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('ALTER TABLE store_media_folders ALTER COLUMN name TYPE VARCHAR(140)');
        $this->addSql('ALTER TABLE store_media_folders ADD product_id UUID DEFAULT NULL REFERENCES products(id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_media_folder_product ON store_media_folders (store_id,product_id) WHERE product_id IS NOT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM store_media_folders WHERE product_id IS NOT NULL OR char_length(name)>48 LIMIT 1'), 'Product folders must be retained.');
        $this->addSql('DROP INDEX uniq_media_folder_product');
        $this->addSql('ALTER TABLE store_media_folders DROP product_id');
        $this->addSql('ALTER TABLE store_media_folders ALTER COLUMN name TYPE VARCHAR(48)');
    }
}
