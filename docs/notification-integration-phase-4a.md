# CarePulse notification integration - Phase 4A

## State and activation boundary

Both `notifications.routine_delivery_enabled` and `routine_email_enabled` remain
false. No environment/configuration file was changed. Scheduled definitions were
added, but no scheduler was started and no live notification command was run.
Existing health-update scheduling remains at 08:00 Malaysia time. This document
supersedes the earlier deferred-bridge discussion in the Phase 2/3 reports.

## Database review and proposed migration plan

This is a review of repository migration definitions and models, not a live
inspection of Supabase. The actual database schema and migration history have
not been queried or verified in this phase.

Reviewed pending notification migrations:

1. `2026_10_31_000001_create_notification_deliveries_table.php`
2. `2026_11_01_000001_add_assessment_followup_consent_to_users.php`

The ledger's bigint foreign IDs match repository `users.id` and
`in_app_notifications.id` definitions. User deletion cascades; removing an in-app
notice nulls its nullable reference. Nullable modifiers precede `constrained()`.
The model's belongs-to relationships and integer/date/datetime casts agree with
those definitions. Ledger source type/ID is a validated polymorphic reference,
not a database foreign key; source ownership/removal is checked by the store.
The existing globally unique `in_app_notifications.prediction_result_id` remains
unchanged, and follow-ups leave that field NULL.

Unique `(user_id,type,deduplication_key)` prevents duplicate generic events;
unique `(user_id,email_slot_date)` prevents two non-null generic daily slots.
PostgreSQL's normal NULL-distinct semantics permit multiple unreserved rows.
Do not use `NULLS NOT DISTINCT`. Existing indexes cover retry state/time, user
history and source identifiers. The legacy table retains its cycle unique key
and user/sent-time index. Its new reservation lookup also reads attempt time and
fixed failure codes; a single user's typically small delivery history is scanned
under its user lock. No new index/migration is justified without measured load.

Laravel's PostgreSQL grammar maps unsigned integer declarations to signed SQL
types; application validation provides positivity/attempt bounds. Timestamps use
the application's existing UTC convention; slot dates represent Malaysia dates.
The consent migration adds a false-default boolean and nullable activation time,
without granting consent to existing accounts. No additional schema change is
needed for the compatibility correction.

The ledger migration does not declare Supabase Data API grants or row-level
security policies. Before application, the operator must review exposed schemas,
default grants, RLS and the Laravel connection role. Do not assume a migration-
created table receives the Table Editor's security defaults, or expose the ledger
to anonymous/API roles. Laravel user IDs and Supabase Auth identities must not be
assumed interchangeable when designing policies. No grant/policy change was made
without that deployment context. This is a migration/activation prerequisite; see
[Supabase RLS guidance](https://supabase.com/docs/guides/database/postgres/row-level-security).

Reference semantics: [PostgreSQL constraints](https://www.postgresql.org/docs/current/ddl-constraints.html).
This source review does not prove actual deployed constraints or concurrent SQL.

Future migration plan, requiring separate approval before any database access:

1. Designate the operator/scheduler host and pause all notification workers during
   deployment. Do not mix pre-correction workers with the new protocol. Keep both
   new gates false, and do not start another developer's scheduler.
2. Have the approved database operator inspect migration history and PostgreSQL
   catalogs read-only. Compare actual column types, foreign keys, unique/index
   definitions and names with the repository. Verify the seven routine-preference
   columns already reported as applied. Do not replay the October 21/22 migrations;
   the October 21 migration includes a historical health-record data update.
   Review Data API exposure and agree restricted grants/RLS before creating the
   ledger; do not grant public access to make an application query work.
3. Review a database backup/maintenance window with the operator. Foreign-key DDL
   can briefly lock referenced tables. Reconcile drift explicitly; do not silently
   drop conflicting tables, indexes or columns or edit applied migrations.
4. In the separately approved isolated PostgreSQL fixture first, apply/review only
   the two intended pending migrations, in date order, and run the prepared schema
   checks plus the service/concurrency matrix below. Never use shared records as
   fixtures. No provisioning/migration is included in the test harness.
5. Only after separate shared-database migration approval, apply the reviewed
   pending files in order. Do not run an unreviewed blanket migration batch. This
   phase provides a plan, not permission or an executed deployment command.
6. Verify catalogs and migration history read-only, confirm default-off consent,
   and restart old workers/processes so cached ledger-availability metadata cannot
   survive deployment. Keep new gates false. Prefer an approved roll-forward fix
   to destructive rollback if validation fails.
7. Approve dry-run reads, in-app activation, email activation and scheduler start
   as separate operational steps. No activation is implied by applying schema.

## Legacy and new email coordination

Both send paths take the same `users` row lock first. The generic path then locks
its ledger row; the legacy path locks its existing cycle row. Neither path locks
the other's delivery rows. Both consult the shared `emailSlotTaken()` policy while
holding the user lock. Under the intended PostgreSQL READ COMMITTED operation,
cooperating workers serialize reservation checks. The store reads the actual
PostgreSQL isolation level inside each transaction and fails closed unless it is
READ COMMITTED; it does not change session/connection settings. A repeatable-read
snapshot could otherwise miss the other table's newly committed reservation even
after waiting for the user lock. Concrete SQL and concurrent workers remain to be
verified against PostgreSQL, including this isolation rejection.

The shared check counts:

- Any non-null generic ledger date, including `sending`, `sent` and `uncertain`.
- Legacy sent markers in the half-open UTC interval for the Malaysia date.
- Legacy attempts during that interval unless explicitly marked as a known
  preparation failure/exhaustion or a cancellation before transport. Missing
  attempt times fall back to updated/created timestamps for conservative dating.

The legacy path excludes its own row when checking a retry. Its existing table's
attempt count, attempt time and error field are enough for a durable reservation:
no legacy schema migration or copied generic event is necessary. It increments
the attempt and clears the error in a short transaction, then commits before
rendering or SMTP. Generic delivery already uses the same reserve/commit pattern.

A read-only table-availability check allows legacy reminders to continue before
the additive ledger migration exists. Once the table exists it is consulted even
when new activation flags are later turned off. Metadata/query errors propagate
before sending; they do not silently bypass coordination. Stopping/restarting
workers during schema deployment avoids stale metadata caches.

Legacy eligibility, current interval/cycle calculation, historical-notice handling,
in-app key/content and email class/destination are preserved. Failure semantics
necessarily change for safety:

- Known rendering/preparation failures release the day and retry after 5 then 30
  minutes, with a hard three-attempt limit. Exhaustion uses `preparation_exhausted`.
- After preparation, recheck consent, verification, recipient, latest health record,
  interval/cycle, a 15-minute lease, and the Malaysia date before SMTP.
- A pre-transport eligibility change uses `cancelled_before_transport`, releases
  that day, and does not retry the cancelled cycle automatically.
- Any transport exception uses `transport_uncertain`. A failure to record success
  after possible SMTP acceptance leaves a durable attempt. Neither is automatically
  retried. Interrupted/error-null attempts and historical exception-class failures
  are also treated as ambiguous, not reclaimed for sending.
- Uncertain attempts reserve their original day, not every future day. A future
  genuinely new health-update cycle is a distinct event. There is no automatic
  historical backfill, uncertainty reset or resend.

Rendering and SMTP run outside transactions. Success/failure tracking runs in a
new short transaction, and matching attempt numbers prevent another worker's
state from being overwritten. Tests model worker interleavings; they are not
parallel PostgreSQL worker tests. A crash after SMTP acceptance cannot be made
exactly-once at the inbox; the conservative policy sacrifices automatic retry.
There is still a final-check-to-SMTP race for an opt-out or midnight transition.
Old versions that already sent without a committed marker cannot be reconstructed
retroactively; deploy without mixed old/new workers.

The first durable reservation wins the shared daily cap. In-app notices remain
independent. This does not implement the earlier proposed global priority selector:
a daily email sent before 08:00 can suppress that day's health-update email, while
the health-update in-app notice still appears. Review this email-priority policy
before activation. Assessment completion/password/verification mail is outside
this routine cap and remains unchanged.

Cross-table coordination relies on the shared user lock; there is no unique index
spanning both tables. Each table's existing unique constraints provide event
deduplication, and the ledger additionally protects generic daily reservations.
All senders must follow this protocol. Do not claim a database constraint alone
enforces a cross-table daily limit.

## Commands and scheduling preparation

New commands:

| Command | Purpose |
|---|---|
| `notifications:generate` | Bounded in-app generation after the generation gate opens. |
| `notifications:generate --dry-run` | Read eligibility candidates only; usable before activation. |
| `notifications:deliver` | Bounded pending/retryable email attempts and stale-row recovery after both gates open. |
| `notifications:deliver --dry-run` | Read candidate rows only; no rendering, reservations, recovery or SMTP. |

Both support positive `--user`, `--limit=1..500` (default 100), and nonnegative
`--after`. For generation, the cursor is a user ID; for delivery, a ledger ID.
Unscoped write runs rotate an automatic cursor through the existing cache store,
with a one-day cursor lifetime and wraparound after a short/empty batch. Explicit
cursors/user batches bypass automatic cursor writes. This avoids repeatedly
processing only the first users/rows. Dry-runs never write cache cursors or locks.
They are read-only, not connection-free: database reads require separate operator
approval on the shared system. Generation preview includes already-generated
eligible events; delivery preview lists processing candidates, not guaranteed sends.

Disabled write commands return before database/cache access. Delivery dry-run
reports `missing_schema` safely when the ledger is absent. Command output contains
aggregate counts/cursors, not addresses, medical values or exception/connection
details. Candidate counts are not counts of newly inserted notices or accepted
emails. Per-row failures are counted and returned as a failing exit status; durable
tracking still governs subsequent attempts.

New generation and delivery declarations run every minute in
`Asia/Kuala_Lumpur`, each guarded by its activation flags and
`withoutOverlapping(60)`. Filters reject both entries while the flags remain false.
The existing health-update entry remains daily at 08:00 with its existing overlap
protection. No scheduled event or live command was executed in this phase.

Catch-up is bounded by batch size plus the existing event windows: daily reminders
catch up only later on the same local day, monthly summaries only for the previous
completed month, follow-ups on days 7 through 14 exclusive, and education events
within seven days. Email processing retains the 24-hour event lifetime, three
preparation attempts/backoff, and non-retryable uncertainty. Old `sending` rows are
selected for safe state recovery; a dry-run does not recover them. Capacity and
cursor cycle time must fit these windows before activation.

Only one designated scheduler instance should eventually run the application's
minute scheduler tick. Other developer laptops/hosts must not run it. Do not start
it merely to inspect the definitions: it could also run existing health reminders.
Cache overlap locks are advisory, expire after 60 minutes for the new entries,
and are not the database's final event protection. This phase deliberately does
not assume a shared Redis/database cache or add `onOneServer()` blindly. If multiple
scheduler hosts are later approved, first verify a supported shared atomic cache
and use Laravel's single-server scheduling facilities. See
[Laravel scheduling](https://laravel.com/docs/13.x/scheduling).

## Consent and UI review

Existing daily time, monthly and education controls remain visible/saved as before.
Follow-up consent remains separately labelled, default false, server-timestamped,
and in-app only. Its control becomes visible only with routine generation readiness;
the controller rejects that field while inactive, so ordinary preference saves
remain compatible with the unapplied migration. New consent is never inferred from
old settings or a missing timestamp. The existing isolated preference tests cover
these rules, timestamp tampering, enable/disable/reenable and unrelated settings.
No UI, prediction thresholds, model or education-management changes were needed.

## Verification boundary and change manifest

The selected suites use SQL-throwing connectors, an Eloquent resolver that rejects
connections, fake persistence and fake/array mail. No database was created or
connected to. The standard application test guard was not changed. Database-backed
legacy tests were updated for the conservative uncertainty policy but not executed,
because their setup applies migrations. The separately prepared PostgreSQL tests
were not executed. See `web/tests/Postgres/README.md` for their prerequisites and
the remaining full-service concurrency matrix.

Modified files:

- `web/app/Services/HealthUpdateReminderService.php`
- `web/app/Services/NotificationDeliveryStore.php`
- `web/app/Services/RoutineNotificationGenerator.php`
- `web/routes/console.php`
- `web/tests/Feature/HealthUpdateReminderTest.php`
- `web/tests/Support/InMemoryNotificationDeliveryStore.php`
- `docs/notification-delivery-infrastructure.md`
- `docs/routine-notification-generation.md`

New files:

- `web/app/Services/HealthUpdateReminderStore.php`
- `web/app/Services/RoutineNotificationRunner.php`
- `web/app/Console/Commands/RoutineNotificationCommand.php`
- `web/app/Console/Commands/GenerateRoutineNotifications.php`
- `web/app/Console/Commands/DeliverRoutineNotifications.php`
- `web/tests/Feature/NotificationCoordinationTest.php`
- `web/tests/Feature/RoutineNotificationCommandTest.php`
- `web/tests/Support/InMemoryHealthUpdateReminderStore.php`
- `web/tests/Support/DatabaseFreeNotificationTestCase.php`
- `web/tests/Support/IsolatedPostgresTarget.php`
- `web/tests/Unit/IsolatedPostgresTargetTest.php`
- `web/tests/Unit/NotificationReservationIsolationTest.php`
- `web/tests/Postgres/NotificationSchemaTest.php`
- `web/tests/Postgres/README.md`
- `docs/notification-integration-phase-4a.md`

Final checks on 1 November 2026: **173 selected tests passed, 1,567 assertions**.
The suites were `TestEnvironmentSafetyTest`, `IsolatedPostgresTargetTest`,
`RoutineNotificationPreferenceTest`, `NotificationDeliveryInfrastructureTest`,
`RoutineNotificationGenerationTest`, `NotificationCoordinationTest` and
`RoutineNotificationCommandTest` and `NotificationReservationIsolationTest`.
No database connections were opened; mail was
fake/array only. An initial command-test failure came from trying to mass assign
the fixture's non-fillable `created_at`; the fixture now uses `forceFill`, and the
full selected run passed. There are no unresolved failures in the executed suites.

Syntax, formatting, diff checks and the Vite frontend build passed. The four
prepared PostgreSQL schema/lock tests and migration-backed regression suites were
not executed. PostgreSQL provisioning/schema application, service concurrency,
actual Supabase schema/grants/RLS inspection and future activation remain subject
to separate approval. The default flags remain false, the environment fingerprints
are unchanged, shared Supabase was untouched, and no migration, real email,
live notification command, scheduler start, commit or branch change occurred.
