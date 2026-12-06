<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Relevé : date à laquelle il a été envoyé à la JIRAMA (facultative). */
final class Version20261206000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Colonne sent_to_jirama_at (nullable) sur releve.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $this->addSql('ALTER TABLE releve ADD sent_to_jirama_at DATETIME(3) NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE releve DROP COLUMN sent_to_jirama_at');
    }
}
