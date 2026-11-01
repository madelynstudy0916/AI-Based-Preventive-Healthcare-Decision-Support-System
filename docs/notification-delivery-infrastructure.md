# CarePulse routine delivery infrastructure — Phase 2

## Activation boundary

For the current Phase 4A coordination correction, prepared commands and remaining
activation blockers, see [notification-integration-phase-4a.md](notification-integration-phase-4a.md).
Its compatibility design supersedes the historical deferred-bridge section below.

Phase 3 generation, presentation and dedicated in-app follow-up consent are
described in [routine-notification-generation.md](routine-notification-generation.md).
The Phase 2 safety and legacy email activation blockers below still apply.

`web/config/notifications.php` defaults both `routine_delivery_enabled` and
`routine_email_enabled` to `false`. The service returns before touching storage
when its gate is closed. No HTTP route, scheduler entry, command or model event
invokes the new service. Existing assessment and health-update delivery paths are
unchanged. This phase adds neither due-event generation nor reminder schedules.

Do not enable either gate until the new migration has been reviewed and separately
approved for application. Keep email disabled until the legacy coordination bridge
below has also been implemented and verified. No environment-file changes are needed.

## Service contract

`NotificationDeliveryService::create($user, $type, $key, $sourceType, $sourceId)`
reserves one event and creates its generic in-app notice. Supported types are
`daily_activity_reminder`, `monthly_health_summary` and `education_update`.
`sendEmail($user, $deliveryId)` separately attempts a generic notification email.
These are infrastructure entry points, not an implementation of activity content,
monthly summaries, education publication fan-out, or high-likelihood follow-ups.

Callers must supply stable, non-sensitive event identifiers, for example:

| Type | Event key example |
|---|---|
| Daily activity | `day:2026-11-01` |
| Monthly summary | `month:2026-10` |
| Education | `article:42` |

Use the same key for reruns, retries and changes to a preferred reminder time.
Keys cannot contain spaces, email addresses or free text. Never encode medical
values into a key. Source references are optional paired identifiers:
`health_record` or `educational_article` plus a positive ID. No payload/JSON metadata
column exists in the delivery ledger. Health-record references are user-scoped;
education references reuse the existing published/preference scopes. A key cannot
be rebound to a different source. Republishing/version policy remains a Phase 3 decision.

Each operation re-fetches and locks the user. Consent, verified email and ordinary
user eligibility are checked from that fresh record. Missing/unavailable sources
block creation or cancel a pending email. Eligibility and the recipient address
are checked again after rendering, immediately before transport. An opt-out that
occurs after SMTP starts cannot recall an already in-flight message.

## Persistence and duplicate prevention

The additive migration creates only `notification_deliveries`:

- User foreign key; type; stable deduplication key; optional source type/ID.
- Nullable in-app notification foreign key, in-app state and creation timestamp.
- Email state, attempt count, last attempt, next eligible attempt, sent/failed times.
- Allowlisted failure code and a nullable Malaysia-calendar email slot date.
- Normal creation/update timestamps stored using the application's existing UTC convention.

Constraints and indexes:

- Unique `(user_id, type, deduplication_key)` — one event of each type per user/key.
- Unique `(user_id, email_slot_date)` — one reserved generic routine email per user/local day.
  PostgreSQL's normal nullable uniqueness permits multiple rows with no reserved date.
- Index `(email_state, next_attempt_at)` for future bounded retry selection.
- Index `(user_id, created_at)` and `(source_type, source_id)` for lookup/review.
- User deletion cascades; deletion of the associated in-app notice nulls its reference.

The existing `in_app_notifications` table retains its user/key unique constraint.
Its deterministic key is `routine:{type}:{sha256(event-key)}` and fits the existing
190-character limit. `prediction_result_id` is never populated by this service,
preserving its existing global uniqueness rule. No historical migration is changed.

The store isolates short transactions and ownership-scoped queries. User-row locks
serialize cooperating operations; database uniqueness is the final constraint.
Email entry rejects an already-open outer transaction. Rendering and transport
both run after the reservation transaction commits.

Presentation is supplied by the protected `contentFor(NotificationDelivery)` hook,
returning `NotificationContent` (title, message, application-generated action URL).
The store uses that content for the in-app notice; email preparation uses its URL.
All current generic notices fall back to the notification centre, not profile
preferences. No URL is accepted from a request or event key. Future approved
implementations can select existing named routes for activity/home, monthly
reports, an owned assessment report, or a published education article. They must
keep ownership/publication checks and generic email wording. Higher estimated risk
follow-ups remain unsupported until their consent, content and type are approved.
No destination hook implements due-event generation or changes article management.

## Email states and recovery

| State | Behaviour |
|---|---|
| `pending` | Eligible for a first attempt after approval and daily-slot checks. |
| `sending` | Attempt durably reserved; concurrent calls cannot send it again. |
| `sent` | Transport call returned successfully; not proof of inbox receipt. |
| `retryable` | Rendering/preparation failed before transport; retry after backoff. |
| `failed` | Three preparation attempts exhausted; no automatic retry. |
| `uncertain` | SMTP call threw, or a reservation was interrupted; no automatic retry. |
| `cancelled` | Consent, verification, recipient or source became ineligible before transport. |
| `expired` | Pending/retryable event is at least 24 hours old; no automatic send. |

Preparation backoff is five minutes after attempt one and thirty minutes after
attempt two. At most three attempts are permitted. A known preparation failure
releases its daily slot. Sent/uncertain outcomes retain the slot for that local day.
Only fixed codes (`preparation_failed`, `transport_uncertain`, `interrupted`,
`attempt_limit`, `not_eligible`, `delivery_disabled`, `event_expired`) are stored,
never exception text or SMTP credentials.

A `sending` reservation at least fifteen minutes old, without an attempt time,
without a slot date, or for a previous Malaysia date becomes `uncertain` when
inspected again. These checks run again after preparation, before transport. Both
activation gates are also rechecked there; disabling a gate cancels the attempt
and releases its slot. A reservation is never reclaimed for automatic
resending. If final tracking fails after transport, the error propagates and the
durable reservation remains; a later inspection follows this same safe recovery.
Uncertain outcomes require operator review rather than a blind retry or reset.
No exactly-once SMTP/inbox guarantee is claimed.

Pending/retryable work expires at 24 hours from creation (also fail-closed if its
creation timestamp is missing), independently of attempt count or backoff. This
conservative infrastructure limit prevents stale backlog delivery; any future
type-specific lifetime requires review. Terminal records are retained for audit.
Recovery/expiry is lazy: it runs when a row is inspected. No cleanup scheduler is
added in Phase 2. An untouched abandoned row can remain labelled `sending`, but
its dated slot cannot block future Malaysia days. Future bounded recovery selection
must inspect old reservations without invoking transport. There remains an
unavoidable pause/race between the final check and SMTP: opt-out or midnight after
that check cannot recall an in-flight send. Do not describe this as an atomic
consent or actual-send-calendar-day guarantee.

## Proposed cross-type policy and required legacy bridge

Proposed routine priority, for review before Phase 3: health-update reminder,
monthly summary, education update, then daily activity reminder. Existing
assessment completion/verification/password emails remain transactional and outside
the routine cap. A future coordinator must determine due events and select the
highest-priority eligible email before attempting lower priorities. In-app notices
are independent of the one-routine-email-per-Malaysia-day cap. Decide explicitly
whether lower-priority events expire, defer, or appear in-app only; daily reminders
should not accumulate into an old-reminder backlog. Follow-up consent/priority is
not assigned by this phase.

The new store reads legacy `health_update_reminder_deliveries.email_sent_at`, so it
will not send after a recorded health-update email that day. The existing
`HealthUpdateReminderService` does not read the new ledger. Consequently this check
alone does NOT enforce the global cap in the opposite order. New email activation
is blocked by default pending this dependency; the legacy service was not modified.

## Phase 2 review: legacy compatibility correction deferred

A symmetric new-ledger lookup inside the existing legacy user lock would block
the straightforward new-then-legacy order. It is insufficient for safe activation:

- Legacy SMTP executes inside the transaction holding the user/delivery locks.
  A process failure after SMTP acceptance can roll back the attempt and sent marker,
  allowing a later duplicate. A reverse lookup cannot recover a rolled-back marker.
- Legacy transport exceptions set `email_failed_at` but remain retryable without a
  bound or distinction between preparation and uncertain acceptance. The generic
  store only checks legacy **sent** times, so failed/uncertain attempts are not a
  shared reservation. Even legacy-then-generic can therefore exceed the intended cap.
- Legacy timestamps/day checks use the batch's supplied `$at`, potentially stale
  across midnight, rather than the actual transport time. A simple reverse lookup
  would not establish a consistent boundary.
- With cooperating workers, both paths take the user row first. Generic operations
  then lock their delivery row; legacy locks its own delivery row and sends while
  still holding both locks. Separate connections, rollback and long SMTP waits
  require PostgreSQL tests; the in-memory store does not emulate these semantics.

The existing legacy service remains byte-for-byte unchanged to preserve its
working behaviour. No partial bridge is represented as a complete correction.
The smallest *sufficient* bridge needs review/approval for these legacy changes:

1. Keep legacy eligibility, interval/cycle calculation, content and existing tracking.
2. Under the same user-first lock order, reserve a durable shared ledger event/day
   for the legacy cycle, and commit **before** SMTP. Do not call generic `sendEmail`
   from the existing legacy transaction: it deliberately rejects outer transactions.
   Recheck eligibility/recipient after preparation. Record legacy/new outcomes
   together in a subsequent short transaction; keep post-transport failure uncertain
   and non-retryable, with no historical backfill/resend. This changes existing
   failure/retry semantics and is outside a lookup-only compatibility correction.
3. Have future routine selection honour the agreed health-update priority before a
   lower-priority slot is consumed, including reminder times earlier than 08:00.
4. Test both execution orders and simultaneous workers against isolated PostgreSQL.
   This requires separate approval to provision/use an isolated PostgreSQL test
   database and apply schema there. Current instructions prohibit migrations and
   the existing safety guard intentionally rejects PostgreSQL. Do not loosen it or
   substitute shared Supabase. A separately reviewed fail-closed PostgreSQL harness
   and legacy regression fixtures are prerequisites for implementing this bridge.

## Schema review (no migration executed)

The proposed migration uses Laravel 13 Blueprint methods supported by the installed
PostgreSQL grammar. Nullable modifiers precede constrained foreign keys. `users.id`
and `in_app_notifications.id` are existing bigint IDs; the ledger uses matching
foreign IDs and correct `cascadeOnDelete` / `nullOnDelete` relationships. Model
timestamps and date-only slot casts match those columns and the existing UTC
storage convention. No additional table or column is needed for the review fixes.

The event unique constraint is non-null and scoped by user/type/key. The date unique
constraint covers only the generic ledger, not legacy rows. PostgreSQL's default
unique semantics treat NULLs as distinct, so multiple unreserved rows are intended;
do not change this constraint to `NULLS NOT DISTINCT`. See
[PostgreSQL constraints](https://www.postgresql.org/docs/current/ddl-constraints.html)
and [Laravel 13 migrations](https://laravel.com/docs/13.x/migrations).
Existing event/day indexes support scoped lookup and the retry index supports state
selection. PostgreSQL does not give unsigned integer columns a nonnegative check;
positive source IDs, allowlisted states and the three-attempt bound are enforced by
the service, not new database CHECK constraints. Ownership of the in-app foreign key
also depends on the scoped store. These are source/grammar findings, not a claim
that constraints, relationships or concurrent transactions were exercised in PostgreSQL.

## Verification boundary

Phase 2 tests use the Phase 1 guard, block SQL connections, fake mail/notifications
and use an in-memory persistence fake. They exercise real service state transitions,
key generation, fresh-user eligibility, recipient rechecks, bounded retries, crash
recovery, generic email rendering and HTML layout/form contracts. They do not run
migrations or create a database.

Still required before activation, in a separately provisioned isolated PostgreSQL database:

- Apply/review the additive schema and verify actual foreign keys, indexes, nullable
  daily uniqueness and event-key uniqueness across users/types.
- Exercise the concrete store, source ownership/publication queries, transaction
  rollback and concurrent workers using separate connections.
- Verify that SMTP is outside all transactions and that a post-acceptance database
  failure cannot trigger another send.
- Verify both legacy/new execution orders and local-midnight daily-slot boundaries.
- Verify retry slot release allows multiple NULL dates, while equal non-null dates
  conflict; exercise 24-hour expiry and stale leases using separate worker sessions.
- Pause a worker after preparation, recover its stale lease elsewhere, then resume
  it; test post-SMTP tracking failure, process termination and rollback independently.
- Run the existing database-backed assessment, reminder, authentication, education
  and dashboard regression suites after authorising their isolated setup.

Shared Supabase records must never be used as test fixtures. Do not infer PostgreSQL
concurrency correctness from the in-memory service tests or from SQLite.
