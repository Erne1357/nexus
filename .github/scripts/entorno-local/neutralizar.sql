-- Neutraliza una copia local de producción antes de servirla (1.90, docs/operacion/entornos-locales.md).
--
-- entorno-local.sh lo aplica a la base restaurada con `psql --single-transaction -v ON_ERROR_STOP=1`; por eso no abre
-- ni cierra su propia transacción. Las tablas van sin esquema: las resuelve el search_path de la base (ADR-0022).
--
-- - mail_connections: la cuenta de Microsoft 365 conectada en producción. Sin sus tokens no hay forma de mandar
--   correo por Graph desde la copia; el contenedor además fuerza el correo a Mailpit.
-- - held_position_mails: avisos retenidos para un buzón de puesto (CE-02), cifrados con la llave de producción: en
--   local no se podrían descifrar y no deben entregarse.
-- - jobs, job_batches, failed_jobs: trabajo pendiente o fallido de producción que no debe correr en local.
-- - sessions, cache, cache_locks: sesiones y caché de producción (las de Valkey las limpia el script por prefijo).
--
-- Usuarios, notificaciones, bitácora y todo lo demás se quedan: son los datos que se quieren probar.

-- Una tabla que el respaldo todavía no tiene (un respaldo viejo, o una tabla nueva de develop) se salta.
DO $$
DECLARE
    tables text[] := array['mail_connections', 'held_position_mails', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'cache', 'cache_locks'];
    present text[];
BEGIN
    SELECT array_agg(quote_ident(name)) INTO present FROM unnest(tables) AS name WHERE to_regclass(name) IS NOT NULL;
    IF present IS NOT NULL THEN
        EXECUTE 'TRUNCATE TABLE ' || array_to_string(present, ', ');
    END IF;
END
$$;
