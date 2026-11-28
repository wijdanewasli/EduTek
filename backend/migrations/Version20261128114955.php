<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128114955 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE chapitre (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(200) NOT NULL, description LONGTEXT DEFAULT NULL, ordre INT NOT NULL, cours_id INT NOT NULL, INDEX IDX_8C62B0257ECF78B0 (cours_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE cours (id INT AUTO_INCREMENT NOT NULL, intitule VARCHAR(200) NOT NULL, description LONGTEXT DEFAULT NULL, date_creation DATETIME NOT NULL, publie TINYINT NOT NULL, archive TINYINT NOT NULL, matiere_id INT NOT NULL, enseignant_id INT NOT NULL, classe_id INT NOT NULL, INDEX IDX_FDCA8C9CF46CD258 (matiere_id), INDEX IDX_FDCA8C9CE455FCC0 (enseignant_id), INDEX IDX_FDCA8C9C8F5EA509 (classe_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE devoir (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(200) NOT NULL, consigne LONGTEXT NOT NULL, date_creation DATETIME NOT NULL, date_limite DATETIME NOT NULL, bareme DOUBLE PRECISION NOT NULL, publie TINYINT NOT NULL, cours_id INT NOT NULL, INDEX IDX_749EA7717ECF78B0 (cours_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE matiere (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(20) NOT NULL, intitule VARCHAR(150) NOT NULL, coefficient DOUBLE PRECISION NOT NULL, volume_horaire INT NOT NULL, semestre INT NOT NULL, filiere_id INT NOT NULL, UNIQUE INDEX UNIQ_9014574A77153098 (code), INDEX IDX_9014574A180AA129 (filiere_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ressource (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(200) NOT NULL, type VARCHAR(255) NOT NULL, url VARCHAR(500) DEFAULT NULL, fichier VARCHAR(255) DEFAULT NULL, date_ajout DATETIME NOT NULL, chapitre_id INT NOT NULL, INDEX IDX_939F45441FBEEF7B (chapitre_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE soumission_devoir (id INT AUTO_INCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, date_depot DATETIME NOT NULL, en_retard TINYINT NOT NULL, note DOUBLE PRECISION DEFAULT NULL, commentaire_enseignant LONGTEXT DEFAULT NULL, devoir_id INT NOT NULL, etudiant_id INT NOT NULL, UNIQUE INDEX uniq_devoir_etudiant (devoir_id, etudiant_id), INDEX IDX_816CEE28C583534E (devoir_id), INDEX IDX_816CEE28DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE chapitre ADD CONSTRAINT FK_8C62B0257ECF78B0 FOREIGN KEY (cours_id) REFERENCES cours (id)');
        $this->addSql('ALTER TABLE cours ADD CONSTRAINT FK_FDCA8C9CF46CD258 FOREIGN KEY (matiere_id) REFERENCES matiere (id)');
        $this->addSql('ALTER TABLE cours ADD CONSTRAINT FK_FDCA8C9CE455FCC0 FOREIGN KEY (enseignant_id) REFERENCES enseignant (id)');
        $this->addSql('ALTER TABLE cours ADD CONSTRAINT FK_FDCA8C9C8F5EA509 FOREIGN KEY (classe_id) REFERENCES classe (id)');
        $this->addSql('ALTER TABLE devoir ADD CONSTRAINT FK_749EA7717ECF78B0 FOREIGN KEY (cours_id) REFERENCES cours (id)');
        $this->addSql('ALTER TABLE matiere ADD CONSTRAINT FK_9014574A180AA129 FOREIGN KEY (filiere_id) REFERENCES filiere (id)');
        $this->addSql('ALTER TABLE ressource ADD CONSTRAINT FK_939F45441FBEEF7B FOREIGN KEY (chapitre_id) REFERENCES chapitre (id)');
        $this->addSql('ALTER TABLE soumission_devoir ADD CONSTRAINT FK_816CEE28C583534E FOREIGN KEY (devoir_id) REFERENCES devoir (id)');
        $this->addSql('ALTER TABLE soumission_devoir ADD CONSTRAINT FK_816CEE28DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE chapitre DROP FOREIGN KEY FK_8C62B0257ECF78B0');
        $this->addSql('ALTER TABLE cours DROP FOREIGN KEY FK_FDCA8C9CF46CD258');
        $this->addSql('ALTER TABLE cours DROP FOREIGN KEY FK_FDCA8C9CE455FCC0');
        $this->addSql('ALTER TABLE cours DROP FOREIGN KEY FK_FDCA8C9C8F5EA509');
        $this->addSql('ALTER TABLE devoir DROP FOREIGN KEY FK_749EA7717ECF78B0');
        $this->addSql('ALTER TABLE matiere DROP FOREIGN KEY FK_9014574A180AA129');
        $this->addSql('ALTER TABLE ressource DROP FOREIGN KEY FK_939F45441FBEEF7B');
        $this->addSql('ALTER TABLE soumission_devoir DROP FOREIGN KEY FK_816CEE28C583534E');
        $this->addSql('ALTER TABLE soumission_devoir DROP FOREIGN KEY FK_816CEE28DDEAB1A3');
        $this->addSql('DROP TABLE chapitre');
        $this->addSql('DROP TABLE cours');
        $this->addSql('DROP TABLE devoir');
        $this->addSql('DROP TABLE matiere');
        $this->addSql('DROP TABLE ressource');
        $this->addSql('DROP TABLE soumission_devoir');
    }
}
