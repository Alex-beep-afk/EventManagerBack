<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261219214830 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE commande (id INT AUTO_INCREMENT NOT NULL, canal VARCHAR(20) NOT NULL, date_commande DATE NOT NULL, statut VARCHAR(20) NOT NULL, client_nom VARCHAR(255) NOT NULL, article VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, adresse VARCHAR(500) NOT NULL, telephone VARCHAR(30) NOT NULL, email VARCHAR(180) DEFAULT NULL, montant NUMERIC(10, 2) DEFAULT NULL, date_envoi DATE DEFAULT NULL, numero_suivi VARCHAR(100) DEFAULT NULL, deadline DATE DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, evenement_id INT DEFAULT NULL, INDEX idx_commande_deadline (deadline), INDEX idx_commande_date_commande (date_commande), INDEX IDX_6EEAA67DFD02F13 (evenement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE evenement (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, date_debut DATE NOT NULL, date_fin DATE NOT NULL, heure_debut TIME DEFAULT NULL, heure_fin TIME DEFAULT NULL, organisateur_nom VARCHAR(255) NOT NULL, organisateur_contact VARCHAR(255) DEFAULT NULL, lieu VARCHAR(255) NOT NULL, ville VARCHAR(255) NOT NULL, prix NUMERIC(10, 2) NOT NULL, cout_repas NUMERIC(10, 2) NOT NULL, cout_deplacement NUMERIC(10, 2) NOT NULL, cout_hebergement NUMERIC(10, 2) NOT NULL, paiement_cb NUMERIC(10, 2) NOT NULL, paiement_especes NUMERIC(10, 2) NOT NULL, chiffre_affaires NUMERIC(10, 2) NOT NULL, statut VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_evenement_date_debut (date_debut), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE commande ADD CONSTRAINT FK_6EEAA67DFD02F13 FOREIGN KEY (evenement_id) REFERENCES evenement (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67DFD02F13');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE commande');
        $this->addSql('DROP TABLE evenement');
    }
}
