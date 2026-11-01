# CarePulse notification verification - Phase 4C

Cloud-test preparation now supersedes the local-only target assumption in this
historical report. See [the separate Supabase test-project guide](supabase-notification-test-project.md).
Local PostgreSQL was never a replacement for the application's shared Supabase
connection; the approved cloud mode requires no local server. No cloud connection
or database test has been executed by that preparation.

## Outcome

PostgreSQL integration verification is **blocked at the local-isolation gate**.
No database connection or database execution was attempted. The environment-file-
free, SQL-blocked notification regression run passed **184 tests / 1,642 assertions**.
Those results are not PostgreSQL schema, locking or concurrency evidence.

The branch remains `feature/routine-notifications`, starting at commit `521ee83`.
Both activation flags in `web/config/notifications.php` remain false. Application
code, migrations, scheduler definitions, configuration and partner modules were
not modified. No environment files were opened, hashed or modified.

## Local PostgreSQL availability and isolation gate

Read-only Windows inspection examined executable availability, matching services,
process identities/paths and OS TCP listener metadata. No database socket probes,
client connection attempts, Docker-context queries or WSL startup were performed.
The first restricted process query was denied; the subsequent approved read-only
inventory succeeded without reading process command lines or environment files.

Observed results:

- No `psql`, `postgres`, `pg_ctl`, `initdb`, Docker or Podman command was found on PATH.
- No PostgreSQL/Docker/Podman service or matching PostgreSQL/container/tunnel/WSL
  process was found in the inspected inventory.
- No listener was found on candidate ports 5432, 5433, 5434, 15432 or 25432.
- The standard `C:\Program Files\PostgreSQL` directory and standard Docker CLI
  executable location were absent.
- Existing Herd PHP 8.4.26 has PDO, `pdo_pgsql` and `pgsql`. The client driver is
  available; it does not establish the presence or identity of a local server.

These checks do not prove that no nonstandard installation exists anywhere. They
establish that no eligible local endpoint could be positively identified. No
listener could be tied to a known native PostgreSQL server, so the required
no-proxy/no-tunnel isolation proof was unavailable. Database execution therefore
stopped instead of trying localhost, guessing credentials or using application
connection settings.

| Item | Used in Phase 4C | Required future isolated target |
|---|---|---|
| Host | None connected | `127.0.0.1` on a verified local server |
| Database | None | `carepulse_notifications_test` |
| Schema | None | `carepulse_notification_tests` |
| Role | None | Restricted `carepulse_test_...` role |
| Migrations | None executed | October 31 ledger and November 1 follow-up consent migrations only |

## Safe setup instructions - not executed

1. Install or identify native local PostgreSQL using the
   [official Windows download page](https://www.postgresql.org/download/windows/).
   Prefer a PostgreSQL major version matching the eventual deployment target once
   that version is supplied through an approved source. Do not inspect application
   environment files or Supabase to discover it during setup.
2. Use a new disposable cluster/data directory and an unused port, bound only to
   `127.0.0.1`. Do not reuse an application data directory or alter its server,
   Laravel, Flask, SMTP or Cloudinary settings. Use password authentication rather
   than an unrestricted trust rule; see
   [PostgreSQL host authentication](https://www.postgresql.org/docs/current/auth-pg-hba-conf.html).
3. **Before any database connection**, verify the listening PID's executable,
   installation provenance, service/process ancestry, local data-directory
   ownership and listener binding. It must be the native local server, not SSH,
   Plink, a port forwarder, Docker remote context or other proxy. A loopback address
   by itself is insufficient. Stop if that chain cannot be established.
4. Only after that proof, provision `carepulse_notifications_test` and
   `carepulse_notification_tests` inside the disposable cluster. Create a dedicated
   login such as `carepulse_test_notifications` with no superuser, role-creation,
   database-creation, replication or RLS-bypass privilege. Grant only the fixture
   database/schema access needed for the tests; do not reuse application roles or
   credentials. Initial provisioning belongs to the local cluster administrator.
5. Create synthetic prerequisite tables, dependent schema, fixture user and
   `notification_test_environment` marker in that test schema. Never import shared
   records or a shared database dump as test fixtures. Apply the two reviewed
   notification migrations only to that target using a separately restricted
   process. Do not invoke a general application migration batch.
6. Supply the existing `CAREPULSE_PG_TEST_*` acknowledgement and target values
   through a secure process-only mechanism. Do not write any `.env` files or pass
   passwords in visible shell arguments/output. The existing target validator
   must remain in force, with no application-connection fallback.
7. Run the prepared schema tests only after server/target identity and fixture
   ownership are verified. They also validate server-reported identity before
   mutation. Then implement/verify the separate Laravel PostgreSQL service harness
   described in `web/tests/Postgres/README.md`, retaining equally strict isolation
   before providers and without relaxing the normal SQLite test guard.

No installation, service startup, provisioning, schema application, rollback or
cleanup was performed in this phase. The missing prerequisite is a positively
identified local PostgreSQL server plus its dedicated test target and restricted
local credentials. PHP extension installation is not the current blocker.

## Test bootstrap safety correction

The normal Laravel environment bootstrap would inspect/load environment files
before the existing post-configuration database guard. It was therefore unsuitable
for this task's absolute prohibition on environment-file access.

An opt-in `tests/bootstrap-notifications.php` now selects
`ProcessOnlyTestEnvironment` inside `Tests\TestCase`, before kernel bootstrapping.
It never calls Dotenv or requests environment filenames/paths, rejects non-testing
processes and cached application configuration, and uses a public synthetic key
for isolated cookie/session tests. It changes no persistent environment variables
or application files. The existing test-process configuration and database guard
continue to validate the isolated target before providers and destructive setup.

`TestEnvironmentSafety.php`, its pre-provider/pre-trait invocation, the PostgreSQL
target guard and `phpunit.xml` are unchanged. The guard still rejects PostgreSQL
for ordinary Laravel tests. SQL-throwing connectors and a rejecting Eloquent
resolver remain enabled in all selected feature suites. Tests assert that no SQL
connection was created, fake/array mail remains selected, and no HTTP or Laravel
notification request escaped. No SQLite database was created as a fallback.

New tests verify the loader never requests environment-file paths, rejects unsafe
processes/caches, supplies only the synthetic key, and leaves the original database
guard active. The opt-in-only feature test skips before application setup if its
required bootstrap was not selected. Normal application bootstrap is unchanged.

## Executed verification

All PHPUnit invocations below used `--bootstrap tests/bootstrap-notifications.php`,
`--do-not-cache-result`, `--stop-on-error` and `--stop-on-failure`.

| Run | Actual result |
|---|---|
| Pure process/bootstrap, DB-target and reservation-isolation guard tests | 37 passed, 69 assertions |
| Existing SQL-blocked notification suites plus new bootstrap verification | 181 passed, 1,597 assertions |
| Final run including focused assessment regression tests | **184 passed, 1,642 assertions** |

Final run selected these eleven files:

- `tests/Unit/ProcessOnlyTestEnvironmentTest.php`
- `tests/Unit/TestEnvironmentSafetyTest.php`
- `tests/Unit/IsolatedPostgresTargetTest.php`
- `tests/Unit/NotificationReservationIsolationTest.php`
- `tests/Feature/ProcessOnlyNotificationBootstrapTest.php`
- `tests/Feature/AssessmentNotificationRegressionTest.php`
- `tests/Feature/RoutineNotificationPreferenceTest.php`
- `tests/Feature/NotificationDeliveryInfrastructureTest.php`
- `tests/Feature/RoutineNotificationGenerationTest.php`
- `tests/Feature/NotificationCoordinationTest.php`
- `tests/Feature/RoutineNotificationCommandTest.php`

The focused assessment tests exercise the real assessment notification service
and real in-app creation adapter against a fake relation. They verify stored alert
metadata, assessment deduplication, preservation of its prediction reference,
NULL prediction references on follow-ups, independent reminder keys and existing
destinations. These are application-payload tests, not PostgreSQL constraint tests.
The existing coordination suite exercises the real health-update service using
fake stores/mail, including both execution orders and acceptance/tracking failures.

No executed PHPUnit test failed. An initial capability-inspection `php -r` probe
had a PowerShell quoting error; it was replaced by version/module-only inspection.
That probe made no database or environment-file access. Final syntax checks passed
for all six changed/new PHP test files; Pint and `git diff --check` passed. Protected
diff checks confirmed no changes to application code/configuration, migrations,
scheduler declarations, the PostgreSQL harness or the original database guards.

## Not executed and unresolved

- All four prepared PostgreSQL schema/lock tests: blocked by the unverified local
  server/target. No PostgreSQL columns, defaults, indexes, foreign-key deletion,
  nullable uniqueness or concurrent transactions were verified by execution.
- Concrete Laravel services on PostgreSQL, simultaneous PostgreSQL workers,
  isolation-level SQL and crash/rollback persistence: not executed. Fake-store
  interleavings are not evidence of actual PostgreSQL concurrency correctness.
- Database-backed `NotificationTest`, `HealthUpdateReminderTest` and
  `EmailDeliveryTest`, and broader migration-backed regressions: not executed.
  They require database/migration setup; no database fallback was used after the
  local-isolation gate failed. Assessment-completion email persistence remains
  unverified by this run.
- No notification implementation defect was established by PostgreSQL execution,
  so no notification/application source correction was made. The identified
  environment-file-loading issue was corrected only in the opt-in test harness.

The system is **not yet verified ready for a shared Supabase migration**. Actual
PostgreSQL schema/service/concurrency checks remain prerequisites, alongside the
Phase 4B schema/access-control review, email-priority decision, monitoring and
designated-account activation controls. No shared migration or activation follows
from the passing fake-persistence regressions.

## Files changed

Modified:

- `web/tests/TestCase.php`: opt-in environment-file-free loader binding; original
  database/mail safety guards retained.

Created:

- `web/tests/bootstrap-notifications.php`: opt-in test entry point.
- `web/tests/Support/ProcessOnlyTestEnvironment.php`: no-Dotenv test loader and
  synthetic application key, with process/cache checks.
- `web/tests/Unit/ProcessOnlyTestEnvironmentTest.php`: loader/path/unsafe-process tests.
- `web/tests/Feature/ProcessOnlyNotificationBootstrapTest.php`: actual test-app
  wiring and unchanged database-guard verification.
- `web/tests/Feature/AssessmentNotificationRegressionTest.php`: fake-persistence
  regression checks for assessment/follow-up/reminder notification payloads.
- `docs/notification-verification-phase-4c.md`: evidence, limitations and setup plan.

No `.env` or `.env.*` files were accessed or modified. Shared Supabase was not
accessed or changed. No real email, external notification, live delivery command,
production scheduler, Git commit/push/merge or branch change occurred. Both
notification activation flags remain false. Phase 4C stops at this verification
boundary; shared database migration and activation require explicit approval.
