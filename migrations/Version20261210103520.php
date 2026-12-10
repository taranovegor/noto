<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210103520 extends AbstractMigration
{
    private const array TABLES = ['tasks', 'notes', 'memos', 'notebooks', 'projects'];

    public function getDescription(): string
    {
        return 'Add version numbers to entities with long text';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD version INT DEFAULT 1 NOT NULL', $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('ALTER TABLE %s DROP version', $table));
        }
    }
}
