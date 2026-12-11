<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep typed offline outcomes for rejected operations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offline_receipt ADD outcome VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE offline_receipt DROP outcome');
    }
}
