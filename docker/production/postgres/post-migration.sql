\set ON_ERROR_STOP on

BEGIN;

REVOKE ALL
    ON TABLE public.doctrine_migration_versions
    FROM concierway_app;

COMMIT;
