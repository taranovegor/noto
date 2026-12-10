<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210164643 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace task statuses with a completion time';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tasks ADD completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("UPDATE tasks SET completed_at = updated_at WHERE status = 'done'");
        $this->addSql('ALTER TABLE tasks DROP status');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE tasks ADD status VARCHAR(20) DEFAULT 'backlog' NOT NULL");
        $this->addSql("UPDATE tasks SET status = 'done' WHERE completed_at IS NOT NULL");
        $this->addSql('ALTER TABLE tasks ALTER status DROP DEFAULT');
        $this->addSql('ALTER TABLE tasks DROP completed_at');
    }
}
