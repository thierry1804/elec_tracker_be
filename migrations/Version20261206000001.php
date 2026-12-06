<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Paramètres : adresse et fenêtre d'envoi JIRAMA (facultatives). */
final class Version20261206000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Colonnes jirama_url, jirama_jour_debut, jirama_jour_fin (nullables) sur parametres.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $this->addSql('ALTER TABLE parametres ADD jirama_url VARCHAR(255) DEFAULT NULL, ADD jirama_jour_debut SMALLINT DEFAULT NULL, ADD jirama_jour_fin SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE parametres DROP COLUMN jirama_url, DROP COLUMN jirama_jour_debut, DROP COLUMN jirama_jour_fin');
    }
}
