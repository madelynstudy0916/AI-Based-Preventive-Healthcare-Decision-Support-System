# CarePulse CDC user assessment V1

> Historical implementation: the ordinary user workflow is superseded by
> [CDC assessment V2](cdc-user-assessment-v2.md), which uses ten features and four
> sections. Shared migration commands below require the explicit approval and
> verified backup described in V2. No shared migration has been applied by this work.

## Scope and audit

Implemented on `feature/cdc-user-prediction`, created from the clean local `main`.
No commit, push or merge is performed. No environment file, credential,
Supabase setting or authentication configuration is changed.

The original `/prediction` controller posted eight Pima measurements to
`ML/app.py` at `/predict`, selected a candidate using Pima evaluation metadata,
and saved a health record plus prediction. The CDC experiment previously wrote
evaluation JSON only; it did not save a fitted model. Those are different
contracts: CDC cannot be implemented by relabelling Pima inputs or loading the
research JSON as a model.

V1 reuses Laravel sessions, verified-user middleware, CSRF, Eloquent ownership,
the two existing record tables, the Flask process, the Blade experience layout,
navigation, cards, semantic CSS tokens, and Vite. There is no new application,
authentication package, notification system or frontend framework.

The Pima training scripts, datasets, fitted artifacts, comparison results and
both administrator evaluation pages are preserved. The CDC experiment script,
its tests and its original evaluation JSON are unchanged. The standalone CDC
exporter deliberately does not overwrite either research results file.

## Generate and run locally

Run from the repository root in PowerShell. The existing `.venv` was used for
this implementation; the dependency versions are in `ML/requirements.txt` and
the exported metadata records the actual NumPy/pandas/scikit-learn versions.

```powershell
# Only if dependencies need installing:
.\.venv\Scripts\python.exe -m pip install -r ML\requirements.txt

# Explicit offline training/export; never done by a web request:
.\.venv\Scripts\python.exe ML\cdc_model.py export

# Local inference, in its own terminal:
.\.venv\Scripts\python.exe ML\app.py

# Laravel, in another terminal:
cd web
php artisan migrate
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

If `php` is not on PATH, this machine's existing Herd executable is
`C:\Users\user\.config\herd\bin\php84\php.exe`; prefix the Artisan commands
with `& 'C:\Users\user\.config\herd\bin\php84\php.exe'` instead of `php`.
Composer and Boost were already installed; no dependency change was needed.

The additive migration is included and exercised on isolated in-memory SQLite
databases. It has **not** been run against the configured shared application
database. Apply it to the intended application database before using these
routes. No existing assessment data needs converting or backfilling.

URLs when started with the commands above:

| Audience | URL / method |
| --- | --- |
| Sign in | `http://127.0.0.1:8000/login` |
| Verified ordinary user | `http://127.0.0.1:8000/prediction` |
| Review a completed session draft | `http://127.0.0.1:8000/prediction/review` (GET; questionnaire posts here first) |
| Generate reviewed assessment | POST `http://127.0.0.1:8000/prediction` |
| Owned saved result | `http://127.0.0.1:8000/prediction/results/{id}` |
| Dashboard / history / reports | `/dashboard`, `/health-records`, `/health-reports` |
| Verified administrator: original Pima evaluation | `http://127.0.0.1:8000/admin/model-evaluation` |
| Verified administrator: four-model CDC evaluation | `http://127.0.0.1:8000/research/model-evaluation` |
| Internal readiness | GET `http://127.0.0.1:5001/health` (`cdc_ready`) |
| Internal CDC inference | POST `http://127.0.0.1:5001/predict/cdc` |
| Internal legacy Pima inference | POST `http://127.0.0.1:5001/predict` |

Python binds to `127.0.0.1`, uses debug=False, and has no browser CORS endpoint.
Laravel permits only loopback HTTP service addresses and refuses redirects.
Do not expose or reverse-proxy port 5001 publicly. In a later distributed
deployment, service authentication and network policy need an explicit design;
this V1 intentionally retains the local architecture.

## Authentic fitted model and reproducibility

`ML/cdc_model.py export` reads the exact
`ml_experiments/cdc/data/raw/diabetes_binary_health_indicators_BRFSS2015.csv`.
The CSV remains ignored by Git. If it is missing or invalid, export fails with a
setup error; no synthetic data or fallback model is substituted.

The exporter calls the existing `validate_dataset`, `partition_indices`,
`build_pipeline('logistic_regression', 42)` and `select_threshold` functions.
It preserves the original grouped, approximately 70/15/15 split. Identical
simplified-feature vectors remain in one partition. The median imputer,
StandardScaler and balanced Logistic Regression are fitted **only** on the
training partition. Validation positive-class F1 selects the threshold, with
ties resolved by sensitivity and then higher threshold. There is no refit on
validation/test and no threshold choice based on held-out test results.

Saved files:

- `ML/models/cdc/pipeline.joblib`: fitted preprocessing-and-model bundle plus
  embedded provenance; ignored by Git and generated locally.
- `ML/models/cdc/metadata.json`: exact ordered features, threshold, dataset
  SHA-256, model version, UTC training timestamp, package versions, partition
  row counts/index fingerprints, input conventions, artifact checksum and
  stable fitted-model identity.

The exported model version is `cdc-lr-21-v1.0.0`; validation threshold is
`0.5740720171728746`. Its fresh held-out evaluation gives accuracy
0.8404405535159559, sensitivity 0.5914749151263674, F1 0.5022823736686154 and
ROC-AUC 0.8574609808747525. These were computed for this export, reproduce the
prior experiment here, and are stored as `artifact_test_metrics`. They are not
copied from or attributed to the historical research JSON. Export timestamps
identify new fitting runs even when deterministic weights and metrics match.

At process startup Flask loads the deployment-owned local artifact. It checks
the checksum **before** joblib deserialisation, supported metadata/version,
package versions, embedded provenance, ordered feature schema and fitted
pipeline shape. Missing/incompatible artifacts return HTTP 503 with setup
instructions. User requests cannot upload or select an artifact path. Checksums
detect accidental mismatch, not malicious replacement of both local files;
joblib is executable serialisation, so deployment ownership is essential.
Restart Python after export; requests never fit or reload a model.

## Questionnaire and exact mapping

An initial known-diagnosis question offers existing-care guidance instead of a
classification when diabetes/prediabetes is already diagnosed. This is an
interface safeguard against using a classifier to confirm an existing
diagnosis, not a claim that such survey respondents were absent from training.
An unsure answer also cannot establish eligibility by inference.

The first model input is the limited recorded sex category: female 0, male 1.
Prefer not to answer has no model code and prevents scoring respectfully.
Pregnancy, glucose, insulin and skin thickness are not questionnaire inputs.
The blood-pressure help mentions the original variable's diagnostic exclusion;
it does not collect pregnancy information.

The six sections contain every required indicator. Python reconstructs the
row in this exact trained order regardless of JSON object ordering:

```text
HighBP, HighChol, CholCheck, BMI, Smoker, Stroke, HeartDiseaseorAttack,
PhysActivity, Fruits, Veggies, HvyAlcoholConsump, AnyHealthcare, NoDocbcCost,
GenHlth, MentHlth, PhysHlth, DiffWalk, Sex, Age, Education, Income
```

Age is entered in completed years: 18–24→1, 25–29→2, 30–34→3, 35–39→4,
40–44→5, 45–49→6, 50–54→7, 55–59→8, 60–64→9, 65–69→10, 70–74→11,
75–79→12 and 80+→13. The input guard is 18–120 years; codes are never displayed
as the person's age.

Height (100–250 cm) and weight (20–400 kg) calculate BMI as kg/m². The calculated
BMI must be in the supported 12–98 range. The displayed raw BMI and rounded
integer model input are both shown on review. Rounding uses nearest integer,
ties to even, matching the prepared CSV's whole-number representation; the
input is not multiplied by 100. Physical bounds are prototype input guards,
not clinical eligibility criteria or risk categories.

Other coding domains: binary indicators 0/1; general health 1 excellent,
2 very good, 3 good, 4 fair, 5 poor; mental and physical poor-health days each
0–30 integers in the past 30 days. “No” and explicit zero days remain valid
answers; missing/unknown values are never silently imputed by the application.
The fitted imputer remains part of the original training pipeline but HTTP
inference requires complete valid inputs on both Laravel and Python sides.

Lifetime smoking means at least 100 cigarettes, including former smoking.
Physical activity is outside the regular job in the past 30 days. Fruit
frequency includes fruit and 100% juice; vegetable frequency combines the
original vegetable groups. Both use at least once daily on average over the
past month, not portions. Heavy alcohol consumption means more than 7 drinks
per week for the female category or more than 14 for the male category on
average during the past 30 days; it is not a binge-drinking definition or a
recommended intake. Wording updates with the recorded sex category.

Education uses original EDUCA codes 1–6: never attended/kindergarten,
grades 1–8, grades 9–11, grade 12/GED, college 1–3 years, college 4+ years.
Income uses annual household income from all sources in original US dollars:
below 10k, 10–<15k, 15–<20k, 20–<25k, 25–<35k, 35–<50k, 50–<75k, 75k+.
No RM conversion, purchasing-power substitution or qualification equivalence
is invented. The healthcare-coverage definition is likewise explicitly US
specific. Users who cannot interpret these accurately must stop; they retain
access to records and education. Acknowledging the limitation does **not**
validate a Malaysian mapping.

Definition references:

- [CDC 2015 survey documentation](https://www.cdc.gov/brfss/annual_data/annual_2015.html)
- [2015 codebook](https://www.cdc.gov/brfss/annual_data/2015/pdf/codebook15_llcp.pdf)
- [2015 calculated-variable definitions](https://www.cdc.gov/brfss/annual_data/2015/pdf/2015_calculated_variables_version4.pdf)
- [Prepared dataset and uploader notebook](https://www.kaggle.com/code/alexteboul/diabetes-health-indicators-dataset-notebook)

## Persistence, privacy and results

Questionnaire submission validates and stores an owner-scoped session draft,
then displays the server-rendered review. Only the explicit Generate button,
an accepted confirmation, and the correct draft UUID can call Python. Results,
versions, ownership and scores supplied by the browser are ignored. Drafts are
cleared on success. Retries after outages retain the draft; repeat submissions
of a saved token redirect to the original result. A user row lock plus a unique
token prevents concurrent duplicate persistence.

One additive migration extends the existing tables. CDC health records retain
actual age and calculated BMI; legacy-only measurements remain null, never
fake zeroes. Prediction rows retain model family/version, dataset name/hash,
fitted-model identity, classification, raw double score and threshold, and
encrypted input/feature/explanation snapshots. Sensitive snapshots are hidden
from generic model serialisation. Full-precision numeric strings are bound to
the double columns to avoid PHP/PDO shortening floats. The existing decimal
probability column is populated for compatibility, but CDC displays use the
new full-precision score. Existing Pima rows are never updated or deleted.

Assessment pages send private/no-store cache headers. Queries check both
prediction ownership and health-record ownership. The feature does not log
questionnaire payloads or send identity to Flask. Existing reminder and generic
completion-email mechanisms are reused; no CDC clinical-risk alert or new
notification system is added. An explicit new questionnaire is a new current
survey submission; retrying the same token does not reset reminder timing.

Results display Malaysia time and neutral class descriptions. The raw score
is labelled an experimental classification score, never a personal disease
probability or a time-defined future-onset estimate. Linear explanations use
the actual fitted imputer/scaler transformation and coefficients. Intercept
plus all contributions must reconstruct decision_function; Laravel also
validates the total and logistic score. Strongest upward/downward terms are
labelled model log-odds contributions relative to training means, not medical
causes, percentage-point changes or counterfactual advice.

The journey compares only CDC rows with the same family, version, dataset
fingerprint and fitted-model identity. It shows descriptive score/indicator
changes with caveats. Pima rows retain family/version labels and separate
scores; the legacy dashboard chart excludes CDC and incompatible Pima
versions. Records, HTML reports and PDF reports handle both families. Basic
next steps link to existing education, personalised recommendations and
reminder preferences; Lee Wei Quan's engines are unchanged.

## Validation and test commands

```powershell
# Repository root: legacy Pima + new CDC artifact/inference tests
.\.venv\Scripts\python.exe -m unittest discover -s ML -p 'test_*.py' -v

# Original CDC experiment tests
cd ml_experiments\cdc
..\..\.venv\Scripts\python.exe -m unittest discover -s tests -v
cd ..\..

# Laravel uses force-configured in-memory SQLite, never the shared database
cd web
php artisan test --compact
node --test tests\Frontend\assessment.test.mjs
npm.cmd run build
php vendor\bin\pint --dirty --format agent
```

Coverage includes authenticated access, guests/unverified users, research
authorisation, both sex codes, all 21 features/order, age boundaries, BMI
rounding, unsupported answers, known diagnosis, review/consent, mocked local
HTTP inference, unavailable/corrupt responses, encrypted persistence,
idempotency, ownership, mixed legacy/CDC history, compatible comparisons,
PDF output, notifications/reminders and preservation of both evaluations.
Python tests verify training/validation separation, actual fitted transforms,
contribution reconstruction, checksum checks before deserialisation, missing
CSV/artifacts, numeric coding and no training during HTTP. Frontend unit tests
check BMI parity and sex-specific alcohol wording without a new dependency.

Before changes, the full Laravel baseline was 147 tests, 140 passing, 7
failing: two dashboard assertions, two health-report assertions, password
requirement text, an obsolete Pima prediction/date assertion, and profile
preferences. The retired Pima workflow tests have been updated to the CDC
contract; unrelated baseline application behaviour has not been changed to
make old assertions pass.

Final recorded full Laravel run: **158 tests, 152 passed, 6 failed**. All six
remaining failures were present in the pre-change baseline: the two dashboard
date-format assertions, health-report date-range and generated-time assertions,
password special-character copy, and profile-preference explanatory copy.
The replaced Pima submission/date test now tests the CDC contract and passes.
No new application regression was found in that run.

Final focused Laravel run: **55/55 passed**, including both evaluation pages,
CDC workflow, email/notification handling and reminders. Python: **11/11**
Pima/CDC artifact and API tests (including the actual saved deployment model)
and **9/9** original CDC experiment tests passed. Frontend: **3/3** Node tests
passed; Vite production build and required Pint formatting passed.

Live viewport/console QA was attempted but could not be completed: the browser
automation host was unavailable and native computer-use stopped because it
could not determine Chrome's current URL confidently enough to enforce its
policy. Do not interpret the successful build/unit tests as completed visual
browser verification. Optional `CAREPULSE_UI_PREVIEW=1` when running
`CdcPredictionTest` saves clearly marked synthetic HTML fixtures under ignored
`web/storage/framework/testing/cdc-ui` for later local inspection.

## Report updates and remaining limitations

Update FYP architecture, use-case, questionnaire, database and screenshot
sections to distinguish the active CDC user assessment from the preserved
Pima research baseline. Document the selected **experimental** 21-feature LR
candidate, original grouped split, full validation threshold, fitted-artifact
provenance, encryption, review workflow and contribution method. Keep both
datasets' original model-comparison evidence and limitations; neither should
be retroactively described as an evaluation of the other.

Do not describe the output as a clinical risk band or future diabetes
probability. Target wording corrected on 2026-11-09: class 1 = reported diabetes;
class 0 = other included statuses (no diabetes, prediabetes/borderline and
pregnancy-only diabetes). This cross-sectional target does not establish a
clinical diagnosis. The correction changes presentation only; original saved
labels, scores and fitted artifacts remain unchanged. The active V2 assessment
uses ten features; the 21-feature assessment described here is historical.
US population/2015 survey bias, self-report error,
class imbalance, sensitive socioeconomic proxies, unvalidated Malaysian
interpretation, calibration limitations and lack of clinical/prospective
validation remain. Explanations are properties of this fitted statistical
model, not causality. Dataset redistribution/licence questions remain as
documented in the original experiment. SHAP dashboards, advanced longitudinal
analytics, monitoring and multi-disease prediction remain future work.

## File inventory

Created:

- `ML/cdc_model.py`, `ML/test_cdc_model.py`, `ML/models/cdc/metadata.json`
- Locally generated ignored `ML/models/cdc/pipeline.joblib`
- `web/app/Services/CdcAssessment.php`, `CdcPredictionService.php`
- `web/database/migrations/2026_11_03_081352_add_cdc_assessment_metadata.php`
- `web/resources/js/assessment.js`, `assessment-inputs.js`
- `web/resources/views/prediction-review.blade.php`, `prediction-result.blade.php`, `prediction-diagnosed.blade.php`
- `web/resources/views/components/assessment-summary.blade.php`
- `web/tests/Concerns/InteractsWithCdcAssessments.php`, `web/tests/Feature/CdcPredictionTest.php`, `web/tests/Frontend/assessment.test.mjs`
- This document.

Modified:

- `.gitignore`, `README.md`, `ML/app.py`
- `web/routes/web.php`
- `web/app/Http/Controllers/PredictionController.php`, `DashboardController.php`, `HealthRecordController.php`, `HealthReportController.php`
- `web/app/Models/HealthRecord.php`, `PredictionResult.php`
- `web/app/Services/AssessmentNotificationService.php`
- `web/resources/css/app.css`, `web/resources/js/app.js`
- `web/resources/views/prediction.blade.php`, `dashboard.blade.php`, `health-records/index.blade.php`, `health-reports/index.blade.php`, `health-reports/pdf.blade.php`
- `web/tests/Feature/PredictionTest.php`, `DashboardTest.php`, `HealthReportTest.php`, `EmailDeliveryTest.php`, `NotificationTest.php`, `HealthUpdateReminderTest.php`
- `ml_experiments/cdc/README.md`, `web/SHARED-INTEGRATION.md` (current-contract notes; original research evidence retained).
