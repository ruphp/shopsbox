<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261209010000 extends AbstractMigration
{
    public function getDescription(): string {return 'Immutable selected quiz answers on store inquiries';}
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout='5s'");
        $this->addSql('ALTER TABLE store_inquiries ADD answers_snapshot JSONB DEFAULT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT 1 FROM store_inquiries WHERE answers_snapshot IS NOT NULL LIMIT 1'),'Retain quiz answer history.');
        $this->addSql('ALTER TABLE store_inquiries DROP answers_snapshot');
    }
}
