<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209143000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add platform administration, agency commercial settings and access requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conciergerie ALTER code_synchro TYPE VARCHAR(40), ALTER code_synchro DROP NOT NULL');
        $this->addSql('UPDATE conciergerie SET code_synchro = NULL WHERE code_synchro IN
            (SELECT code_synchro FROM conciergerie WHERE code_synchro IS NOT NULL GROUP BY code_synchro HAVING COUNT(*) > 1)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E44DB2B8DD3761B9 ON conciergerie (code_synchro)');
        $this->addSql('ALTER TABLE conciergerie ADD plan VARCHAR(16) DEFAULT \'INTERNAL\' NOT NULL,
            ADD commercial_state VARCHAR(16) DEFAULT \'ACTIVE\' NOT NULL, ADD staff_limit INT DEFAULT NULL,
            ADD monthly_cents INT DEFAULT 0 NOT NULL, ADD accepting_registrations BOOLEAN DEFAULT TRUE NOT NULL,
            ADD billing_email VARCHAR(180) DEFAULT NULL, ADD commercial_notes TEXT DEFAULT NULL,
            ADD started_on DATE DEFAULT NULL, ADD trial_ends_on DATE DEFAULT NULL, ADD paid_through DATE DEFAULT NULL,
            ADD regularize_through DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE conciergerie ADD CONSTRAINT chk_founder_terms
            CHECK (plan <> \'FOUNDER\' OR (monthly_cents = 0 AND trial_ends_on IS NULL))');
        foreach (['started_on','trial_ends_on','paid_through','regularize_through'] as $date) {
            $this->addSql("COMMENT ON COLUMN conciergerie.$date IS '(DC2Type:date_immutable)'");
        }
        $this->addSql('CREATE TABLE platform_admin (id SERIAL PRIMARY KEY,
            email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_BA5269F2E7927C74 ON platform_admin (email)');
        $this->addSql('CREATE TABLE access_request (id SERIAL PRIMARY KEY,
            state VARCHAR(16) DEFAULT \'NEW\' NOT NULL, internal_notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) NOT NULL,
            contact VARCHAR(160) NOT NULL, email VARCHAR(180) NOT NULL, agency VARCHAR(160) NOT NULL,
            staff_count INT NOT NULL, apartment_count INT NOT NULL, message TEXT NOT NULL)');
        $this->addSql('CREATE TABLE commercial_event (id SERIAL PRIMARY KEY,
            created_at TIMESTAMP(0) NOT NULL, agency_id INT NOT NULL REFERENCES conciergerie (id),
            actor_id INT NOT NULL REFERENCES platform_admin (id), event VARCHAR(32) NOT NULL, changes JSON NOT NULL,
            received_cents INT DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_14D00886CDEADB2A ON commercial_event (agency_id)');
        $this->addSql('CREATE INDEX IDX_14D0088610DAF24A ON commercial_event (actor_id)');
        $this->addSql("COMMENT ON COLUMN access_request.created_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN commercial_event.created_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les codes et le journal administratif doivent être conservés.');
    }
}
