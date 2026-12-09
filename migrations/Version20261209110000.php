<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist scoped idempotency receipts and add optimistic business revisions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE offline_receipt (agency_id INT NOT NULL, actor_id INT NOT NULL, operation_id VARCHAR(36) NOT NULL, fingerprint VARCHAR(64) NOT NULL, status_code SMALLINT DEFAULT NULL, entity_id INT DEFAULT NULL, revision INT DEFAULT NULL, PRIMARY KEY(agency_id, actor_id, operation_id))');
        foreach (['appartement', 'location', 'location_service', 'service'] as $table) {
            $this->addSql('ALTER TABLE '.$table.' ADD revision INT DEFAULT 1 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing receipts would allow already committed operations to be replayed.');
    }
}
