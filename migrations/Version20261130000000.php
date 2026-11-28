<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lecture de l'index par IA : réglages par utilisateur (clé chiffrée) et journal des appels avec leur coût. */
final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables user_ai_config (clé API chiffrée, activation, modèle) et ai_call (jetons et coût par appel).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $this->addSql(<<<SQL
CREATE TABLE user_ai_config (
  user_id INT NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  key_encrypted LONGTEXT NULL,
  key_hint VARCHAR(8) NULL,
  model VARCHAR(64) NOT NULL DEFAULT 'claude-opus-5-5',
  PRIMARY KEY (user_id),
  CONSTRAINT fk_ai_config_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
) $charset
SQL);

        $this->addSql(<<<SQL
CREATE TABLE ai_call (
  id INT AUTO_INCREMENT NOT NULL,
  user_id INT NOT NULL,
  created_at DATETIME(3) NOT NULL,
  feature VARCHAR(32) NOT NULL,
  model VARCHAR(64) NOT NULL,
  input_tokens INT NOT NULL DEFAULT 0,
  output_tokens INT NOT NULL DEFAULT 0,
  cost_usd DOUBLE NOT NULL DEFAULT 0,
  status VARCHAR(8) NOT NULL,
  error_code VARCHAR(32) NULL,
  result_value DOUBLE NULL,
  duration_ms INT NOT NULL DEFAULT 0,
  message_id VARCHAR(64) NULL,
  PRIMARY KEY (id),
  KEY idx_ai_call_user_date (user_id, created_at),
  CONSTRAINT fk_ai_call_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
) $charset
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ai_call');
        $this->addSql('DROP TABLE user_ai_config');
    }
}
