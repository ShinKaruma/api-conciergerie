<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207113903 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE appartement (id SERIAL NOT NULL, id_proprietaire INT NOT NULL, nom VARCHAR(255) NOT NULL, lieu VARCHAR(255) NOT NULL, numero VARCHAR(255) NOT NULL, code_cle VARCHAR(255) NOT NULL, code_porte VARCHAR(255) NOT NULL, nb_kit_dispo INT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_71A6BD8D4A22ECA4 ON appartement (id_proprietaire)');
        $this->addSql('CREATE TABLE concierge (id SERIAL NOT NULL, id_user INT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_70E97106B3CA4B ON concierge (id_user)');
        $this->addSql('CREATE TABLE conciergerie (id SERIAL NOT NULL, nom VARCHAR(255) NOT NULL, code_synchro VARCHAR(5) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE locataire (id SERIAL NOT NULL, nom VARCHAR(255) NOT NULL, prenom VARCHAR(255) NOT NULL, telephone VARCHAR(255) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE location (id SERIAL NOT NULL, appartement_id INT DEFAULT NULL, locataire_id INT DEFAULT NULL, date_debut TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, date_fin TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5E9E89CBD8A38199 ON location (locataire_id)');
        $this->addSql('CREATE INDEX IDX_5E9E89CBE1729BBA ON location (appartement_id)');
        $this->addSql('CREATE TABLE location_service (id SERIAL NOT NULL, location_id INT NOT NULL, service_id INT NOT NULL, quantite INT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_FD8897664D218E ON location_service (location_id)');
        $this->addSql('CREATE INDEX IDX_FD88976ED5CA9E6 ON location_service (service_id)');
        $this->addSql('CREATE TABLE proprietaire (id SERIAL NOT NULL, id_user INT NOT NULL, couleur VARCHAR(255) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_69E399D66B3CA4B ON proprietaire (id_user)');
        $this->addSql('CREATE TABLE refresh_tokens (id SERIAL NOT NULL, refresh_token VARCHAR(128) NOT NULL, username VARCHAR(255) NOT NULL, valid TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9BACE7E1C74F2195 ON refresh_tokens (refresh_token)');
        $this->addSql('CREATE TABLE service (id SERIAL NOT NULL, nom VARCHAR(255) NOT NULL, tarif_locataire INT NOT NULL, temps NUMERIC(4, 2) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE "user" (id SERIAL NOT NULL, conciergerie_id INT DEFAULT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, nom VARCHAR(255) NOT NULL, prenom VARCHAR(255) NOT NULL, telephone VARCHAR(255) NOT NULL, type_user VARCHAR(255) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL ON "user" (email)');
        $this->addSql('CREATE INDEX IDX_8D93D64973929B6B ON "user" (conciergerie_id)');
        $this->addSql('ALTER TABLE appartement ADD CONSTRAINT FK_71A6BD8D4A22ECA4 FOREIGN KEY (id_proprietaire) REFERENCES proprietaire (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE concierge ADD CONSTRAINT FK_70E97106B3CA4B FOREIGN KEY (id_user) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE location ADD CONSTRAINT FK_5E9E89CBE1729BBA FOREIGN KEY (appartement_id) REFERENCES appartement (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE location ADD CONSTRAINT FK_5E9E89CBD8A38199 FOREIGN KEY (locataire_id) REFERENCES locataire (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE location_service ADD CONSTRAINT FK_FD8897664D218E FOREIGN KEY (location_id) REFERENCES location (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE location_service ADD CONSTRAINT FK_FD88976ED5CA9E6 FOREIGN KEY (service_id) REFERENCES service (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE proprietaire ADD CONSTRAINT FK_69E399D66B3CA4B FOREIGN KEY (id_user) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE "user" ADD CONSTRAINT FK_8D93D64973929B6B FOREIGN KEY (conciergerie_id) REFERENCES conciergerie (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE appartement DROP CONSTRAINT FK_71A6BD8D4A22ECA4');
        $this->addSql('ALTER TABLE concierge DROP CONSTRAINT FK_70E97106B3CA4B');
        $this->addSql('ALTER TABLE location DROP CONSTRAINT FK_5E9E89CBE1729BBA');
        $this->addSql('ALTER TABLE location DROP CONSTRAINT FK_5E9E89CBD8A38199');
        $this->addSql('ALTER TABLE location_service DROP CONSTRAINT FK_FD8897664D218E');
        $this->addSql('ALTER TABLE location_service DROP CONSTRAINT FK_FD88976ED5CA9E6');
        $this->addSql('ALTER TABLE proprietaire DROP CONSTRAINT FK_69E399D66B3CA4B');
        $this->addSql('ALTER TABLE "user" DROP CONSTRAINT FK_8D93D64973929B6B');
        $this->addSql('DROP TABLE appartement');
        $this->addSql('DROP TABLE concierge');
        $this->addSql('DROP TABLE conciergerie');
        $this->addSql('DROP TABLE locataire');
        $this->addSql('DROP TABLE location');
        $this->addSql('DROP TABLE location_service');
        $this->addSql('DROP TABLE proprietaire');
        $this->addSql('DROP TABLE refresh_tokens');
        $this->addSql('DROP TABLE service');
        $this->addSql('DROP TABLE "user"');
    }
}
