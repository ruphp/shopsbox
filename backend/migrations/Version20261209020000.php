<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261209020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Optional product merchandising without changing payable prices or inventory'; }
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('ALTER TABLE products ADD merchandising JSON DEFAULT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM products WHERE merchandising IS NOT NULL LIMIT 1'), 'Retain product merchandising.');
        $this->addSql('ALTER TABLE products DROP merchandising');
    }
}
