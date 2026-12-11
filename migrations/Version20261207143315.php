<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207143315 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Isolate service catalogs and preserve historical pricing';
    }

    public function isTransactional(): bool
    {
        return true;
    }

    public function up(Schema $schema): void
    {
        // Vérifier que les services et prestations peuvent être rattachés.
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM service)
                   AND NOT EXISTS (SELECT 1 FROM conciergerie)
                THEN
                    RAISE EXCEPTION 'Services existants sans conciergerie';
                END IF;

                IF EXISTS (
                    SELECT 1
                    FROM location_service ls
                    JOIN location l ON l.id = ls.location_id
                    LEFT JOIN appartement a ON a.id = l.appartement_id
                    LEFT JOIN proprietaire p ON p.id = a.id_proprietaire
                    LEFT JOIN "user" u ON u.id = p.id_user
                    WHERE u.conciergerie_id IS NULL
                ) THEN
                    RAISE EXCEPTION 'Prestation sans conciergerie identifiable';
                END IF;
            END $$;
            SQL);

        // 1. Ajouter les nouveaux champs du catalogue.
        $this->addSql('ALTER TABLE service ADD conciergerie_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE service ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE service ADD type_tarification VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE service ADD tarif INT DEFAULT NULL');
        $this->addSql('ALTER TABLE service ADD duree_estimee INT DEFAULT NULL');
        $this->addSql('ALTER TABLE service ADD actif BOOLEAN DEFAULT NULL');

        // 2. Convertir les anciennes valeurs.
        $this->addSql(<<<'SQL'
            UPDATE service
            SET tarif = tarif_locataire * 100,
                duree_estimee = ROUND(temps * 60)::INT,
                type_tarification = 'UNITE',
                actif = TRUE
            SQL);

        // 3. Conserver les identifiants historiques pour
        // la première conciergerie et préparer les copies.
        $this->addSql(<<<'SQL'
            CREATE TEMP TABLE service_migration_map (
                old_service_id INT NOT NULL,
                conciergerie_id INT NOT NULL,
                new_service_id INT NOT NULL,
                PRIMARY KEY (old_service_id, conciergerie_id)
            ) ON COMMIT DROP
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO service_migration_map
                (old_service_id, conciergerie_id, new_service_id)
            SELECT
                s.id,
                c.id,
                CASE
                    WHEN c.id = (SELECT MIN(id) FROM conciergerie)
                    THEN s.id
                    ELSE nextval(pg_get_serial_sequence('service', 'id'))::INT
                END
            FROM service s
            CROSS JOIN conciergerie c
            SQL);

        $this->addSql(<<<'SQL'
            UPDATE service s
            SET conciergerie_id = m.conciergerie_id
            FROM service_migration_map m
            WHERE s.id = m.old_service_id
              AND m.new_service_id = m.old_service_id
            SQL);

        // 4. Dupliquer le catalogue pour les autres structures.
        $this->addSql(<<<'SQL'
            INSERT INTO service (
                id,
                nom,
                tarif_locataire,
                temps,
                conciergerie_id,
                description,
                type_tarification,
                tarif,
                duree_estimee,
                actif
            )
            SELECT
                m.new_service_id,
                s.nom,
                s.tarif_locataire,
                s.temps,
                m.conciergerie_id,
                s.description,
                s.type_tarification,
                s.tarif,
                s.duree_estimee,
                s.actif
            FROM service_migration_map m
            JOIN service s ON s.id = m.old_service_id
            WHERE m.new_service_id <> m.old_service_id
            SQL);

        // 5. Rattacher les prestations au bon catalogue.
        $this->addSql(<<<'SQL'
            UPDATE location_service ls
            SET service_id = m.new_service_id
            FROM location l
            JOIN appartement a ON a.id = l.appartement_id
            JOIN proprietaire p ON p.id = a.id_proprietaire
            JOIN "user" u ON u.id = p.id_user
            JOIN service_migration_map m
                ON m.conciergerie_id = u.conciergerie_id
            WHERE ls.location_id = l.id
              AND ls.service_id = m.old_service_id
            SQL);

        // 6. Ajouter les informations historiques.
        $this->addSql('ALTER TABLE location_service ADD realise_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD nom_service_applique VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD type_tarification_applique VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD tarif_unitaire_applique INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD montant_total INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD duree_reelle INT DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD statut VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE location_service ADD date_realisation TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');

        $this->addSql(<<<'SQL'
            UPDATE location_service ls
            SET nom_service_applique = s.nom,
                type_tarification_applique = s.type_tarification,
                tarif_unitaire_applique = s.tarif,
                statut = 'PREVUE'
            FROM service s
            WHERE ls.service_id = s.id
            SQL);

        // 7. Appliquer les contraintes obligatoires.
        $this->addSql('ALTER TABLE service ALTER conciergerie_id SET NOT NULL');
        $this->addSql('ALTER TABLE service ALTER type_tarification SET NOT NULL');
        $this->addSql('ALTER TABLE service ALTER actif SET NOT NULL');

        $this->addSql('ALTER TABLE location_service ALTER nom_service_applique SET NOT NULL');
        $this->addSql('ALTER TABLE location_service ALTER type_tarification_applique SET NOT NULL');
        $this->addSql('ALTER TABLE location_service ALTER statut SET NOT NULL');

        // 8. Créer les clés étrangères et index.
        $this->addSql('ALTER TABLE service ADD CONSTRAINT FK_E19D9AD273929B6B FOREIGN KEY (conciergerie_id) REFERENCES conciergerie (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE INDEX IDX_E19D9AD273929B6B ON service (conciergerie_id)');

        $this->addSql('ALTER TABLE location_service ADD CONSTRAINT FK_FD889767E5383D8 FOREIGN KEY (realise_par_id) REFERENCES concierge (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE INDEX IDX_FD889767E5383D8 ON location_service (realise_par_id)');

        $this->addSql("COMMENT ON COLUMN location_service.date_realisation IS '(DC2Type:datetime_immutable)'");

        // 9. Supprimer les anciennes colonnes après conversion.
        $this->addSql('ALTER TABLE service DROP tarif_locataire');
        $this->addSql('ALTER TABLE service DROP temps');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Service catalogs cannot be merged safely.'
        );
    }
}