-- PREPARED ONLY: not executed. Requires explicit read-only connection approval.
-- Run in the independently confirmed EXISTING CarePulse Dashboard project only.
-- No personal records, secrets, database URLs, role passwords or .env files.
-- This script assumes application tables/migration history are in public.
-- If query 1 finds another application schema or the migration table is absent,
-- stop; do not create anything or substitute an unverified target.
BEGIN READ ONLY;
SET LOCAL statement_timeout = '15s';
SET LOCAL lock_timeout = '3s';

-- 1. Session identity and relevant relation identities; Dashboard role is NOT
-- proof of the Laravel application's role/search_path. Confirm those separately.
SELECT current_database() AS database_name, current_user AS inspection_role,
       current_setting('server_version') AS postgres_version,
       current_setting('TimeZone') AS session_timezone,
       current_setting('transaction_isolation') AS isolation,
       current_setting('transaction_read_only') AS read_only,
       current_setting('search_path') AS inspection_search_path;
SELECT n.nspname AS schema_name, c.relname AS table_name,
       pg_catalog.pg_get_userbyid(c.relowner) AS owner,
       c.relkind, c.relrowsecurity AS rls_enabled,
       c.relforcerowsecurity AS rls_forced, c.relacl AS table_acl
FROM pg_catalog.pg_class c
JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname NOT IN ('pg_catalog', 'information_schema')
  AND c.relkind IN ('r', 'p')
  AND c.relname IN ('migrations', 'users', 'health_records', 'prediction_results',
      'in_app_notifications', 'assessment_email_deliveries',
      'health_update_reminder_deliveries', 'educational_articles',
      'notification_deliveries')
ORDER BY n.nspname, c.relname;

-- 2. Repository-to-database migration reconciliation. Only the two November/
-- October 31 rows may be approved here. Other missing rows are NOT authorized.
WITH repository(migration) AS (VALUES
    ('0001_01_01_000000_create_users_table'),
    ('0001_01_01_000001_create_cache_table'),
    ('0001_01_01_000002_create_jobs_table'),
    ('2026_10_12_000001_add_role_to_users_table'),
    ('2026_10_12_000002_create_health_records_table'),
    ('2026_10_12_000003_create_prediction_results_table'),
    ('2026_10_12_000004_add_measured_at_to_health_records_table'),
    ('2026_10_12_000005_create_educational_articles_table'),
    ('2026_10_12_000006_add_preferences_to_users_table'),
    ('2026_10_12_000007_add_education_card_matching_to_educational_articles_table'),
    ('2026_10_13_000001_add_reading_and_media_fields_to_educational_articles_table'),
    ('2026_10_14_000001_add_health_reminders_and_in_app_notifications'),
    ('2026_10_15_000001_create_assessment_email_deliveries_table'),
    ('2026_10_17_000001_add_cover_image_public_id_to_educational_articles_table'),
    ('2026_10_20_094026_add_normalized_email_unique_index_to_users_table'),
    ('2026_10_21_000001_link_assessment_notifications_to_prediction_results'),
    ('2026_10_21_000002_add_health_update_reminder_frequency_and_delivery_tracking'),
    ('2026_10_22_000001_add_routine_notification_preferences_to_users'),
    ('2026_10_31_000001_create_notification_deliveries_table'),
    ('2026_11_01_000001_add_assessment_followup_consent_to_users')
)
SELECT COALESCE(r.migration, m.migration) AS migration, m.batch,
       CASE WHEN r.migration IS NULL THEN 'database-only: coordinate'
            WHEN m.migration IS NULL THEN 'missing from history: inspect schema'
            ELSE 'recorded' END AS status
FROM repository r FULL OUTER JOIN public.migrations m USING (migration)
ORDER BY migration;
SELECT migration, COUNT(*) AS history_rows
FROM public.migrations GROUP BY migration HAVING COUNT(*) > 1;

-- 3. Actual columns/types/defaults/nullability. Defaults are schema expressions,
-- never user values. Includes prerequisite tables needed by the existing stores.
SELECT c.relname AS table_name, a.attname AS column_name,
       pg_catalog.format_type(a.atttypid, a.atttypmod) AS column_type,
       a.attnotnull AS not_null,
       pg_catalog.pg_get_expr(d.adbin, d.adrelid) AS column_default
FROM pg_catalog.pg_attribute a
JOIN pg_catalog.pg_class c ON c.oid = a.attrelid
JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
LEFT JOIN pg_catalog.pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
WHERE n.nspname = 'public' AND a.attnum > 0 AND NOT a.attisdropped
  AND c.relname IN ('users', 'health_records', 'prediction_results',
      'in_app_notifications', 'assessment_email_deliveries',
      'health_update_reminder_deliveries', 'educational_articles',
      'notification_deliveries')
ORDER BY c.relname, a.attnum;

-- 4. Constraints and indexes, including incoming references to users/notices.
SELECT ns.nspname AS source_schema, s.relname AS source_table, k.conname,
       k.contype, k.convalidated,
       pg_catalog.pg_get_constraintdef(k.oid) AS definition
FROM pg_catalog.pg_constraint k
JOIN pg_catalog.pg_class s ON s.oid = k.conrelid
JOIN pg_catalog.pg_namespace ns ON ns.oid = s.relnamespace
WHERE (ns.nspname = 'public' AND s.relname IN ('users', 'health_records',
    'prediction_results', 'in_app_notifications', 'assessment_email_deliveries',
    'health_update_reminder_deliveries', 'educational_articles', 'notification_deliveries'))
   OR k.confrelid IN (pg_catalog.to_regclass('public.users'),
                     pg_catalog.to_regclass('public.in_app_notifications'))
ORDER BY source_schema, source_table, k.conname;
SELECT tablename, indexname, indexdef
FROM pg_catalog.pg_indexes
WHERE schemaname = 'public' AND tablename IN ('users', 'health_records',
    'prediction_results', 'in_app_notifications', 'assessment_email_deliveries',
    'health_update_reminder_deliveries', 'educational_articles', 'notification_deliveries')
ORDER BY tablename, indexname;

-- 5. Effective table/sequence permissions, including PUBLIC/inherited grants.
-- Role names/flags only: never query pg_authid or role password attributes.
WITH roles AS (
    SELECT oid, rolname, rolsuper, rolbypassrls
    FROM pg_catalog.pg_roles
    WHERE rolcanlogin OR rolname IN ('anon', 'authenticated', 'service_role', current_user)
), relations AS (
    SELECT c.oid, c.relname, c.relnamespace
    FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')
      AND c.relname IN ('users', 'health_records', 'prediction_results',
          'in_app_notifications', 'assessment_email_deliveries',
          'health_update_reminder_deliveries', 'educational_articles', 'notification_deliveries')
)
SELECT r.rolname, r.rolsuper, r.rolbypassrls, t.relname AS table_name,
       pg_catalog.has_schema_privilege(r.oid, t.relnamespace, 'USAGE') AS schema_usage,
       pg_catalog.has_schema_privilege(r.oid, t.relnamespace, 'CREATE') AS schema_create,
       pg_catalog.has_table_privilege(r.oid, t.oid, 'SELECT') AS can_select,
       pg_catalog.has_table_privilege(r.oid, t.oid, 'INSERT') AS can_insert,
       pg_catalog.has_table_privilege(r.oid, t.oid, 'UPDATE') AS can_update,
       pg_catalog.has_table_privilege(r.oid, t.oid, 'REFERENCES') AS can_reference,
       pg_catalog.has_table_privilege(r.oid, t.oid, 'DELETE,TRUNCATE') AS can_delete_or_truncate
FROM roles r CROSS JOIN relations t ORDER BY r.rolname, t.relname;
SELECT r.rolname, c.relname AS sequence_name,
       pg_catalog.has_sequence_privilege(r.oid, c.oid, 'USAGE') AS can_use
FROM pg_catalog.pg_roles r CROSS JOIN pg_catalog.pg_class c
JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind = 'S'
  AND c.relname IN ('notification_deliveries_id_seq', 'in_app_notifications_id_seq',
                   'health_update_reminder_deliveries_id_seq', 'assessment_email_deliveries_id_seq')
  AND (r.rolcanlogin OR r.rolname IN ('anon', 'authenticated', 'service_role', current_user))
ORDER BY r.rolname, c.relname;

-- 6. RLS and creation-time grants. Neither reviewed migration installs policies
-- or revokes default API grants. Public schema ACL is included for USAGE/CREATE.
SELECT schemaname, tablename, policyname, permissive, roles, cmd, qual, with_check
FROM pg_catalog.pg_policies
WHERE schemaname = 'public' AND tablename IN ('users', 'health_records',
    'prediction_results', 'in_app_notifications', 'assessment_email_deliveries',
    'health_update_reminder_deliveries', 'educational_articles', 'notification_deliveries')
ORDER BY tablename, policyname;
SELECT nspname, pg_catalog.pg_get_userbyid(nspowner) AS owner, nspacl
FROM pg_catalog.pg_namespace WHERE nspname = 'public';
SELECT pg_catalog.pg_get_userbyid(d.defaclrole) AS creator_role,
       COALESCE(n.nspname, '(global)') AS schema_name,
       d.defaclobjtype AS object_type, d.defaclacl AS default_acl
FROM pg_catalog.pg_default_acl d
LEFT JOIN pg_catalog.pg_namespace n ON n.oid = d.defaclnamespace
WHERE d.defaclnamespace = 0 OR n.nspname = 'public'
ORDER BY creator_role, schema_name, object_type;

-- 7. Only the Data API schema setting, never arbitrary server/role configuration.
-- NULL/no rows is inconclusive: inspect Dashboard Data API exposed schemas.
SELECT current_setting('pgrst.db_schemas', true) AS session_api_schemas;
SELECT COALESCE(d.datname, '(all databases)') AS database_name,
       COALESCE(r.rolname, '(all roles)') AS role_name, cfg.setting
FROM pg_catalog.pg_db_role_setting s
LEFT JOIN pg_catalog.pg_database d ON d.oid = s.setdatabase
LEFT JOIN pg_catalog.pg_roles r ON r.oid = s.setrole
CROSS JOIN LATERAL unnest(s.setconfig) AS cfg(setting)
WHERE cfg.setting LIKE 'pgrst.db_schemas=%';

COMMIT;
-- No schema/user writes, advisory locks, migration commands or delivery calls.
