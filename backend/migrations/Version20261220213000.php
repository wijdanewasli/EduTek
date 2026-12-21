<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add quiz audiences and link assignment grades to student grade records.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE quiz_classe (quiz_id VARCHAR(36) NOT NULL, classe_id INT NOT NULL, INDEX IDX_QUIZ_CLASSE_CLASSE (classe_id), PRIMARY KEY(quiz_id, classe_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE quiz_classe ADD CONSTRAINT FK_QUIZ_CLASSE_QUIZ FOREIGN KEY (quiz_id) REFERENCES quiz (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE quiz_classe ADD CONSTRAINT FK_QUIZ_CLASSE_CLASSE FOREIGN KEY (classe_id) REFERENCES classe (id) ON DELETE CASCADE');
        $this->addSql('INSERT INTO quiz_classe (quiz_id, classe_id) SELECT q.id, c.classe_id FROM quiz q INNER JOIN cours c ON c.id = q.cours_id WHERE c.classe_id IS NOT NULL');

        $this->addSql('ALTER TABLE note ADD soumission_devoir_id INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_NOTE_SOUMISSION_DEVOIR ON note (soumission_devoir_id)');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_NOTE_SOUMISSION_DEVOIR FOREIGN KEY (soumission_devoir_id) REFERENCES soumission_devoir (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_NOTE_SOUMISSION_DEVOIR');
        $this->addSql('DROP INDEX UNIQ_NOTE_SOUMISSION_DEVOIR ON note');
        $this->addSql('ALTER TABLE note DROP soumission_devoir_id');
        $this->addSql('DROP TABLE quiz_classe');
    }
}
