<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute utilisateur.doit_changer_mot_de_passe (réinitialisation par l\'administrateur)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD doit_changer_mot_de_passe TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP doit_changer_mot_de_passe');
    }
}
