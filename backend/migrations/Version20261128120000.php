<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record owner order status transitions with the authenticated actor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE customer_order_status_changes (id UUID NOT NULL, order_id UUID NOT NULL, actor_id UUID DEFAULT NULL, actor_name VARCHAR(120) NOT NULL, from_status VARCHAR(32) NOT NULL, to_status VARCHAR(32) NOT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_order_status_changes_order ON customer_order_status_changes (order_id, created_at)');
        $this->addSql('CREATE INDEX idx_order_status_changes_actor ON customer_order_status_changes (actor_id)');
        $this->addSql('ALTER TABLE customer_order_status_changes ADD CONSTRAINT fk_order_status_changes_order FOREIGN KEY (order_id) REFERENCES customer_orders (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE customer_order_status_changes ADD CONSTRAINT fk_order_status_changes_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE customer_order_status_changes');
    }
}
