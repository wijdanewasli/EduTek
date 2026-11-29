<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129185104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE annonce (id VARCHAR(36) NOT NULL, titre VARCHAR(200) NOT NULL, contenu LONGTEXT NOT NULL, date_publication DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, cible VARCHAR(255) DEFAULT \'TOUS\' NOT NULL, piece_jointe VARCHAR(255) DEFAULT NULL, auteur_id INT DEFAULT NULL, classe_id INT DEFAULT NULL, INDEX IDX_F65593E560BB6FE6 (auteur_id), INDEX IDX_F65593E58F5EA509 (classe_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE api_token (id VARCHAR(36) NOT NULL, token VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, utilisateur_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_7BA2F5EB5F37A13B (token), INDEX IDX_7BA2F5EBFB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE demande_certification (id INT AUTO_INCREMENT NOT NULL, nom_certification VARCHAR(150) NOT NULL, motivation LONGTEXT NOT NULL, statut VARCHAR(255) NOT NULL, processus VARCHAR(255) DEFAULT NULL, date_examen DATE DEFAULT NULL, salle VARCHAR(100) DEFAULT NULL, date_demande DATETIME NOT NULL, etudiant_id INT NOT NULL, INDEX IDX_DCBB3CC5DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE demande_document (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(255) NOT NULL, langue VARCHAR(255) NOT NULL, statut VARCHAR(255) NOT NULL, motif VARCHAR(255) NOT NULL, nombre_copies INT NOT NULL, reponse_scolarite LONGTEXT DEFAULT NULL, date_demande DATETIME NOT NULL, date_traitement DATETIME DEFAULT NULL, etudiant_id INT NOT NULL, INDEX IDX_9E30C3B4DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE fiche_presence (id VARCHAR(36) NOT NULL, date DATE NOT NULL, cloturee TINYINT DEFAULT 0 NOT NULL, seance_id VARCHAR(36) DEFAULT NULL, UNIQUE INDEX uq_fiche_date (seance_id, date), INDEX IDX_F69FD34E3797A94 (seance_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ligne_presence (id VARCHAR(36) NOT NULL, statut VARCHAR(255) DEFAULT \'PRESENT\' NOT NULL, motif LONGTEXT DEFAULT NULL, fiche_presence_id VARCHAR(36) DEFAULT NULL, etudiant_id INT DEFAULT NULL, UNIQUE INDEX uq_ligne_etudiant (fiche_presence_id, etudiant_id), INDEX IDX_36EDD693D05FCE7F (fiche_presence_id), INDEX IDX_36EDD693DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE message (id VARCHAR(36) NOT NULL, contenu LONGTEXT NOT NULL, horodatage DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, lu TINYINT DEFAULT 0 NOT NULL, expediteur_id INT DEFAULT NULL, destinataire_id INT DEFAULT NULL, INDEX IDX_B6BD307F10335F61 (expediteur_id), INDEX IDX_B6BD307FA4F84F6E (destinataire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE note (id VARCHAR(36) NOT NULL, score NUMERIC(5, 2) NOT NULL, coefficient NUMERIC(4, 2) DEFAULT \'1.00\' NOT NULL, semestre INT DEFAULT 1 NOT NULL, date_saisie DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, etudiant_id INT DEFAULT NULL, matiere_id INT DEFAULT NULL, annee_id INT DEFAULT NULL, INDEX IDX_CFBDFA14DDEAB1A3 (etudiant_id), INDEX IDX_CFBDFA14F46CD258 (matiere_id), INDEX IDX_CFBDFA14543EC5F0 (annee_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE question_quiz (id VARCHAR(36) NOT NULL, enonce LONGTEXT NOT NULL, type VARCHAR(255) NOT NULL, options JSON DEFAULT NULL, reponse_correcte LONGTEXT NOT NULL, points NUMERIC(4, 2) DEFAULT \'1.00\' NOT NULL, ordre INT DEFAULT 1 NOT NULL, quiz_id VARCHAR(36) DEFAULT NULL, INDEX IDX_FAFC177D853CD175 (quiz_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE quiz (id VARCHAR(36) NOT NULL, titre VARCHAR(200) NOT NULL, duree_minutes INT DEFAULT 30 NOT NULL, date_limite DATETIME DEFAULT NULL, statut VARCHAR(255) DEFAULT \'PUBLIE\' NOT NULL, cours_id INT DEFAULT NULL, INDEX IDX_A412FA927ECF78B0 (cours_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE rapport_stage (id INT AUTO_INCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, date_depot DATETIME NOT NULL, statut VARCHAR(255) NOT NULL, feedback LONGTEXT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE seance (id VARCHAR(36) NOT NULL, jour VARCHAR(255) NOT NULL, heure_debut TIME NOT NULL, heure_fin TIME NOT NULL, salle VARCHAR(50) DEFAULT NULL, classe_id INT DEFAULT NULL, matiere_id INT DEFAULT NULL, enseignant_id INT DEFAULT NULL, INDEX IDX_DF7DFD0E8F5EA509 (classe_id), INDEX IDX_DF7DFD0EF46CD258 (matiere_id), INDEX IDX_DF7DFD0EE455FCC0 (enseignant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE soutenance (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, salle VARCHAR(100) DEFAULT NULL, note_sur20 DOUBLE PRECISION DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stage (id INT AUTO_INCREMENT NOT NULL, entreprise VARCHAR(150) NOT NULL, sujet VARCHAR(255) NOT NULL, date_debut DATE NOT NULL, date_fin DATE NOT NULL, etudiant_id INT NOT NULL, enseignant_id INT NOT NULL, rapport_stage_id INT DEFAULT NULL, soutenance_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_C27C9369F6583111 (rapport_stage_id), UNIQUE INDEX UNIQ_C27C9369A59B3775 (soutenance_id), INDEX IDX_C27C9369DDEAB1A3 (etudiant_id), INDEX IDX_C27C9369E455FCC0 (enseignant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tentative_quiz (id VARCHAR(36) NOT NULL, reponses JSON DEFAULT NULL, date_debut DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, date_fin DATETIME DEFAULT NULL, note_sur20 NUMERIC(5, 2) DEFAULT NULL, quiz_id VARCHAR(36) DEFAULT NULL, etudiant_id INT DEFAULT NULL, INDEX IDX_A66F2D8853CD175 (quiz_id), INDEX IDX_A66F2D8DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE annonce ADD CONSTRAINT FK_F65593E560BB6FE6 FOREIGN KEY (auteur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE annonce ADD CONSTRAINT FK_F65593E58F5EA509 FOREIGN KEY (classe_id) REFERENCES classe (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE api_token ADD CONSTRAINT FK_7BA2F5EBFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE demande_certification ADD CONSTRAINT FK_DCBB3CC5DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id)');
        $this->addSql('ALTER TABLE demande_document ADD CONSTRAINT FK_9E30C3B4DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id)');
        $this->addSql('ALTER TABLE fiche_presence ADD CONSTRAINT FK_F69FD34E3797A94 FOREIGN KEY (seance_id) REFERENCES seance (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ligne_presence ADD CONSTRAINT FK_36EDD693D05FCE7F FOREIGN KEY (fiche_presence_id) REFERENCES fiche_presence (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ligne_presence ADD CONSTRAINT FK_36EDD693DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307F10335F61 FOREIGN KEY (expediteur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307FA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_CFBDFA14DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_CFBDFA14F46CD258 FOREIGN KEY (matiere_id) REFERENCES matiere (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_CFBDFA14543EC5F0 FOREIGN KEY (annee_id) REFERENCES annee_academique (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE question_quiz ADD CONSTRAINT FK_FAFC177D853CD175 FOREIGN KEY (quiz_id) REFERENCES quiz (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE quiz ADD CONSTRAINT FK_A412FA927ECF78B0 FOREIGN KEY (cours_id) REFERENCES cours (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE seance ADD CONSTRAINT FK_DF7DFD0E8F5EA509 FOREIGN KEY (classe_id) REFERENCES classe (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE seance ADD CONSTRAINT FK_DF7DFD0EF46CD258 FOREIGN KEY (matiere_id) REFERENCES matiere (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE seance ADD CONSTRAINT FK_DF7DFD0EE455FCC0 FOREIGN KEY (enseignant_id) REFERENCES enseignant (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE stage ADD CONSTRAINT FK_C27C9369DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id)');
        $this->addSql('ALTER TABLE stage ADD CONSTRAINT FK_C27C9369E455FCC0 FOREIGN KEY (enseignant_id) REFERENCES enseignant (id)');
        $this->addSql('ALTER TABLE stage ADD CONSTRAINT FK_C27C9369F6583111 FOREIGN KEY (rapport_stage_id) REFERENCES rapport_stage (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE stage ADD CONSTRAINT FK_C27C9369A59B3775 FOREIGN KEY (soutenance_id) REFERENCES soutenance (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE tentative_quiz ADD CONSTRAINT FK_A66F2D8853CD175 FOREIGN KEY (quiz_id) REFERENCES quiz (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tentative_quiz ADD CONSTRAINT FK_A66F2D8DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE annonce DROP FOREIGN KEY FK_F65593E560BB6FE6');
        $this->addSql('ALTER TABLE annonce DROP FOREIGN KEY FK_F65593E58F5EA509');
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_7BA2F5EBFB88E14F');
        $this->addSql('ALTER TABLE demande_certification DROP FOREIGN KEY FK_DCBB3CC5DDEAB1A3');
        $this->addSql('ALTER TABLE demande_document DROP FOREIGN KEY FK_9E30C3B4DDEAB1A3');
        $this->addSql('ALTER TABLE fiche_presence DROP FOREIGN KEY FK_F69FD34E3797A94');
        $this->addSql('ALTER TABLE ligne_presence DROP FOREIGN KEY FK_36EDD693D05FCE7F');
        $this->addSql('ALTER TABLE ligne_presence DROP FOREIGN KEY FK_36EDD693DDEAB1A3');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307F10335F61');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307FA4F84F6E');
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_CFBDFA14DDEAB1A3');
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_CFBDFA14F46CD258');
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_CFBDFA14543EC5F0');
        $this->addSql('ALTER TABLE question_quiz DROP FOREIGN KEY FK_FAFC177D853CD175');
        $this->addSql('ALTER TABLE quiz DROP FOREIGN KEY FK_A412FA927ECF78B0');
        $this->addSql('ALTER TABLE seance DROP FOREIGN KEY FK_DF7DFD0E8F5EA509');
        $this->addSql('ALTER TABLE seance DROP FOREIGN KEY FK_DF7DFD0EF46CD258');
        $this->addSql('ALTER TABLE seance DROP FOREIGN KEY FK_DF7DFD0EE455FCC0');
        $this->addSql('ALTER TABLE stage DROP FOREIGN KEY FK_C27C9369DDEAB1A3');
        $this->addSql('ALTER TABLE stage DROP FOREIGN KEY FK_C27C9369E455FCC0');
        $this->addSql('ALTER TABLE stage DROP FOREIGN KEY FK_C27C9369F6583111');
        $this->addSql('ALTER TABLE stage DROP FOREIGN KEY FK_C27C9369A59B3775');
        $this->addSql('ALTER TABLE tentative_quiz DROP FOREIGN KEY FK_A66F2D8853CD175');
        $this->addSql('ALTER TABLE tentative_quiz DROP FOREIGN KEY FK_A66F2D8DDEAB1A3');
        $this->addSql('DROP TABLE annonce');
        $this->addSql('DROP TABLE api_token');
        $this->addSql('DROP TABLE demande_certification');
        $this->addSql('DROP TABLE demande_document');
        $this->addSql('DROP TABLE fiche_presence');
        $this->addSql('DROP TABLE ligne_presence');
        $this->addSql('DROP TABLE message');
        $this->addSql('DROP TABLE note');
        $this->addSql('DROP TABLE question_quiz');
        $this->addSql('DROP TABLE quiz');
        $this->addSql('DROP TABLE rapport_stage');
        $this->addSql('DROP TABLE seance');
        $this->addSql('DROP TABLE soutenance');
        $this->addSql('DROP TABLE stage');
        $this->addSql('DROP TABLE tentative_quiz');
    }
}
