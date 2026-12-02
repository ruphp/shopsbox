<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move trial stores to the permanent Free plan.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE stores SET plan = 'free', plan_expires_at = NULL WHERE plan = 'trial'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Former trial expiry dates cannot be restored automatically.');
    }
}
