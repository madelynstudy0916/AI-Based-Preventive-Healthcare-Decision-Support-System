# CarePulse CDC user assessment V2 implementation and handover

Verification date: 4 November 2026 (Malaysia time). Branch:
`feature/cdc-user-prediction`. No commit, push, merge or deployment was performed.

Local implementation and automated inference/persistence/result-display checks
are complete. **Shared Supabase persistence remains unverified and blocked by
the unapproved pending migration. Browser interaction/layout QA remains manual.**
This report does not claim the shared application is fully working yet.

## Implemented behavior

Target wording clarification (9 November 2026): `Diabetes_binary` class 1 means
reported diabetes; class 0 contains other included statuses (no diabetes,
prediabetes/borderline and pregnancy-only diabetes). Unknown/refused/missing
status was excluded. The model classifies cross-sectional survey status; it
does not diagnose diabetes or predict future onset. Display corrections do not
change saved labels, inference, thresholds or API responses. Frozen deployed
bundle/sidecar metadata retains its historical wording; see the
[correction inventory](../ml_experiments/cdc_lifestyle_comparison/target-label-corrections.md).

The ordinary `/prediction` workflow uses genuine **10-feature CDC Logistic
Regression**, with exactly this order:

```text
HighBP, HighChol, BMI, Smoker, PhysActivity, Fruits, Veggies, GenHlth, Sex, Age
```

Laravel validates the questionnaire, stores an owner-scoped review draft, sends
only those ten codes to Flask `/predict/cdc`, validates its response, then saves
the health record and result in one transaction. Flask loads the fitted pipeline
once at startup; prediction requests never train and never fall back to Pima or
the old 21-feature pipeline.

The questionnaire has four sections: About You, Health History, Lifestyle Habits,
and General Health. Previous diagnosis is a separate preliminary context answer:
No and Not sure both proceed; Not sure remains `unknown` in the encrypted input
snapshot and is shown explicitly on review. Yes leads to existing-care guidance.
It is never an eleventh model input.

Age in whole years maps to the original 13 CDC age bands (18–24 through 80+).
The application accepts ages 18–120 as an explicit input guard, without implying
that 120 is a separate training category. Female maps to 0 and Male to 1; the
limited binary dataset variable is explained with a respectful pause/exit option.
Height 100–250 cm and weight 20–400 kg produce BMI in kg/m²; calculated BMI must
be within 12–98 and is rounded to a whole number, ties to even, matching the
prepared CSV. These are model/application domain checks, not medical reference
ranges. BMI is not multiplied by 100. General health retains Excellent=1 through
Poor=5.

Blood pressure/cholesterol use reported professional diagnosis, smoking uses
100 lifetime cigarettes, activity uses non-work activity in the past 30 days,
and fruit/vegetable answers retain the source's at-least-once-daily definition.
Malaysian food examples do not change that threshold. The eleven excluded
features, including US income, education and healthcare coverage, are absent
from active scoring. There is no pregnancy question in the CDC questionnaire.

Binary scoring controls offer only Yes/No. Separate help explains uncertainty
and allows pausing without a score. Missing/withheld/unsupported answers are
rejected in Laravel and Flask; explicit No remains 0. The original fitted
training pipeline includes its training-only median imputer for reproducibility,
but inference validation rejects incomplete inputs before they reach it.

The interface retains answers across Back/edit navigation, calculates BMI,
shows four-section progress and contextual guidance, and provides a prominent
linked error summary with alert/focus behavior and highlighted invalid cards.
Errors appear after a validation attempt. Without JavaScript, all four sections
remain available with server validation and review. The review uses human-readable
answers and an explicit Generate My Assessment button with a loading/submit lock.

Missing database columns are checked **before querying `assessment_token`**.
Schema/connection or save failures return a generic 503, retain the review, save
no partial health record and reveal no SQL/stack trace. The transaction, user
row lock and unique token constraint prevent duplicate saved results on retries.
Only server-derived model output and authenticated ownership are trusted.

The result includes provenance, time in Malaysia, classification, accurately
labelled experimental score and real standardized linear contributions. These
are model associations, not causes or percentage-point effects. My Health
Journey retains Pima and CDC 21/10 histories; score comparisons require identical
model version, fitted artifact identity and dataset. Missing historical metadata
is labelled as not recorded. My Next Steps connects existing health records,
education, recommendations and reminder preferences without replacing their engines.

## Fitted model and provenance

| Item | Actual value |
| --- | --- |
| Model family/version | `cdc_logistic_regression` / `cdc-lr-10-v2.0.0` |
| Configuration | `simplified_10`, exactly the ten features above |
| Fitted artifact | `ML/models/cdc-10/pipeline.joblib` (local, intentionally ignored by Git) |
| Metadata | `ML/models/cdc-10/metadata.json` |
| Validation-selected threshold | **`0.5435921636671758`** |
| Fitted artifact identity | `4abedb594d798ded398f9bfd4971324ca30bc2462e21139584d9d978b85a10ee` |
| Artifact file SHA-256 | `35721c1d3bf62b65eb4939953dae45a19cc9e720064ac67e4f152c9256b16bba` |
| Dataset | `diabetes_binary_health_indicators_BRFSS2015.csv` |
| Dataset fingerprint | `sha256:19f367e3e3350768f0c144c5d73ee5b355f67a57eaaa86ca7bd8aec594d8b1d0` |
| Training time (UTC) | `2026-11-04T03:15:35.720717+00:00` |
| Runtime versions | Python 3.14.5, scikit-learn 1.9.1, NumPy 2.5.4, pandas 3.0.6, joblib 1.6.0 |
| Training configuration | Logistic Regression, balanced class weights, C=1, lbfgs, max_iter=1000, seed=42 |
| Preprocessing | Original training-only median imputer and StandardScaler |
| Partition sizes | Train 175,759; validation 38,970; test 38,951 |

The original evaluated fitted estimator was not retained by `experiment.py`.
This is a **new deterministic fit** of the original simplified experiment,
not a truncated 21-feature estimator or a model reconstructed from metric JSON.
It reuses the original grouped, stratified partition function and feature order,
fits preprocessing/coefficients only on training, and selects the threshold only
on validation by positive-class F1 with the original tie rules. The held-out set
is evaluated after those choices. Metadata records partition hashes and package
versions; no validation/test refit is performed.

The resulting threshold has delta 0 from the original ten-feature research
candidate, and all held-out metrics reproduce to the recorded tolerance (1e-12).
That verifies the new fit's results; it cannot prove byte-identical weights to an
unavailable original estimator. Original evaluation JSON and all four candidates
remain unchanged. Runtime checks feature order/configuration, estimator type,
coefficient shape, package compatibility, embedded metadata and artifact checksum.
Only trusted, fixed local artifact paths are loaded.

| Fresh held-out metric | CDC LR 10 |
| --- | ---: |
| Accuracy | 0.8212112654360607 |
| Precision | 0.4010714285714286 |
| Sensitivity | 0.6354205960015089 |
| Specificity | 0.8504858985408185 |
| F1 | 0.49175302875492627 |
| ROC-AUC | 0.8524499274406265 |
| PR-AUC | 0.5060070129135409 |
| Brier score | 0.12834873900967686 |

Confusion matrix `[[28618, 5031], [1933, 3369]]`, rows actual 0/1, columns predicted
0/1. These values verify this fitted artifact and are never hardcoded user outputs.
Old 21-feature artifacts remain in `ML/models/cdc/`; Pima models remain intact.

## Start and inspect locally

From the repository root, if regeneration is required (the artifact already exists):

```powershell
.\.venv\Scripts\python.exe ML\cdc_model.py export
```

This explicitly trains offline. It requires the original prepared CDC CSV and
compatible installed packages. Do not run the optional `--configuration full`
export over preserved historical artifacts as part of V2 setup.

Start Flask in one terminal from the root:

```powershell
.\.venv\Scripts\python.exe ML\app.py
```

Start Laravel in another terminal:

```powershell
cd web
php artisan serve --host=127.0.0.1 --port=8000 --no-interaction
```

The existing ML API configuration uses local port 5001. No `.env` was modified.
Restart any old Flask process so it imports the active ten-feature loader.
`http://127.0.0.1:5001/health` must report `cdc_ready: true`; that alone does not
verify database persistence. Frontend assets were built with `npm run build` in
`web`; use `npm run dev` there for development if desired.

With the startup command above, verified normal-user pages are:

- `http://127.0.0.1:8000/prediction`
- `http://127.0.0.1:8000/prediction/review` (requires an owned reviewed draft)
- `http://127.0.0.1:8000/prediction/results/{owned-id}`
- `http://127.0.0.1:8000/health-records`, `/dashboard`, `/health-reports`

Administrator-only evaluations remain:

- `http://127.0.0.1:8000/admin/model-evaluation` — original Pima LR/RF results.
- `http://127.0.0.1:8000/research/model-evaluation` — CDC LR/RF, full/simplified,
  with existing ROC/PR/calibration/metrics/confusion matrices.

Routes were checked through `artisan route:list`; automated access tests cover
guests, unverified users, normal users and administrators. Flask is internal and
receives no account identity. Keep it bound to local loopback.

## Automated verification

| Check | Result |
| --- | --- |
| Focused Laravel assessment/evaluation/email/notification/reminder suite | 61/61 passed, 643 assertions (before final copy refinements; all included in the final full run) |
| Final full Laravel suite | 161/166 passed, 1,711 assertions; the same five baseline failures, **zero new failing tests** |
| ML artifact + Flask + existing Pima tests | 12/12 passed |
| Original CDC experiment tests | 9/9 passed |
| Frontend BMI/validation/diagnosis/progress tests | 6/6 passed |
| Vite production asset build | Passed |
| Pint for affected PHP files | Passed; formatting fixes applied |
| Genuine Laravel → local Flask → SQLite save → result render | Passed with the actual exported ten-feature artifact |

The genuine integration test checks the actual artifact identity and exact
threshold against metadata, stores ten verified contributions, retains previous
diagnosis `unknown`, and renders the owned result. Persistence tests force SQLite
`:memory:`, with test-only users and fake mail. They do not modify shared Supabase
or send real assessment emails. No fabricated fixtures are used as live results.

The full suite uses `CAREPULSE_CDC_LIVE_TEST_URL=http://127.0.0.1:5003` to include
the real Flask integration test; without that variable, only that optional test
is skipped. Start its isolated local service in an extra terminal from the root:

```powershell
cd ML
..\.venv\Scripts\python.exe -m flask --app app run --host=127.0.0.1 --port=5003 --no-reload
```

Then run from `web` (PowerShell):

```powershell
$env:CAREPULSE_CDC_LIVE_TEST_URL='http://127.0.0.1:5003'
php vendor/bin/phpunit
node --test tests/Frontend/assessment.test.mjs
npm run build
```

Python tests from the repository root:

```powershell
.\.venv\Scripts\python.exe -m unittest discover -s ML -p 'test_*.py'
cd ml_experiments/cdc
..\..\.venv\Scripts\python.exe -m unittest discover -s tests -p 'test_*.py'
```

Run the original CDC tests from their directory so `experiment` resolves; invoking
that suite from the repository root without the import path fails discovery.

The actual V2-start baseline was 155/160 passing, rather than the older V1
152/158 reported in the request. The same five tests fail before and after V2:

- `DashboardTest::test_dashboard_shows_latest_measurements_results_and_single_record_trend_message`
- `DashboardTest::test_two_different_measurement_times_on_the_same_date_show_a_trend`
- `HealthReportTest::test_user_can_view_and_print_their_own_report_for_an_inclusive_assessment_date_range`
- `HealthReportTest::test_report_generated_timestamp_uses_malaysia_time`
- `ProfilePreferenceTest::test_signed_in_user_can_view_and_update_their_preferences`

These existing assertions were not changed to silence the baseline. The complete
suite is therefore still red. New assessment regression tests pass, including
missing schema recovery/retry, transaction rollback, no leaked SQL, exact input
mapping, encrypted snapshots, duplicate prevention, ownership and old 21-feature
history. Ignored local evidence is in `web/storage/framework/testing/` under
`cdc-v2-baseline.json`, `cdc-v2-focused.json`, `cdc-v2-final.json`,
`cdc-v2-real-integration.json`, `cdc-v2-before.json` and
`cdc-v2-migration-dry-run.txt`. These are local test evidence, not publishable
health records or academic result replacements.

## Shared database migration — explicit approval required

Read-only inspection and dry run confirmed that the shared `carepulse` schema
still lacks the CDC metadata/token fields. Status was rechecked after final
testing: **`2026_11_03_081352_add_cdc_assessment_metadata` remains Pending**.
No shared schema/data mutation was executed. The existing V1 migration is reused
unchanged; its schema is feature-count independent and supports both 10/21 histories.

Exact additive changes:

| Table | New field/type | Purpose |
| --- | --- | --- |
| `health_records` | `assessment_type varchar(24) NULL` | Distinguish CDC from legacy/manual measurements |
| `prediction_results` | `dataset_name varchar(255) NULL` | Human-readable provenance |
| `prediction_results` | `dataset_identifier varchar(80) NULL` | Dataset fingerprint |
| `prediction_results` | `artifact_id varchar(64) NULL` | Exact fitted-model comparison identity |
| `prediction_results` | `model_score double precision NULL` | Preserve score beyond legacy decimal rounding |
| `prediction_results` | `classification_threshold double precision NULL` | Preserve validated threshold |
| `prediction_results` | `input_snapshot text NULL` | Laravel `encrypted:array` original answers/context |
| `prediction_results` | `feature_snapshot text NULL` | Laravel `encrypted:array` exact ten/legacy codes |
| `prediction_results` | `explanation text NULL` | Laravel `encrypted:array` explanation metadata |
| `prediction_results` | `assessment_token uuid NULL` | Idempotent reviewed submission identity |
| `prediction_results` | unique `prediction_results_assessment_token_unique` | Prevent duplicate non-null assessment tokens |

All existing rows remain valid with NULL in new fields; PostgreSQL permits
multiple NULLs under this unique constraint. No row update/delete, column removal
or default replacement is included. Existing Pima values and foreign keys are
unchanged. Previously inspected legacy-only measurements are already nullable,
so CDC does not invent pregnancies, glucose or other Pima measurements. Text
columns accommodate encrypted ciphertext rather than relying on JSON SQL types.
Wei Quan's existing module schema, identity, recommendation and education behavior
are unchanged; both systems continue using the same authenticated user IDs.

Direct data-loss risk is low because this is additive. Operational risks remain:
ALTER TABLE/unique-index locks, database connectivity/permissions, storage and
application/schema deployment timing. Take a short coordinated maintenance window
if needed and avoid concurrent schema work. Local SQLite checks do not substitute
for a PostgreSQL post-migration check.

**Before approval:** the owner must take/confirm a current restorable Supabase
backup or snapshot for the correct shared project/schema and verify the restore
procedure. Preserve the existing Laravel `APP_KEY` securely and separately with
that backup; encrypted snapshots cannot be recovered without it. Do not print,
rotate or commit the key. Backup creation/restore readiness was not verified by
this implementation. Coordinate with the other developer and identify the target
project privately; do not put connection secrets in commands or this document.

From `web`, recheck immediately before the approved change:

```powershell
php artisan migrate:status --database=pgsql --no-interaction
php artisan migrate --database=pgsql --path=database/migrations/2026_11_03_081352_add_cdc_assessment_metadata.php --pretend --no-interaction
```

**Only after explicit owner approval and backup confirmation**, apply this one
reviewed migration (do not run the command just because it appears here):

```powershell
php artisan migrate --database=pgsql --path=database/migrations/2026_11_03_081352_add_cdc_assessment_metadata.php --force --no-interaction
```

Verification after approval/application:

1. Recheck migration status: this migration must be Ran, with no unexpected
   migrations applied. Inspect the new columns' types/nullability and unique
   token constraint in the `carepulse` schema using a read-only schema inspection.
2. Confirm representative old Pima and any existing CDC 21 results still load
   under their owners, with unchanged original values and sensible missing labels.
3. Confirm Flask `cdc_ready`, then submit a non-sensitive assessment through a
   verified normal-user account. Save must create one owned health record and one
   result with `cdc-lr-10-v2.0.0`, the metadata artifact identity/threshold and ten
   encoded inputs/contributions. Verify snapshots are ciphertext in storage and
   decrypt only in the authorized application. Avoid printing questionnaires.
4. Verify the result page, dashboard, history and PDF report; retry the same
   confirmed token and confirm the original result is returned without duplicates.
   Check an unauthorized account cannot access its result URL.
5. Check both administrator evaluations and existing education/recommendation
   entry points. Record the outcome before calling shared persistence verified.

Do not use database resets, destructive SQL or a routine rollback to handle a
problem. The migration's `down()` refuses removal when saved CDC tokens exist;
even without tokens, dropping snapshot columns is destructive. Diagnose safely
and use a reviewed forward correction or coordinated restore from the verified
backup if necessary.

## Browser/manual verification still outstanding

The connected browser host was unavailable, so no successful browser interaction,
console-clean claim, screenshot QA or shared save is claimed. Automated rendered
HTML and pure JavaScript checks cannot verify real focus, layout or browser events.
Use non-sensitive test answers such as age 35, Female, height 170 cm, weight
72.25 kg, BP Yes, cholesterol No, lifetime smoking Yes, activity Yes, fruit Yes,
vegetables No and general health Good. Do not treat their score as medical advice.

1. Sign in as a verified normal user. At widths 320/390/768/1024/1440 and 200%
   zoom, check no horizontal page overflow; desktop guidance is alongside the
   form and mobile guidance/help is readable below relevant controls. Check
   keyboard focus, hit targets, selected states and all page headings.
2. Before any attempt, confirm no error messages/invalid states. Select Not sure
   for previous diagnosis: Begin must work and explain testing limitations. No
   must also work; Yes must show existing-care guidance and avoid scoring.
3. Confirm exactly four main sections, supported binary/sex/general-health
   controls, required markers, no eleven excluded inputs and no pregnancy question.
   Try Continue with blanks: summary count, alert/focus, linked navigation and
   highlighted cards must work. Answer one field and confirm other answers remain.
4. Check age bands and BMI calculation, invalid ages/measurements, Back/Continue,
   Enter-key advancement and review/edit of any section. Review must show the
   actual Not sure context if selected and all four human-readable sections.
5. Check Generate's confirmation/loading/duplicate prevention, back-navigation
   recovery and browser console. With the pending schema, expect a friendly 503,
   retained answers, no success notice, no database exception details and no save.
6. With the local Flask service stopped/unavailable, check the friendly failure
   retains review and supports retry; restore Flask afterward. Do not alter keys
   or break shared configuration to simulate errors.
7. After approved migration, complete the real shared save checks above. Verify
   result explanations, recent history, compatible comparisons and next-step links
   on mobile/desktop. Check Pima and CDC 21/10 labels remain distinct and no
   incompatible score trend appears. Repeat owner/other-user and administrator checks.

## Actual V2 file changes

The following inventory is relative to the dirty V2-start workspace, which already
contained the uncommitted V1 implementation. Existing work was preserved.

New files/artifacts:

- `ML/models/cdc-10/metadata.json`
- `ML/models/cdc-10/pipeline.joblib` (ignored generated binary)
- `docs/cdc-user-assessment-v2.md`

Modified existing files (including files already untracked from V1):

- `.gitignore`, `ML/cdc_model.py`, `ML/test_cdc_model.py`
- `web/app/Http/Controllers/PredictionController.php`
- `web/app/Models/PredictionResult.php`
- `web/app/Services/CdcAssessment.php`, `CdcPredictionService.php`
- `web/resources/css/app.css`
- `web/resources/js/assessment.js`, `assessment-inputs.js`
- `web/resources/views/prediction.blade.php`, `prediction-review.blade.php`,
  `prediction-result.blade.php`
- `web/resources/views/components/assessment-summary.blade.php`
- `web/resources/views/health-records/index.blade.php`
- `web/resources/views/health-reports/pdf.blade.php`
- `web/tests/Concerns/InteractsWithCdcAssessments.php`
- `web/tests/Feature/CdcPredictionTest.php`, `PredictionTest.php`
- `web/tests/Frontend/assessment.test.mjs`
- `README.md`, `ml_experiments/cdc/README.md`, `web/SHARED-INTEGRATION.md`,
  `docs/cdc-user-assessment-v1.md` (historical/superseded notice)

V1's Flask wiring, migration and dashboard/report integration are reused rather
than rebuilt. Generated Vite assets and local test evidence remain ignored.
SHA-256 comparison against the V2-start snapshot found no changes to 35 protected
files: original research scripts/tests/data/results, old CDC artifacts, Pima
training/results/data, configuration and `.env`, and unrelated user auth changes.
Existing auth styles in shared CSS were preserved while assessment styles were added.

## FYP report updates and remaining limits

Update requirements, architecture, model-selection rationale, questionnaire
screenshots, sequence/data-flow diagrams, input encoding, schema/versioning,
test results and limitations to match four sections and ten model features.
Distinguish preliminary diagnosis context from model input. Document the fresh
deterministic fit, validation-only threshold selection, grouped leakage control,
exact provenance and correctly transformed linear explanation method. Keep the
Pima and four-candidate CDC evidence, including the 21-feature experiment, in
research sections/appendices rather than rewriting academic results.

The selection is an explicit usability/domain-interpretation trade-off, not a
claim of metric superiority. Original LR 21 versus reproduced LR 10:

| Held-out metric | LR 21 | LR 10 |
| --- | ---: | ---: |
| Accuracy | 0.8404 | 0.8212 |
| Precision | 0.4365 | 0.4011 |
| Sensitivity | 0.5915 | 0.6354 |
| Specificity | 0.8797 | 0.8505 |
| F1 | 0.5023 | 0.4918 |
| ROC-AUC | 0.8575 | 0.8524 |
| PR-AUC | 0.5084 | 0.5060 |

Ten features reduce burden and remove unsupported US socioeconomic mappings,
with measured performance differences shown honestly. Both use a prepared 2015
US cross-sectional survey. Neither is trained/tested/clinically validated on
Malaysian patients, estimates onset over a future time horizon, or establishes
an individually calibrated disease probability. Class weighting and acceptable
discrimination do not establish calibration or clinical utility. Feature
contributions are associations in this fitted classifier, not causal effects.

Outstanding: approved shared migration plus PostgreSQL/browser save verification;
browser responsive/focus/console QA; the five pre-existing suite failures above.
No new recommendation engine, reminder subsystem, Malaysian model, clinical
cut-off, SHAP dashboard or automatic retraining infrastructure was introduced.
