<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial ElecTracker : compteur, achat, releve, parametres (+ ligne singleton).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL 8 requis.');

        $this->addSql(<<<'SQL'
CREATE TABLE compteur (
  id VARCHAR(64) NOT NULL,
  nom VARCHAR(120) NOT NULL,
  mode ENUM('prepaye', 'postpaye') NOT NULL DEFAULT 'prepaye',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE achat (
  id VARCHAR(64) NOT NULL,
  compteur_id VARCHAR(64) NOT NULL,
  date DATETIME(3) NOT NULL,
  montant_ar DOUBLE NOT NULL,
  credit_kwh DOUBLE NOT NULL,
  prix_unitaire_ar_per_kwh DOUBLE NOT NULL,
  PRIMARY KEY (id),
  KEY idx_achat_compteur_date (compteur_id, date),
  CONSTRAINT fk_achat_compteur FOREIGN KEY (compteur_id)
    REFERENCES compteur (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE releve (
  id VARCHAR(64) NOT NULL,
  compteur_id VARCHAR(64) NOT NULL,
  date DATETIME(3) NOT NULL,
  credit_restant_kwh DOUBLE NOT NULL,
  from_achat TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_releve_compteur_date (compteur_id, date),
  CONSTRAINT fk_releve_compteur FOREIGN KEY (compteur_id)
    REFERENCES compteur (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE parametres (
  id INT NOT NULL,
  budget_mensuel_ar DOUBLE NULL,
  objectif_kwh_mois DOUBLE NULL,
  unite_affichage ENUM('ar', 'kar') NOT NULL DEFAULT 'ar',
  arrondi_montant ENUM('entier', 'decimales') NOT NULL DEFAULT 'entier',
  periode_graphiques ENUM('7', '30', '90', 'tout') NOT NULL DEFAULT '30',
  evenements_par_mois JSON NULL,
  compteur_actif_id VARCHAR(64) NULL,
  mode_principal ENUM('prepaye', 'postpaye') NOT NULL DEFAULT 'prepaye',
  PRIMARY KEY (id),
  CONSTRAINT fk_parametres_compteur FOREIGN KEY (compteur_actif_id)
    REFERENCES compteur (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql('INSERT INTO parametres (id) VALUES (1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE parametres');
        $this->addSql('DROP TABLE releve');
        $this->addSql('DROP TABLE achat');
        $this->addSql('DROP TABLE compteur');
    }
}
