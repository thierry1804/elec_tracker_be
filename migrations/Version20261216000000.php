<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Compte partagé : un opérateur invité par propriétaire premium. */
final class Version20261216000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table account_member : invitation et appartenance d\'un opérateur.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL / MariaDB requis.');
        $this->addSql('CREATE TABLE account_member (
            id INT AUTO_INCREMENT NOT NULL,
            owner_id INT NOT NULL,
            member_id INT DEFAULT NULL,
            email VARCHAR(255) NOT NULL,
            status VARCHAR(16) NOT NULL,
            slot SMALLINT DEFAULT NULL,
            token_hash VARCHAR(64) DEFAULT NULL,
            expires_at DATETIME(3) NOT NULL,
            created_at DATETIME(3) NOT NULL,
            accepted_at DATETIME(3) DEFAULT NULL,
            UNIQUE INDEX uniq_account_member_owner_slot (owner_id, slot),
            UNIQUE INDEX uniq_account_member_member_slot (member_id, slot),
            INDEX IDX_ACCOUNT_MEMBER_OWNER (owner_id),
            INDEX IDX_ACCOUNT_MEMBER_MEMBER (member_id),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE account_member ADD CONSTRAINT FK_ACCOUNT_MEMBER_OWNER FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE account_member ADD CONSTRAINT FK_ACCOUNT_MEMBER_MEMBER FOREIGN KEY (member_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE account_member');
    }
}
