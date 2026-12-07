<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207213301 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add creation and cancellation audit fields to location services';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE location_service ADD cree_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD annule_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD date_creation TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD date_annulation TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN location_service.date_creation IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN location_service.date_annulation IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE location_service ADD CONSTRAINT FK_FD88976FC29C013 FOREIGN KEY (cree_par_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE location_service ADD CONSTRAINT FK_FD88976F376B95 FOREIGN KEY (annule_par_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_FD88976FC29C013 ON location_service (cree_par_id)');
        $this->addSql('CREATE INDEX IDX_FD88976F376B95 ON location_service (annule_par_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE location_service DROP CONSTRAINT FK_FD88976FC29C013');
        $this->addSql('ALTER TABLE location_service DROP CONSTRAINT FK_FD88976F376B95');
        $this->addSql('DROP INDEX IDX_FD88976FC29C013');
        $this->addSql('DROP INDEX IDX_FD88976F376B95');
        $this->addSql('ALTER TABLE location_service DROP cree_par_id');
        $this->addSql('ALTER TABLE location_service DROP annule_par_id');
        $this->addSql('ALTER TABLE location_service DROP date_creation');
        $this->addSql('ALTER TABLE location_service DROP date_annulation');
    }
}
