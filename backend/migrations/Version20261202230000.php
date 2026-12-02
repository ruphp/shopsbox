<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace legacy trial plans with indefinite Free, preserving paid plans and trial history.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE stores SET plan = 'free', plan_expires_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE plan = 'trial'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Do not restore expired trials automatically. Use the pre-release backup for an explicitly approved recovery.');
    }
}
