<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Require confirmation for new accounts and persist single-use account tickets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD email_verified BOOLEAN DEFAULT TRUE NOT NULL, ADD registration_until TIMESTAMP(0) DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN \"user\".registration_until IS '(DC2Type:datetime_immutable)'");
        $this->addSql('CREATE TABLE account_ticket (digest VARCHAR(64) PRIMARY KEY,
            account_id INT NOT NULL REFERENCES "user" (id) ON DELETE CASCADE,
            purpose VARCHAR(16) NOT NULL, address VARCHAR(180) NOT NULL, previous_address VARCHAR(180) NOT NULL,
            credential_digest VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) NOT NULL, used_at TIMESTAMP(0) DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_B09463D09B6B5FBA ON account_ticket (account_id)');
        $this->addSql("COMMENT ON COLUMN account_ticket.expires_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN account_ticket.used_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les comptes non vérifiés doivent rester protégés.');
    }
}
