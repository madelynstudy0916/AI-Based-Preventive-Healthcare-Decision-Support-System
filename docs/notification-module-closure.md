# CarePulse notification module closure

Prepared on 1 November 2026, branch `feature/routine-notifications`.
Implementation is frozen for review. No essential application correction was
established by this inspection or the safe regression run, so no working source,
configuration, migration, UI or partner module was changed. This closure task adds
only this report and `notification-closure-preflight.sql`. Earlier uncommitted
test/bootstrap/cloud-harness work is preserved. Historical local/cloud fixture
plans are not instructions to create a database/project for this closure.

**Status: implementation complete; shared-database integration and live acceptance
not yet verified.** Both routine flags remain false. No connection, SQL, migration,
backup/export, account edit, email, scheduler or Git mutation was performed.

## Implemented behaviour

| Function | Existing implementation and demonstration rule |
|---|---|
| Assessment completion | Existing in-app notice and independently reserved assessment email; prediction thresholds/model unchanged. |
| Health-update reminders | Existing 7/14/30-day intervals, cycle deduplication, in-app notice and email; selected interval/settings preserved. |
| Preferences | Daily time in Malaysia wall-clock `HH:mm`; daily/monthly/education toggles; server activation timestamps; invalid times and submitted timestamps rejected. |
| Daily activity | General activity wording, verified non-admin users, opted in before the due time; at most one event per Malaysia date even after a time change. No previous-day catch-up. |
| Monthly summary | Previous completed Malaysia month, owned records/results only, counts and missing-history caveats; no clinical trend claim. Consent must precede that month's start. One event per summarized month. |
| Higher estimated likelihood follow-up | Separate default-off consent, qualifying recorded alert and real model result after consent; due from assessment +7 days up to but excluding +14 days. One follow-up per prediction, in app only; `prediction_result_id` on the new notice stays NULL. |
| Education update | Reuses existing published/preference scopes; publication after consent and within the last seven days. Article ID plus publication timestamp deduplicates events; republishing with a new timestamp is a new event, ordinary edits are not. |
| Presentation/access | Daily links to authenticated home, monthly/follow-up to dated reports, education to its article. Notification reads are scoped to the authenticated user; linked controllers retain their existing authorization. |
| Email safety | Durable reservation before transport; SMTP outside reservation transactions; fresh opt-out/verification/source checks. Known rendering failures release slots with bounded retry; possible acceptance stays uncertain and is not automatically resent. Subjects/logs avoid medical payloads. |
| Scheduler preparation | Routine generate/deliver definitions every minute, Malaysia timezone, bounded batches/cursors and overlap locks; disabled by the gates. Existing health reminders retain 08:00 Malaysia scheduling. Nothing was started. |

Legacy and generic senders acquire the same user row first, then their own delivery
row, and consult both ledgers under PostgreSQL READ COMMITTED. Generic email-slot
uniqueness alone does not constrain the legacy table. Thus cross-type protection
depends on cooperating versions of both senders and actual locking/isolation.
Assessment-completion mail is intentionally outside the routine daily cap. Routine
types and health-update mail use the first reserved slot; there is no strict
health-update/monthly/daily priority. Agree this behaviour before email activation.

## Evidence actually obtained

The closure run passed **293 tests / 1,794 assertions**, with the process-only,
no-Dotenv bootstrap, SQL-throwing connectors, a rejecting Eloquent resolver,
synthetic objects, fake/array mail and blocked HTTP. No database was created,
opened or migrated, including SQLite. Command tests invoke only the fake test
application; they are not live operational command runs.

Selected suites: `ProcessOnlyTestEnvironmentTest`, `TestEnvironmentSafetyTest`,
`IsolatedPostgresTargetTest`, `ApprovedSupabaseTestTargetTest`,
`NotificationReservationIsolationTest`, `ProcessOnlyNotificationBootstrapTest`,
`AssessmentNotificationRegressionTest`, `RoutineNotificationPreferenceTest`,
`NotificationDeliveryInfrastructureTest`, `RoutineNotificationGenerationTest`,
`NotificationCoordinationTest`, `RoutineNotificationCommandTest`.

Reproduce only this explicit selection from `web`, using the installed PHP binary:

```powershell
php vendor/bin/phpunit --bootstrap tests/bootstrap-notifications.php --do-not-cache-result --stop-on-error --stop-on-failure tests/Unit/ProcessOnlyTestEnvironmentTest.php tests/Unit/TestEnvironmentSafetyTest.php tests/Unit/IsolatedPostgresTargetTest.php tests/Unit/ApprovedSupabaseTestTargetTest.php tests/Unit/NotificationReservationIsolationTest.php tests/Feature/ProcessOnlyNotificationBootstrapTest.php tests/Feature/AssessmentNotificationRegressionTest.php tests/Feature/RoutineNotificationPreferenceTest.php tests/Feature/NotificationDeliveryInfrastructureTest.php tests/Feature/RoutineNotificationGenerationTest.php tests/Feature/NotificationCoordinationTest.php tests/Feature/RoutineNotificationCommandTest.php
```

PHP syntax passed for 34 notification/application/test-support files. Pint passed
for those files and the 12 selected test files. Diff whitespace checks passed.
No frontend files changed; no build was needed or run. No `composer test`, full
suite, migration-backed test, integration test, live Artisan command or scheduler
event was executed. `NotificationTest`, `HealthUpdateReminderTest`,
`EmailDeliveryTest` and broader database-backed regressions remain unexecuted in
this closure. The focused assessment tests cover notification payloads/deduplication,
not assessment-email persistence on PostgreSQL.

Fake-store interleavings do **not** verify real SQL constraints, JSON alert queries,
transaction commits, crashes, PostgreSQL row locks or simultaneous workers. The
prepared PostgreSQL schema test was not run. No new database/project is proposed
for this closure. Record concurrency as unverified; do not use the shared database
for destructive or concurrent automated fixture tests.

## Minimum shared-database preflight — approval required, not executed

Use [notification-closure-preflight.sql](notification-closure-preflight.sql) only
after explicit read-only access approval. Independently confirm the existing
CarePulse Dashboard project with both developers; never infer identity from a
project label, URL guess or a database named `postgres`. The script reads catalog
metadata and migration names/batches only, in a read-only transaction. It includes
relation identities, columns/defaults, foreign keys, indexes, effective table/
sequence privileges, RLS policies, default ACLs and Data API schema settings.
It reads no user/health/article contents and no credential settings.

The script assumes `public`; stop if the application schema, migration repository
or types differ. Dashboard `current_user`/search path are not the Laravel role/path.
The operator must independently confirm the application's existing role and schema
without sharing credentials or opening environment files here. Confirm Data API
exposed schemas in Dashboard too: absent SQL settings do not prove non-exposure.

Repository inventory contains 20 migration files. The two intended pending files:

1. `2026_10_31_000001_create_notification_deliveries_table.php`
2. `2026_11_01_000001_add_assessment_followup_consent_to_users.php`

**Actual pending/unrelated migrations are unknown until the approved history
query.** The SQL compares all 20 repository names with history, flags database-only
names and duplicate history entries. Verify the October 22 seven preference columns
already reported as applied. Do not replay older files: the October 21 frequency
migration also updates existing health records. Missing older history/prerequisites
or existing ledger/consent objects without matching history require reconciliation,
not an automatic migration or a fabricated history entry.

## Exact migration scope and shared-module impact

The first migration creates `notification_deliveries`: bigint sequence primary key;
required `user_id`, `type` (48), `deduplication_key` (190); nullable `source_type`
(32)/bigint `source_id`; nullable `in_app_notification_id`; state strings (16)
default `pending`; smallint attempts default 0; nullable creation/attempt/retry/
sent/failure timestamps and failure code (32); nullable `email_slot_date`; ordinary
created/updated timestamps. PostgreSQL unsigned declarations become signed types.

Foreign keys: `user_id -> users.id ON DELETE CASCADE` and nullable
`in_app_notification_id -> in_app_notifications.id ON DELETE SET NULL`. No new
prediction/article/health-record FK is added; source availability/ownership remains
an application check. Unique constraints are named `notification_delivery_event_unique`
on `(user_id,type,deduplication_key)` and `notification_delivery_email_day_unique`
on `(user_id,email_slot_date)`. Ordinary PostgreSQL NULL-distinct semantics allow
multiple unreserved rows. Three indexes cover `(email_state,next_attempt_at)`,
`(user_id,created_at)` and `(source_type,source_id)`; primary/unique keys also create
indexes. No `NULLS NOT DISTINCT` change is intended.

The second migration adds only `users.assessment_followups_enabled` (boolean,
NOT NULL, default false) and nullable timestamp `assessment_followups_enabled_at`.
Existing accounts read false/NULL; no existing account is opted in. Migration
history gains the corresponding entries. No existing health, prediction, article,
authentication or legacy notification rows are updated/deleted. Adding user columns
and FKs can nevertheless lock shared tables and briefly block Wei Quan's requests.

Older code can ignore the new table/columns; existing inserts receive false/NULL
defaults. This is source-level compatibility, not proof against schema drift,
custom SQL using positional inserts, grants, triggers or RLS. No diet/exercise
recommendation, education publication, authentication or admin logic is changed.
Keep both developers' sender code versions coordinated before any future email use.

Neither migration secures Supabase Data API exposure. **Do not run the commands if
the creating role's default grants would expose an unprotected ledger.** Agree
ledger-only grants/RLS first; if additional DDL is needed, obtain its exact separate
approval before migration, with protection in the same transaction as creation.
Do not change default grants or existing module policies globally. An owner/BYPASSRLS
Laravel role and a non-owner role need different RLS treatment; Laravel numeric
user IDs must not be equated with Supabase Auth UUIDs. Do not guess a policy.

## Backup/recovery and controlled commands — not executed

Backup readiness is **unconfirmed**. Both developers must name the operator, agree
a quiet window, stop competing migration/notification workers, and verify a fresh
complete backup/export covering both modules, schema, sequences and migration
history. Keep it encrypted outside the repository; do not print/import production
records. Verify completeness and the documented recovery operator/procedure.
No restore rehearsal was performed, so recoverability is not demonstrated here.
Free-plan projects should maintain exports; do not assume a usable daily backup or
PITR entitlement. See [Supabase backup guidance](https://supabase.com/docs/guides/platform/backups).

Only after joint approval, successful preflight, backup readiness, safe ledger
exposure and confirmed existing nonempty migration history, an approved operator
may run these **two file-scoped commands**, from `web`, using the existing application
connection. The installed Laravel command honours explicit file paths. No DB/URL/
environment override, `--seed`, schema import, blanket migration or reset is used.
Normal Artisan startup uses the application's existing configuration; these commands
were not invoked or used to inspect environment files during preparation.

```powershell
php artisan migrate --path=database/migrations/2026_10_31_000001_create_notification_deliveries_table.php --force
if ($LASTEXITCODE -ne 0) { throw 'Stop: ledger migration failed; inspect before proceeding.' }

php artisan migrate --path=database/migrations/2026_11_01_000001_add_assessment_followup_consent_to_users.php --force
if ($LASTEXITCODE -ne 0) { throw 'Stop: consent migration failed; inspect before proceeding.' }
```

These commands are conditional instructions, not permission. Both flags must be
false before and after each command. No concurrent operator or worker may migrate.
If history/schema/security prerequisites fail, do not run even a scoped command:
Laravel can initialize migration infrastructure on an empty target. If an object
already exists or a command fails, stop and inspect; do not drop, replay, edit
history, run `down()` or execute rollback/reset commands. The two commands are not
one atomic batch. Re-run approved read-only catalog/history checks after success,
including API exposure, types, defaults, index/FK definitions and NULL uniqueness
definition. This is schema inspection, not a write-based concurrency test.

Restart any resident old application/notification processes only with coordination;
the store caches ledger availability per instance. Do not start a scheduler as part
of restart. For a failure after commit, keep delivery off and agree a roll-forward
correction; a destructive rollback or full restore needs separate shared-system
approval and must account for Wei Quan's intervening work.

## One-account acceptance checklist — separately approved operations only

Choose one existing verified non-admin account controlled by the tester; record its
ID privately. Do not assume the application's special/demo account can qualify for
follow-ups: test/demo model versions are deliberately excluded. All account writes
below need approval. Use genuine user opt-in through preferences; never edit dates,
health measurements, recorded alerts, verification or activation timestamps to
make an event eligible. No deletion-based cleanup is part of acceptance.

Immediately after migration, with both gates false, inspect the signed-in centre,
existing reports and normal preferences; save time/toggles only if approved and
confirm they persist. Follow-up consent must remain hidden/rejected while inactive.
For approved read-only previews, replace `ACCOUNT_ID` with that positive ID:

```powershell
php artisan notifications:generate --dry-run --user=ACCOUNT_ID --limit=1 --after=0
php artisan notifications:deliver --dry-run --user=ACCOUNT_ID --limit=100 --after=0
php artisan health-reminders:dry-run --user=ACCOUNT_ID
```

Dry-runs are database reads, so they were not executed now. Candidate counts are
not counts of newly created/sent notices; repeated previews may list the same event.

Real new in-app generation needs **separate activation/write approval**. There is
no per-account activation flag: the delivery gate is global. Before enabling it,
both developers must ensure all scheduler/cron/task/queue runners remain stopped;
keep routine email false and run only `notifications:generate --user=ACCOUNT_ID
--limit=1 --after=0` manually. Never omit `--user`. Do not run delivery commands.
Follow-up consent becomes visible only when that gate is active. Restore both gates
false at the agreed end of the controlled check. No activation is performed here.

| Check | Minimal concrete action and expected result | Availability without fabricated dates |
|---|---|---|
| Daily | Opt in and select a future Malaysia time. Preview before/after it, then generate manually twice. One day key/notice; changing the time and rerunning does not add another for that date. Open home link. | Next selected time with consent already active; if today's time passed before opt-in, wait until tomorrow. |
| Monthly | Opt in. At an eligible month boundary, generate twice; inspect previous-month label, owned counts, missing-data caveats and report link. One month key. | Consent must be at/before the summarized month's start. Opting in mid-November first permits the December summary in January, unless already eligible from genuine earlier consent. No historical backfill for newly opted-in users. |
| Education | Opt in before an ordinary matching publication approved by Wei Quan. Generate twice within seven days: one article/publication key and correct article link. Unpublished/nonmatching content yields no notice. | Immediately only if an eligible existing publication is genuinely after consent and still within the window; otherwise wait for normal publication. Do not publish/edit/unpublish production articles solely to force a test. |
| Follow-up consent | While inactive, confirm no toggle/accepted submission. After approved in-app activation, opt in explicitly; confirm independent server timestamp and no implied general-reminder consent. | Consent UI/save can be checked immediately after separate activation, not migration alone. |
| Follow-up generation | A naturally qualifying real assessment after consent must have the recorded alert and owned source. Generate at day 7, repeat, open dated report. One follow-up, NULL `prediction_result_id`, `in_app_only`, no mail. | Day 7 to before day 14; a qualifying result is not guaranteed. Do not alter model thresholds/inputs/results or replay an old assessment to force it. |
| Opt-out | Disable each preference through the UI, preview and generate for the account again. No new notice for disabled types; existing history remains. Re-enable only by genuine consent; same event must not duplicate. | Immediately for preference saving; generation checks after approved activation. No email-send test is needed. |
| Duplicates | Compare the account's centre/history and ledger identifiers before/after two sequential scoped runs. Daily/monthly/article/prediction keys remain single. | As each event naturally becomes eligible. Sequential repetition does not prove concurrent-worker safety. |
| Existing assessment | Inspect an existing owned completion notice and its report link immediately. A new genuine assessment should create one completion notice and assessment-mail tracking entry. | New submission invokes existing assessment email regardless of routine gates: do not submit until separate real-email approval, or an approved process-only fake transport test. No SMTP change is proposed. |
| Health-update reminder | Inspect saved interval and scoped dry-run. After the latest genuine submission reaches 7/14/30 days, verify one notice per cycle and the update link. | Due accounts can preview immediately. `health-reminders:send --user=ACCOUNT_ID` sends existing email regardless of new gates and requires separate approval; never run it for an in-app-only check. |

For acceptance evidence, use the designated account's UI and an approved owner-scoped
metadata read (IDs, event keys, states/counts only). Do not collect other users'
medical information or mail addresses. Any real-mail check must separately name
the account, message type and maximum attempts. Simulated SMTP failures/crashes or
concurrent workers belong only in an authorized isolated fixture, not shared data.

## Closure decisions and limits to record

- **User approval:** read-only preflight first; then, conditionally, the two scoped
  migrations plus any specifically reviewed ledger-only security DDL; then designated
  account preference writes/manual in-app activation. Email and scheduler permission
  are separate and are not requested implicitly by migration approval.
- **Wei Quan's agreement:** project identity, backup/recovery/window, actual schema
  and unrelated history, shared role/RLS compatibility, deployed sender versions,
  publication/republish semantics, first-reservation email priority and any future
  single scheduler owner. Do not alter his modules to satisfy a notification test.
- **Documented limitations:** no real PostgreSQL integration/concurrency proof;
  no verified restore; cloud quota/connectivity not inspected; live email acceptance
  not tested; daily catch-up ends at local midnight; follow-up/education windows
  expire at seven days; summaries require full-month consent; pending generic mail
  expires after 24 hours, so priority/rate limits can suppress a mail while its
  in-app notice remains. There is no transactional exactly-once guarantee with SMTP:
  uncertainty is deliberately retained without automatic resend.
- **Future scheduling, only if explicitly approved:** one named host/operator for
  both developers, no second laptop cron/task/scheduler, compatible code and cache
  locks, verify READ COMMITTED and grants. Overlap locks are supplementary; concrete
  database constraints and cooperating user locks are the final intended protection,
  still unverified here. Missed daily dates and expired windows are not backfilled.
- **Monitoring/disable:** inspect counts/states/failure codes, not medical payloads.
  Disable both routine gates and stop the designated routine worker on abnormal
  duplicates/failures; do not clear reservations or resend `uncertain` work. The
  gates do not disable legacy health reminders/assessment mail, so stopping those
  workers requires an explicit shared-system decision. Disabling cannot recall
  already accepted/in-flight email. Preserve ledger/history for investigation.

Practical completion order: approve the metadata preflight; review the actual result
and backup/access-control readiness together; jointly approve/apply only the two
migrations; verify schema; approve one-account checks without scheduling/bulk mail;
record naturally delayed cases as pending or demonstrated by synthetic tests;
sign off the FYP implementation with the above limits. If real PostgreSQL or delayed
checks cannot be completed, close as **implemented with explicitly unverified live
integration**, not as fully production/concurrency verified. No additional feature
development or testing infrastructure is proposed.
