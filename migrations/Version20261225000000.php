<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Compteur : rattachement facultatif d'un divisionnaire à son compteur principal. */
final class Version20261225000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Colonne parent_pk (nullable) sur compteur.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $this->addSql('ALTER TABLE compteur ADD parent_pk INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_4D021BD579C57EF9 ON compteur (parent_pk)');
        $this->addSql('ALTER TABLE compteur ADD CONSTRAINT FK_4D021BD579C57EF9 FOREIGN KEY (parent_pk) REFERENCES compteur (pk) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE compteur DROP FOREIGN KEY FK_4D021BD579C57EF9');
        $this->addSql('DROP INDEX IDX_4D021BD579C57EF9 ON compteur');
        $this->addSql('ALTER TABLE compteur DROP parent_pk');
    }
}
