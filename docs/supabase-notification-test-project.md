# Separate Supabase notification test project - preparation only

## Scope and current state

CarePulse's application remains connected to its existing shared Supabase project.
This change prepares independent PDO integration tests for an explicitly approved,
separate Supabase project. Local PostgreSQL is optional legacy test infrastructure,
not an application database requirement or a replacement connection.

No database, Dashboard project, account quota or credentials were inspected. No
connection, SQL, migration, fixture write or integration test was executed. Both
notification flags remain false. Application settings, ordinary Laravel test guards
and Wei Quan's modules are unchanged. Prior uncommitted Phase 4C test-bootstrap
work is preserved.

## Existing local assumptions and changes

The old `IsolatedPostgresTarget` requires loopback, database
`carepulse_notifications_test`, a fixed private schema and a restricted local role.
`NotificationSchemaTest` also used loopback server identity and local plaintext SSL.
Those local checks are retained for explicit `CAREPULSE_PG_TEST_MODE=local`.

Explicit `supabase` mode instead uses:

- A cloud test project reference different from every declared protected project.
- The new project's normal database name `postgres`, never the application target.
- Private schema `carepulse_notification_tests` inside that separate project.
- A dedicated `carepulse_test_...` PostgreSQL role, not `postgres`, `service_role`,
  an API key, a JWT or any application credential.
- An exact approved direct endpoint or session-pooler endpoint, port 5432 only.
- `sslmode=verify-full` and an explicit, fingerprint-pinned CA certificate.

Direct hostnames are bound to `db.<approved-project-ref>.supabase.co`. Session
poolers require the exact Dashboard host and client username
`<restricted-role>.<approved-project-ref>`. Transaction poolers/port 6543 are denied
because these tests need session state and separate, stable connections. There
is no DNS, HTTP, endpoint guessing or fallback in pure target validation.

## Approval is a prerequisite, not a label

Copy `web/tests/Postgres/supabase-approval.example.json` to a non-environment JSON
file outside Git. The checked-in template has no project identities and authorizes
nothing. Do not put passwords or API keys into the approval record. Unknown approval
fields, including credential/URL overrides, are rejected.

Before filling an approval, Yap Ern Tong and Lee Wei Quan must independently verify
from trusted Dashboard project identities:

1. The actual shared CarePulse project reference and any other protected project
   references. Obtain these from known Dashboard identities, not `.env` files and
   not guessed names. The protected list cannot be empty.
2. The new test project's reference, organization ID, Dashboard URL and endpoint.
   It must be a new/separate project, not a schema in the shared project, a renamed
   shared project, a clone containing real records, or a different URL to the same
   project. Account membership alone does not prove separation.
3. The role and limited grants, synthetic-only fixture, CA certificate and marker
   identity. Connection approval and permission to run the fixture-writing tests
   must both be explicitly granted before this suite can connect.

The record pins both names, an approval UUID, UTC approval/expiry times (at most 24
hours), the test project and protected references, exact endpoint/mode/database/
schema/role, the CA SHA-256 and an independent 64-character fixture token. A separate
process input pins the reviewed approval file's SHA-256 and approval UUID. Changes
to an approval or certificate require re-review and new pinned fingerprints.

These fields record human authorization; JSON fields are not cryptographic proof
that the people actually approved. Do not self-approve a target by changing flags
or substituting made-up protected references. The harness cannot discover the
production project independently without access that this task forbids. Actual
references, quota availability and authorization remain unconfirmed at preparation.

## Future one-time Dashboard setup - not performed now

1. **Check free capacity.** Supabase currently allows two active Free projects
   across organizations where the account is an Owner/Administrator. Verify actual
   availability in Dashboard; this task does not inspect the account. If no slot
   is available, stop and discuss options with Wei Quan. Do not pause, delete,
   repurpose or migrate the existing CarePulse project to free a slot. See
   [Supabase billing](https://supabase.com/docs/guides/platform/billing-on-supabase).
2. **Create a separate blank Free project if available and approved.** Use a clear
   name for humans, then record its real project reference and organization. Do not
   copy production data, passwords, users, health records, Auth configuration,
   Cloudinary settings or SMTP settings. Do not attach the application to it.
3. **Inspect Connect in the new project.** Copy that project's direct or session
   pooler endpoint/mode exactly. Free direct connections normally use IPv6; session
   pooling supports IPv4 without requiring a paid IPv4 add-on. Never compose a
   pooler hostname from a guessed region or use transaction pooling. See
   [Supabase connection modes](https://supabase.com/docs/guides/database/connecting-to-postgres).
4. **Prepare TLS for only the test project.** Download its public CA certificate
   from Database Settings/SSL and pin its fingerprint. Keep it in an explicit local
   `.crt`/`.pem` path outside environment files. The driver must use that certificate
   with `verify-full`; encryption-only `require` is insufficient. If SSL enforcement
   changes are needed, approve them for the new test project only; such a change
   may restart that test database. See
   [Supabase SSL guidance](https://supabase.com/docs/guides/platform/ssl-enforcement).
5. **After separate fixture-setup approval**, use the new project's Dashboard SQL
   Editor/admin context to prepare the private fixture schema, synthetic dependent
   tables/user and only the two reviewed notification migrations there. Do not use
   the shared project's SQL Editor or an unscoped application migration command.
   No provisioning/migration runner is executed or added by this preparation.
6. **Create the restricted runtime login in that new project.** Use a fresh test-
   only password. No superuser, database creation, role creation, replication,
   RLS bypass or other role memberships. The runtime role must not own the database,
   fixture schema/tables, create schemas/objects, mutate the marker, access unrelated
   table data or have DELETE/TRUNCATE privileges on fixtures. Review effective
   PUBLIC/function privileges too; naming a role `carepulse_test_...` is insufficient.
7. **Grant only test needs.** CONNECT to the new project's database, USAGE on the
   fixture schema, SELECT on the marker and synthetic users, UPDATE on users for
   row-lock tests, SELECT/INSERT/UPDATE on the test ledger, and USAGE on its ID
   sequence. The fixture/admin owner retains setup privileges. Later delete-action
   tests need separate narrowly scoped approval; do not broaden this runtime role
   in advance. Do not expose the fixture schema through the Data API or grant
   anon/authenticated access for convenience.
8. **Install an admin-owned, non-writable marker in the test schema.** It must have
   exactly one row: `purpose=carepulse-notifications-disposable`, `project_ref`
   matching the reviewed test project, `fixture_token` matching the approval, and
   `user_id` pointing to an admin-provisioned synthetic `@example.test` user. The
   runtime role gets SELECT only on this marker. All fixture foreign keys must
   reference tables in the fixture schema, never public/application/auth schemas.
9. **Review the approval and supply child-process inputs securely.** Do not put
   passwords in chat, source, command arguments, approval JSON or any `.env` file.
   Do not change `DB_*`, application credentials or the OS-wide environment. Use
   a secure process-only mechanism for the test role's password and target values.
10. **Ask for explicit connection/test execution approval.** First verify the
    prepared connection/TLS/privilege queries against only the approved project;
    then run the fixture tests. This task does neither. Keep both notification
    flags false and all mail fake, including in any future service harness.

## Test-only process inputs

| Input | Required value/purpose |
|---|---|
| `CAREPULSE_PG_TEST_MODE` | `supabase` |
| `CAREPULSE_PG_TEST_ACK` | `approved-separate-supabase-test-project` |
| `CAREPULSE_PG_TEST_APPROVAL_FILE` | Absolute reviewed non-environment JSON path |
| `CAREPULSE_PG_TEST_APPROVAL_SHA256` | Reviewed record's lowercase SHA-256 |
| `CAREPULSE_PG_TEST_APPROVAL_ID` | Same reviewed approval UUID |
| `CAREPULSE_PG_TEST_PROJECT_REF` | Same approved test project reference |
| `CAREPULSE_PG_TEST_HOST` | Exact approved direct/session host |
| `CAREPULSE_PG_TEST_PORT` | `5432` |
| `CAREPULSE_PG_TEST_DATABASE` | `postgres` in the approved separate project |
| `CAREPULSE_PG_TEST_SCHEMA` | `carepulse_notification_tests` |
| `CAREPULSE_PG_TEST_USERNAME` | Restricted role; append `.PROJECT_REF` for session pooler |
| `CAREPULSE_PG_TEST_PASSWORD` | New restricted-role password, supplied only to the child process |
| `CAREPULSE_PG_TEST_SSLROOTCERT` | Absolute local public CA certificate path |
| `CAREPULSE_PG_TEST_SSLMODE` | Omit for `verify-full`, or explicitly set exactly `verify-full` |

Raw test connection URLs/options are rejected. There is no read of application
DB settings, Dotenv or Supabase API keys, and no fallback to the CarePulse project.
Ambient libpq `PG*` service, host-address, password-file, credential, options and TLS
overrides are rejected before connection, including `PGSERVICE`, `PGHOSTADDR` and
`PGPASSFILE`. Do not clear or modify application settings to satisfy this check;
use an isolated child test process with those defaults absent. No service/password
file is deliberately loaded. GSS encryption is disabled for this test connection
so it cannot take precedence over the required certificate-verified TLS path.

## Prepared connection preflight and non-destructive handling

Before PDO construction, the connector verifies the approval fingerprint, both
permissions, references, endpoint/user routing, expiry and CA fingerprint. It
rechecks expiry/certificate before each new connection. It never retries a different
host, mode, user or application connection. Connection errors are replaced with a
generic message; debugging the connection object redacts credentials.

After an explicitly approved connection, a read-only transaction checks actual
database/current/session role, server TLS, role flags/memberships, ownership and
effective schema/table/sequence privileges, marker identity, synthetic user identity,
READ COMMITTED and UTC session time. It rejects unrelated-schema access, fixture
cross-schema foreign keys, marker writes and fixture DELETE/TRUNCATE rights. It
does not change database defaults, application settings or search path. These
checks are fail-closed; if Supabase permissions or pooler behaviour differ, stop
and review rather than relax verification or reuse administrator credentials.

Only after all read-only checks pass does the existing prepared suite receive the
connection. Its fixed SQL fully qualifies the fixture schema and rolls back its
test transaction. There is no schema drop, cleanup DELETE, truncation, reset,
production import or migration in that suite. Test-role grants restrict impact in
addition to the fixed SQL. Transaction rollback is future fixture cleanup only;
no rollback or database operation was run during preparation.

## Remaining verification and files

Pure validator tests cover direct/session routing, protected references, missing or
expired approval, role/privilege facts, synthetic marker checks, TLS requirements,
unsafe paths and the unapproved checked-in template. They use synthetic arrays/
paths and do not call PDO, DNS, HTTP, real credentials or any database.

Preparation verification: **146 pure guard tests passed, 221 assertions** using the
environment-file-free test bootstrap. Selected suites were
`ApprovedSupabaseTestTargetTest`, `IsolatedPostgresTargetTest`,
`TestEnvironmentSafetyTest`, `ProcessOnlyTestEnvironmentTest` and
`NotificationReservationIsolationTest`. Earlier runs passed 102 tests with 173
assertions and 120 tests with 195 assertions; runs overlap. The final run also
covers rejection of inherited libpq connection defaults. Static syntax checks for the four cloud-harness
PHP files, Pint and diff checks passed. The prepared PostgreSQL test class was
not executed. These counts are guard tests only, not database or TLS results.

The connection, certificate loading, SQL preflight, actual grants/RLS, schema tests
and PostgreSQL worker concurrency remain unexecuted. Prepared queries may need
review after their first approved execution; this preparation is not evidence of
successful cloud connectivity or PostgreSQL correctness. The four existing schema/
lock tests do not replace concrete Laravel service integration tests. A separate
strictly scoped Laravel/PostgreSQL service harness remains future work; the normal
Laravel guard must continue rejecting PostgreSQL. Fake mail, blocked HTTP and
synthetic-only data remain mandatory.

New files:

- `web/tests/Support/ApprovedSupabaseTestTarget.php`
- `web/tests/Support/ApprovedSupabaseTestConnection.php`
- `web/tests/Unit/ApprovedSupabaseTestTargetTest.php`
- `web/tests/Postgres/supabase-approval.example.json`
- `docs/supabase-notification-test-project.md`

Modified:

- `web/tests/Postgres/NotificationSchemaTest.php`: explicit cloud/local mode;
  cloud connections use the separate approval/identity preflight.
- `web/tests/Postgres/README.md`: documents the cloud mode and unchanged local guard.
- `docs/notification-verification-phase-4c.md`: links the historical local-only
  attempt to this superseding cloud approach; no application database replacement.

Application code, connection configuration, normal test guards, migrations,
notification flags and partner modules remain unchanged. No project creation,
database connection, migration, write test, real email, scheduler or Git operation
is authorized or performed by this preparation. Stop here for approval.
