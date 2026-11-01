# Prepared PostgreSQL checks - explicit isolated target only

These tests are outside the Unit/Feature directories selected by `phpunit.xml`.
They do not bootstrap Laravel, read Dotenv, use application database settings or
provision/migrate any schema. Do not execute them without separate approval for an
independently provisioned synthetic test target. The current cloud-preparation task
authorizes no connections, provisioning, migrations or database-writing tests.

The existing `TestEnvironmentSafety` remains unchanged and rejects PostgreSQL for
normal application tests. This separate harness does not weaken that protection.

## Separate Supabase cloud test project (preferred project approach)

Local PostgreSQL is not required for this mode and never replaces the application's
shared Supabase configuration. Set the explicit test-only mode to `supabase` only
after a separate project is created and reviewed. A project name containing "test"
or a database named `postgres` is not proof of separation.

The cloud connector requires a reviewed, fingerprint-pinned JSON approval record,
independently confirmed protected/project references, both developers' confirmation,
an approval ID/expiry, exact endpoint and custom role, verified TLS and a pinned
public CA certificate. Its read-only preflight checks actual database/role identity,
privileges, isolation, UTC session and an admin-owned project-bound synthetic marker
before allowing fixture writes. The checked-in template is deliberately unapproved.
Direct and session-pooler connections on port 5432 are supported; transaction
pooling, arbitrary URLs and automatic endpoint/application fallbacks are rejected.

See [the cloud test-project setup and approval guide](../../../docs/supabase-notification-test-project.md)
for the process-only inputs, Dashboard preparation and remaining verification.
No Management API, Dashboard automation or live database operation is performed by
the preparation/validation unit tests.

## Optional legacy local mode after separate approval

The isolated database operator must prepare a disposable fixture with both reviewed
notification migrations and the existing dependent tables, entirely outside shared
Supabase. Required process-only inputs (never write them into `.env` files):

- `CAREPULSE_PG_TEST_ACK`: exact `local-disposable-only` acknowledgement.
- `CAREPULSE_PG_TEST_MODE`: exact `local`; no implicit mode selection.
- `CAREPULSE_PG_TEST_HOST`: exact `127.0.0.1`; no remote hostname, URL or proxy target.
- `CAREPULSE_PG_TEST_PORT`: numeric local port between 1024 and 65535.
- `CAREPULSE_PG_TEST_DATABASE`: exact `carepulse_notifications_test`.
- `CAREPULSE_PG_TEST_SCHEMA`: exact `carepulse_notification_tests`; never `public`.
- `CAREPULSE_PG_TEST_USERNAME`: restricted disposable role named `carepulse_test_...`.
- `CAREPULSE_PG_TEST_PASSWORD`: that local role's credential; never shared credentials.

Give that role access only to its disposable database/schema. Do not configure a
tunnel/forwarder to Supabase. The harness checks target strings before PDO creation,
then verifies the server-reported database, role, loopback address and schema before
any fixture mutation. The prepared schema must contain a marker table
`notification_test_environment` with `purpose='carepulse-notifications-disposable'`
and `user_id` pointing to a dedicated synthetic fixture user in that same schema.
No live user data or imported production data is acceptable. The schema, marker
and synthetic user must be provisioned under that separate approval, not by the test.

PDO connection failures use a generic message rather than printing credentials or
connection exceptions. The harness never falls back to application connections.
If the acknowledgement is absent, the prepared tests skip before connecting.
Only pure target-validation unit tests were run in Phase 4A.

## Prepared tests

`NotificationSchemaTest.php` checks actual catalog definitions, multiple NULL
slots, duplicate logical events, conflicting non-null dates and user-row locking
with two separate connections and `NOWAIT`. Mutating tests use transactions rolled
back in teardown, only in the separately approved disposable fixture. No mail is
sent. No schema creation, truncation, reset, migration or delete is performed.

These are schema/lock checks, not end-to-end service concurrency verification.
Before activation, an independently reviewed PostgreSQL Laravel harness must also
exercise the actual concrete stores and services. It must retain an equally strict
target/fixture guard before providers and test setup; do not simply remove the
normal test guard's PostgreSQL rejection. Required matrix:

1. Both legacy/generic execution orders and simultaneous separate workers using
   the same user, plus independent users. Assert at most one routine email/day.
   Verify the concrete store reads READ COMMITTED and rejects repeatable-read,
   serializable and unknown isolation levels before reserving, without changing
   connection settings. The pure isolation-level guard tests do not verify SQL.
2. Pause after each reservation commit and run the other sender; confirm it sees
   the reservation. Verify metadata checks before/after ledger migration with no
   failure-open path and restart after migration.
3. Inject preparation failure and verify safe release, backoff and three-attempt
   exhaustion. Verify legacy historical exception-class failures are not retried.
4. Fake SMTP acceptance followed by transport exception, tracking failure or process
   termination. Verify the committed reservation survives rollback/failure and no
   subsequent worker resends. Assert transport runs outside all transactions.
5. Confirm UTC half-open Malaysia-day boundaries, midnight during preparation,
   abandoned workers resuming after lease expiry, source removal, opt-out, changed
   address/verification, new records and changed intervals.
6. Exercise source ownership and stored JSON boolean alert queries; verify foreign
   key delete actions, indexes, nullable uniqueness, casts and separate default-off
   follow-up consent. Follow-up emails must remain impossible.
7. Inspect scheduled filters without running events; test batch cursor progress,
   wraparound, missed ticks and read-only dry-runs, with fake SMTP and an isolated
   cache. Run the existing database-backed health-update, assessment, auth,
   dashboard and education regressions only under approved isolated setup.

The current fake-persistence tests cover state transitions and explicit worker
interleavings only. They do not prove PostgreSQL transaction isolation, cross-table
serialization, real unique constraints or concurrent-process correctness.

For either mode, every existing test uses fully qualified fixture tables and rolls
back its transaction. There is no generic cleanup, schema drop, truncation, data
import or fixture provisioning inside this suite. Cloud mode never changes the
application connection, uses `postgres` only inside the separately approved
project, and does not set a persistent database search path.
