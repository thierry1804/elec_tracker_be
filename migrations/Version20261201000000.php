<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Monétisation : plan par compte, rôle admin et demandes de paiement validées à la main. */
final class Version20261201000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Colonnes plan, plan_until, is_admin sur app_user (comptes existants conservés en premium) et table payment_request.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $this->addSql("ALTER TABLE app_user ADD plan VARCHAR(16) NOT NULL DEFAULT 'free', ADD plan_until DATETIME(3) NULL, ADD is_admin TINYINT(1) NOT NULL DEFAULT 0");
        // Les comptes déjà ouverts gardent tout ce dont ils disposent aujourd'hui : aucune régression pour eux.
        $this->addSql("UPDATE app_user SET plan = 'premium', plan_until = NULL");

        $this->addSql(<<<SQL
CREATE TABLE payment_request (
  id INT AUTO_INCREMENT NOT NULL,
  user_id INT NOT NULL,
  months INT NOT NULL,
  amount_ar INT NOT NULL,
  method VARCHAR(20) NOT NULL,
  reference VARCHAR(64) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  created_at DATETIME(3) NOT NULL,
  decided_at DATETIME(3) NULL,
  decided_by VARCHAR(255) NULL,
  note VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_payment_status (status, created_at),
  CONSTRAINT fk_payment_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
) $charset
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE payment_request');
        $this->addSql('ALTER TABLE app_user DROP COLUMN plan, DROP COLUMN plan_until, DROP COLUMN is_admin');
    }
}
