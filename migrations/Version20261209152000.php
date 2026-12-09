<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209152000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align conflict ID generation with the PostgreSQL Doctrine mapping';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offline_conflict ALTER id DROP IDENTITY IF EXISTS');
        $this->addSql('CREATE SEQUENCE IF NOT EXISTS offline_conflict_id_seq');
        $this->addSql("SELECT setval('offline_conflict_id_seq', COALESCE(MAX(id), 1), COUNT(*) > 0) FROM offline_conflict");
        $this->addSql('ALTER SEQUENCE offline_conflict_id_seq OWNED BY offline_conflict.id');
        $this->addSql("ALTER TABLE offline_conflict ALTER id SET DEFAULT nextval('offline_conflict_id_seq')");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les identifiants de conflits et leurs reçus doivent être conservés.');
    }
}
