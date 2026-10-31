# CarePulse routine delivery infrastructure — Phase 2

## Activation boundary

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

Preparation backoff is five minutes after attempt one and thirty minutes after
attempt two. At most three attempts are permitted. A known preparation failure
releases its daily slot. Sent/uncertain outcomes retain the slot for that local day.
Only fixed codes (`preparation_failed`, `transport_uncertain`, `interrupted`,
`attempt_limit`, `not_eligible`) are stored, never exception text or SMTP credentials.

A `sending` reservation older than fifteen minutes (or without an attempt time)
becomes `uncertain` when inspected again. It is never reclaimed for automatic
resending. If final tracking fails after transport, the error propagates and the
durable reservation remains; a later inspection follows this same safe recovery.
Uncertain outcomes require operator review rather than a blind retry or reset.
No exactly-once SMTP/inbox guarantee is claimed.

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

Minimal proposed compatible change, requiring review:

1. Keep legacy eligibility, interval/cycle calculation, content and existing tracking.
2. While holding the same existing user-row lock, consult/reserve the shared daily
   slot for the legacy cycle before transport. Keep old sent-record checks during
   transition; do not backfill or resend historical records automatically.
3. Have future routine selection honour the agreed health-update priority before a
   lower-priority slot is consumed, including reminder times earlier than 08:00.
4. Test both execution orders and simultaneous workers against isolated PostgreSQL.
   Any later change to the legacy SMTP transaction/retry behaviour needs its own
   regression review; it is not silently included in this phase.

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
- Run the existing database-backed assessment, reminder, authentication, education
  and dashboard regression suites after authorising their isolated setup.

Shared Supabase records must never be used as test fixtures. Do not infer PostgreSQL
concurrency correctness from the in-memory service tests or from SQLite.
