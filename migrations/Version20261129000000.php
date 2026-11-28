<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Multi-utilisateur : chaque ressource appartient à un utilisateur ; l'id fourni par le client n'est
 * unique que par utilisateur (clé interne `pk`). Remplace le schéma mono-utilisateur, qui doit être vide.
 */
final class Version20261129000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Utilisateurs, sessions, et cloisonnement par utilisateur des compteurs, achats, relevés et paramètres.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');

        foreach (['compteur', 'achat', 'releve'] as $table) {
            $rows = (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));
            $this->abortIf($rows > 0, sprintf('La table %s contient des données : migration manuelle nécessaire, rien n\'a été modifié.', $table));
        }

        $this->addSql('DROP TABLE parametres');
        $this->addSql('DROP TABLE releve');
        $this->addSql('DROP TABLE achat');
        $this->addSql('DROP TABLE compteur');

        $charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $this->addSql(<<<SQL
CREATE TABLE app_user (
  id INT AUTO_INCREMENT NOT NULL,
  google_sub VARCHAR(64) NOT NULL,
  email VARCHAR(255) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_user_google_sub (google_sub),
  UNIQUE KEY uniq_user_email (email)
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE app_session (
  token_hash VARCHAR(64) NOT NULL,
  user_id INT NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  PRIMARY KEY (token_hash),
  KEY idx_session_user (user_id),
  KEY idx_session_expires (expires_at),
  CONSTRAINT fk_session_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE compteur (
  pk INT AUTO_INCREMENT NOT NULL,
  user_id INT NOT NULL,
  id VARCHAR(64) NOT NULL,
  nom VARCHAR(120) NOT NULL,
  mode ENUM('prepaye', 'postpaye') NOT NULL DEFAULT 'prepaye',
  PRIMARY KEY (pk),
  UNIQUE KEY uniq_compteur_user_id (user_id, id),
  CONSTRAINT fk_compteur_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE achat (
  pk INT AUTO_INCREMENT NOT NULL,
  user_id INT NOT NULL,
  id VARCHAR(64) NOT NULL,
  compteur_pk INT NOT NULL,
  date DATETIME(3) NOT NULL,
  montant_ar DOUBLE NOT NULL,
  credit_kwh DOUBLE NOT NULL,
  prix_unitaire_ar_per_kwh DOUBLE NOT NULL,
  PRIMARY KEY (pk),
  UNIQUE KEY uniq_achat_user_id (user_id, id),
  KEY idx_achat_compteur_date (compteur_pk, date),
  CONSTRAINT fk_achat_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE,
  CONSTRAINT fk_achat_compteur FOREIGN KEY (compteur_pk) REFERENCES compteur (pk) ON DELETE CASCADE
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE releve (
  pk INT AUTO_INCREMENT NOT NULL,
  user_id INT NOT NULL,
  id VARCHAR(64) NOT NULL,
  compteur_pk INT NOT NULL,
  date DATETIME(3) NOT NULL,
  credit_restant_kwh DOUBLE NOT NULL,
  from_achat TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (pk),
  UNIQUE KEY uniq_releve_user_id (user_id, id),
  KEY idx_releve_compteur_date (compteur_pk, date),
  CONSTRAINT fk_releve_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE,
  CONSTRAINT fk_releve_compteur FOREIGN KEY (compteur_pk) REFERENCES compteur (pk) ON DELETE CASCADE
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE parametres (
  user_id INT NOT NULL,
  budget_mensuel_ar DOUBLE NULL,
  objectif_kwh_mois DOUBLE NULL,
  unite_affichage ENUM('ar', 'kar') NOT NULL DEFAULT 'ar',
  arrondi_montant ENUM('entier', 'decimales') NOT NULL DEFAULT 'entier',
  periode_graphiques ENUM('7', '30', '90', 'tout') NOT NULL DEFAULT '30',
  evenements_par_mois JSON NULL,
  compteur_actif_pk INT NULL,
  mode_principal ENUM('prepaye', 'postpaye') NOT NULL DEFAULT 'prepaye',
  PRIMARY KEY (user_id),
  CONSTRAINT fk_parametres_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE,
  CONSTRAINT fk_parametres_compteur FOREIGN KEY (compteur_actif_pk) REFERENCES compteur (pk) ON DELETE SET NULL
) $charset
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Le passage au multi-utilisateur n\'est pas réversible.');
    }
}
