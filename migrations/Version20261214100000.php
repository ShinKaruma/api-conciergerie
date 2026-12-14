<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add owner activation state and explicitly published directory contacts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD activation_pending BOOLEAN DEFAULT FALSE NOT NULL,
            ADD owner_invitations_allowed BOOLEAN DEFAULT FALSE NOT NULL,
            ADD professional_email VARCHAR(180) DEFAULT NULL, ADD professional_phone VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE conciergerie ADD professional_email VARCHAR(180) DEFAULT NULL,
            ADD professional_phone VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les profils en attente et les habilitations doivent être conservés.');
    }
}
