<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260719181728 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add flashcards, flashcard_generations and flashcard_review_logs tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE flashcard_generations (status VARCHAR(255) NOT NULL, instructions TEXT DEFAULT NULL, generated_count INT NOT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, error_message TEXT DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, source_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_83EE3AC0953C1C61 ON flashcard_generations (source_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_flashcard_generation_active ON flashcard_generations (source_id) WHERE (finished_at IS NULL)');
        $this->addSql('CREATE TABLE flashcard_review_logs (rating SMALLINT NOT NULL, state_before SMALLINT NOT NULL, stability_before DOUBLE PRECISION NOT NULL, difficulty_before DOUBLE PRECISION NOT NULL, elapsed_days INT NOT NULL, scheduled_days INT NOT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, id UUID NOT NULL, flashcard_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_3B03B1C7C5D16576 ON flashcard_review_logs (flashcard_id)');
        $this->addSql('CREATE INDEX IDX_3B03B1C7D04BD439 ON flashcard_review_logs (reviewed_at)');
        $this->addSql('CREATE TABLE flashcards (front TEXT NOT NULL, back TEXT NOT NULL, approved BOOLEAN NOT NULL, due TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, stability DOUBLE PRECISION NOT NULL, difficulty DOUBLE PRECISION NOT NULL, elapsed_days INT NOT NULL, scheduled_days INT NOT NULL, reps INT NOT NULL, lapses INT NOT NULL, state INT NOT NULL, step INT NOT NULL, last_review TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, retrievability DOUBLE PRECISION DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_62A226B5DF0FA28A ON flashcards (due) WHERE (approved = true)');
        $this->addSql('ALTER TABLE flashcard_generations ADD CONSTRAINT FK_83EE3AC0953C1C61 FOREIGN KEY (source_id) REFERENCES refs (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE flashcard_review_logs ADD CONSTRAINT FK_3B03B1C7C5D16576 FOREIGN KEY (flashcard_id) REFERENCES flashcards (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE flashcards ADD CONSTRAINT FK_62A226B5BF396750 FOREIGN KEY (id) REFERENCES refs (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE flashcard_generations DROP CONSTRAINT FK_83EE3AC0953C1C61');
        $this->addSql('ALTER TABLE flashcard_review_logs DROP CONSTRAINT FK_3B03B1C7C5D16576');
        $this->addSql('ALTER TABLE flashcards DROP CONSTRAINT FK_62A226B5BF396750');
        $this->addSql('DROP INDEX uniq_flashcard_generation_active');
        $this->addSql('DROP TABLE flashcard_generations');
        $this->addSql('DROP TABLE flashcard_review_logs');
        $this->addSql('DROP TABLE flashcards');
    }
}
