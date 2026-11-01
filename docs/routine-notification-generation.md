# CarePulse routine generation - Phase 3

## Inactive integration boundary

Phase 4A adds gated command/schedule definitions, read-only preview and the legacy
coordination correction. See [notification-integration-phase-4a.md](notification-integration-phase-4a.md)
for the current activation boundary and PostgreSQL verification requirements.

Both flags in `web/config/notifications.php` remain false. No route, command,
schedule, model observer or education publication callback invokes the generator.
Every generator returns before persistence when routine delivery is disabled.
Generation creates in-app events through the Phase 2 ledger; it never calls mail.
The existing assessment, health-update reminder and education management paths
remain unchanged. No migration was applied and no external connection is needed
to inspect this code or run its SQL-blocked tests.

`RoutineNotificationGenerator` exposes `daily`, `monthly`, `followUps` and
`education`, each accepting a user and an optional current evaluation time.
The generator locks/reloads that user before checking preferences. Delivery
creation nests inside this same user-first transaction; it does not send email.
The delivery service rechecks canonical event eligibility and source availability
before creating the notice, before email reservation and again after preparation.
Callers must use the current evaluation clock, not request a historical backfill.
Return arrays can contain an already-existing delivery on a rerun; their count
is not a count of newly inserted notices.

## Daily activity reminders

- Require a non-admin, verified user with daily reminders enabled and a non-null
  server activation timestamp.
- Interpret the saved `HH:mm` time in `Asia/Kuala_Lumpur`, independent of UTC
  storage. Invalid/missing times fail closed.
- Generate only for today, at or after that time. Activation must be no later
  than today's scheduled instant; an opt-in after the time waits until tomorrow.
- Use `day:YYYY-MM-DD`. Time changes and disable/re-enable do not create a second
  event for the same user/day. No missed-day backfill is performed.
- Use neutral everyday-movement wording and link to the authenticated home page.
  No personalised exercise or diet plans are generated.

## Monthly health summaries

- Generate for the previous completed Malaysia calendar month only, keyed by
  `month:YYYY-MM`. Never summarise an incomplete current month or backfill older
  months. The user must have opted in by the start of the entire summary month.
  A mid-month opt-in therefore waits for the next full month to complete.
- Query user-owned health records by `assessment_date` in a half-open UTC range
  corresponding to that local month, matching the existing report route. This
  counts saved records, not distinct measurement sessions or clinical visits.
- Include only prediction results belonging to that same user, linked to those
  records, and dated inside the month. Do not call the model API or recalculate
  predictions, thresholds or risk categories.
- Report counts of saved records/assessment results. Explicitly describe an empty
  month, insufficient history with one record, and missing/unavailable measurements
  (including existing zero-as-missing measurement conventions). No averages,
  clinical changes or improvement/deterioration are inferred, even with complete
  records. No raw medical values are placed in the message.
- Link to the existing authenticated report filtered to that local month. A notice
  is a creation-time snapshot; the report reflects currently available records.
  Monthly events intentionally have no single-record source reference: deleting
  one record does not invalidate a summary of an entire month. New summaries read
  the available data, and no deleted medical payload is kept in the ledger.

## Assessment follow-up consent and delivery policy

The new migration file adds only `users.assessment_followups_enabled` (false by
default) and nullable `assessment_followups_enabled_at`. Existing health-update,
daily, monthly or education opt-ins do **not** grant follow-up consent. There is
no consent backfill. No existing migration is changed.

The profile offers an explicit optional **in-app-only** consent control only when
routine delivery is available. While the gate is false the control is omitted,
and the controller rejects even a submitted false value. Ordinary preference
saves therefore do not write the new, unapplied columns. On future availability,
enablement/reenablement sets the activation timestamp on the server; disabling
clears it. Clients cannot mass assign or submit that timestamp. The consent
migration must be reviewed/applied separately **before** making the control
available. No environment-file changes are part of that process.

A follow-up requires all of:

- A verified non-admin user with dedicated consent, both at selection and creation.
- A user-owned prediction and its still-existing user-owned health record.
- An assessment made at or after the latest consent activation timestamp.
- Stored `predicted_outcome = 1` and the original `assessment_completed` notice's
  saved JSON boolean `higher_estimated_likelihood = true`, associated with that
  prediction and user. A missing/false decision is not inferred from probability.
  Test/demo model versions and missing versions are excluded. No model-selection
  evaluation or current threshold is consulted.
- Seven days have elapsed since the recorded assessment. Generation is allowed
  from day seven inclusive to day fourteen exclusive, preventing an indefinite
  backlog of old follow-ups.

The key `prediction:ID:follow-up` prevents repeats across reruns and consent
changes. `source_type=prediction_result` and `source_id` reference the prediction
in the ledger; the new in-app notification's globally unique `prediction_result_id`
remains NULL, leaving the assessment notification's association intact.

The notice encourages reviewing the saved assessment and considering advice from
a qualified healthcare professional, explicitly stating that the alert is not a
diagnosis. It links to the authenticated report for that assessment date. This is
not a new clinical classification or a prediction algorithm.

Follow-ups are marked `in_app_only`; `sendEmail` also independently refuses their
type even if both email gates are later enabled. Any future follow-up email needs
separate explicit consent, policy review and compatibility work. They therefore
do not consume a routine daily email slot in this phase.

## Education publication events

The store reuses `EducationalArticle::published()` and `forPreference()` for diet
and activity, exactly as the existing education module does. General articles
with a NULL target are eligible; targeted articles require the saved matching
preference. Unpublished, deleted, future-dated or unsupported-category articles
cannot generate a notice. The user must be verified, opted in, and activated no
later than publication. Only publications from the last seven days are selected.

The stable key is `article:ID:published:YYYYMMDDHHMMSS_microseconds`, using the
persisted UTC `published_at` value. Rerunning for the same publication creates no
second notice. Republishing with a different timestamp is a new event and may
notify eligible users once again. Publishing twice with the same persisted
timestamp is deduplicated. Content edits without a new publication timestamp do
not create an event. The current controller assigns a fresh timestamp on every
Publish action, including a repeated Publish action on an already published item;
that behaviour is preserved and is therefore treated as a new publication event.

There is no immutable publication history in the existing schema, so unpublish/
republish transitions between sweeps cannot be replayed; only the currently
published version is considered. Before a pending email, the article must still
match, remain published and retain the event's exact publication timestamp.
Older-version pending emails are cancelled after republishing. Already-created
in-app notices are not retroactively deleted; unpublished/deleted article URLs
remain protected by the education controller's existing publication check.

Notices use general wording and link directly to that article. Article content,
media, recommendation matching, publication workflow and Cloudinary logic are
unchanged. A future coordinator can call the education sweep after approved
publication/batch integration; no active hook is installed by this phase.

## Presentation, delivery and remaining prerequisites

`RoutineNotificationContentFactory` returns Phase 2 `NotificationContent` objects
with type-specific titles, concise messages and existing authenticated route URLs.
The Phase 2 generic-event fallback remains the notification centre. Canonical
generated keys enforce the rules above; existing noncanonical infrastructure keys
remain available for internal generic callers, not a public generation API.

Routine email subjects and bodies remain generic. Only an authenticated destination
is included; no raw medical readings, probabilities, article titles, diagnosis or
exception text is added to subjects/logs. None of the generators log delivery
details or invoke email. Daily/monthly/education email remains subject to Phase 2
gates, event/source rechecks, the 24-hour delivery lifetime and the daily slot.

The unresolved legacy cross-type coordination issue from
`notification-delivery-infrastructure.md` remains an email activation blocker.
Do not enable either flag, schedule generation/delivery, apply schema or send real
mail as part of this phase. Future activation requires separate approval for both
the existing ledger migration and new consent migration, a sufficient legacy
compatibility correction and isolated PostgreSQL verification.

Tests use the unchanged fail-closed bootstrap guard, throwing SQL connectors,
an Eloquent resolver that rejects connections, fake persistence, fake mail and
blocked HTTP requests. They exercise real generator/policy/presentation/delivery
code, but do not prove concrete SQL, PostgreSQL JSON boolean queries, constraints,
foreign keys, row locks, transaction rollback or worker concurrency. Before
activation, verify those in a separately approved isolated PostgreSQL harness and
run existing database-backed assessment/health-update/authentication/education
regression suites. Shared Supabase is never an acceptable fixture source.

## Phase 3 change manifest and verification

New files:

- `web/app/Services/RoutineNotificationGenerator.php`
- `web/app/Services/RoutineNotificationPolicy.php`
- `web/app/Services/RoutineNotificationContentFactory.php`
- `web/database/migrations/2026_11_01_000001_add_assessment_followup_consent_to_users.php`
- `web/tests/Feature/RoutineNotificationGenerationTest.php`
- `docs/routine-notification-generation.md`

Modified files:

- `web/app/Services/NotificationDeliveryService.php`
- `web/app/Services/NotificationDeliveryStore.php`
- `web/app/Models/User.php`
- `web/app/Http/Controllers/ProfilePreferenceController.php`
- `web/resources/views/profile/preferences.blade.php`
- `web/tests/Support/InMemoryNotificationDeliveryStore.php`
- `web/tests/Feature/NotificationDeliveryInfrastructureTest.php`
- `web/tests/Feature/RoutineNotificationPreferenceTest.php`
- `docs/notification-delivery-infrastructure.md`

Verified on 1 November 2026: the selected safety, preference, delivery infrastructure
and generation suites passed **119 tests / 1,125 assertions** with no SQL
connections or real outgoing mail. PHP syntax checks for all twelve changed/new PHP
files, Pint, `git diff --check` and the Vite production build passed. Database-backed
suites were not executed because their setup runs migrations. Existing config,
routes, prediction, assessment/health-update delivery, education management and
the test bootstrap/guard were unchanged. Environment-file fingerprints matched
before and after the work. No database was created or accessed, no migration or
live notification command was executed, and no real mail was sent. No commit or
branch operation was performed.
