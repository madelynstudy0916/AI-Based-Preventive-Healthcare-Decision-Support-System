# Final CDC and BRFSS lifestyle QA — 9 November 2026

## Outcome and scope

The completed lifestyle study was verified without retraining, reconstruction,
downloads, deployment, migrations against the shared database or environment
changes. The original 21/10-feature comparison and all four new lifestyle models
remain available at the verified-administrator `/research/model-evaluation` page.
This review changes presentation and stale test expectations, not inference.

The verified cross-sectional target is:

| Raw `DIABETE3` | Included status | `Diabetes_binary` |
| --- | --- | ---: |
| 1 | Reported diabetes | 1 |
| 2 | Pregnancy-only diabetes | 0 |
| 3 | No reported diabetes | 0 |
| 4 | Prediabetes/borderline | 0 |
| 7, 9, missing | Unknown/refused/missing | Excluded |

Class 0 means other included statuses, not clinical absence of disease. The
model neither diagnoses diabetes nor predicts future disease onset. The genuine
original author conversion and all 253,680 prepared rows agree with this mapping.

## Corrections and files affected

| Files | Correction |
| --- | --- |
| `web/app/Models/PredictionResult.php` | Shared CDC display labels corrected for results, summaries, history and report/PDF views. Outcome integers and scores are unchanged. |
| `web/resources/views/prediction-result.blade.php` | Correct source-target explanation. |
| `web/resources/views/public/how-our-ai-works.blade.php` | Class/score wording and explicit cross-sectional target; no diagnosis or future-onset claim. Existing public model-card pending-verification settings are preserved. |
| `web/resources/views/admin/cdc-model-evaluation.blade.php` | Correct original target labels/matrix headings; identify original experiment version and separate research fits from deployed artifacts. |
| `web/resources/views/admin/partials/lifestyle-evaluation.blade.php` | Explain shared target and distinct cohorts; preserve explicit RF sensitivity warning. Remove request-time mean-score/calibration-gap calculations; display saved metrics and saved calibration bins. Chart coordinates and number formatting are presentation only. |
| `ML/cdc_model.py`, `ml_experiments/cdc/experiment.py` | Correct label strings for future exports/reports only; non-text Python syntax is identical to the original. Neither exporter nor training entry point was run. |
| `ml_experiments/cdc/results/dataset_audit.json`, `ml_experiments/cdc/results/cdc_evaluation.json` | Correct nine target-description/label/limitation strings. Recursive comparison verifies every non-text value and structural key is unchanged. |
| Root `README.md`, `docs/cdc-user-assessment-v1.md`, `docs/cdc-user-assessment-v2.md`, `ml_experiments/cdc/README.md` | Correct interpretation and distinguish the active ten-feature assessment from historical/research configurations. |
| This folder's `README.md`, `target-label-corrections.md` and this review | Update current QA status, retain the initial run history and document the frozen-metadata exception. |
| `web/tests/Feature/HealthReportTest.php`, `HealthUpdateReminderTest.php`, `PredictionTest.php`, `LifestyleModelEvaluationTest.php` | Fix the existing test defects below and align the lifestyle display assertion with saved calibration bins. |

### Frozen artifact metadata exception

Both `ML/models/cdc/` and `ML/models/cdc-10/` retain inaccurate historical
`class_labels` text in `metadata.json` and embedded `pipeline.joblib` metadata.
The loader verifies checksums and exact sidecar/bundle metadata consistency:
changing the JSON alone would disable inference. This risk was flagged before
edits. Both bundles and sidecars were preserved byte-for-byte. Application
displays use the corrected labels, not this frozen text; the API does not expose
the `class_labels` field.

Coordinated metadata-only repackaging, preserving fitted estimators and updating
checksums together, remains separate artifact maintenance. It is not required
to report the verified scientific target in Chapter 5. Do not copy the frozen
labels into the dissertation or screenshots.

## Admin evaluation verification

| Experiment | Dataset/cohort | Saved version | Models |
| --- | ---: | --- | --- |
| Original feature-count comparison | 253,680 prepared respondents | `cdc-brfss-binary-1.0.0` | LR/RF, each with 21 or 10 features |
| Lifestyle representation comparison | 295,016 matched eligible respondents | `brfss2015-lifestyle-v1.0.0` | LR/RF, each with binary or detailed lifestyle inputs |

The lifestyle partitions remain 204,375 train / 45,336 validation / 45,305 test.
Both representations share respondents, labels and the seven other predictors.
The page reads saved JSON through the existing services, validates the new
audit/cohort relationship, and handles unavailable/invalid results independently.
No fitting, threshold selection or performance estimation runs in page requests.
All displayed metrics and calibration bins come from saved results.

The four lifestyle models' saved test metrics were independently recomputed
from their genuine held-out predictions:

| Research model | ROC-AUC | Average precision | F1 | Recall |
| --- | ---: | ---: | ---: | ---: |
| LR binary | 0.8513 | 0.5048 | 0.4945 | 0.6156 |
| LR detailed | 0.8511 | 0.5036 | 0.4938 | 0.6129 |
| RF binary | 0.8475 | 0.4988 | 0.4976 | 0.6493 |
| RF detailed | 0.8545 | 0.5120 | 0.5077 | 0.5961 |

The result is algorithm-dependent. Detailed RF improves ranking/F1 but reduces
recall by **5.32 percentage points** at separately validation-selected thresholds.
LR shows no average-precision improvement. Lower Brier loss alone does not prove
better calibration. Neither study's absolute metrics should be compared across
their different cohorts as evidence of a representation effect. None of these
research fits is presented as the active `cdc-lr-10-v2.0.0` fitted artifact.

## Four pre-existing Laravel failures

The four failures were reproduced before corrections. None was caused by the
lifestyle experiment; no unrelated production functionality was changed.

| Exact test name | Cause and safe correction |
| --- | --- |
| `Tests\Feature\HealthReportTest::test_user_can_view_and_print_their_own_report_for_an_inclusive_assessment_date_range` | UTC fixtures were treated as Malaysia local dates: `2026-06-30 23:59:59 UTC` is already 1 July locally. Use actual UTC equivalents of June boundaries, include an additional record immediately before the start, and update stale display-format assertions. Verify inclusion of both endpoints and exclusion of adjacent dates. Date-filter implementation is unchanged. |
| `Tests\Feature\HealthReportTest::test_report_generated_timestamp_uses_malaysia_time` | Expected suffix `MYT` differs from current `Malaysia time (UTC+08:00)`. Correct the assertion while retaining the fixed UTC-to-4:00-PM conversion check. |
| `Tests\Feature\HealthUpdateReminderTest::test_record_only_entry_is_authenticated_and_does_not_run_a_prediction` | Expected old multi-field form copy on the current measurement-selection page. Assert current no-prediction/no-new-tests wording; retain authentication, partial legacy submission, preserved prediction and record-count checks. |
| `Tests\Feature\PredictionTest::test_homepage_is_preserved_and_prediction_page_requires_authentication` | Expected old phrase `not diagnoses`. Assert the current explicit no-diagnosis/healthcare-advice disclaimer and retain the guest authentication redirect. |

## Final verification

- Full Laravel suite: **251 passed, 1 skipped, 0 failed; 252 tests and 2,788
  assertions**. All four reproduced baseline failures are resolved. The skip is
  the optional live local-Flask integration test when its URL is not configured;
  no environment setting was changed to enable it. Local logs are preserved in
  ignored `data/final-qa-suite.json` and `data/final-qa-suite.xml`.

- Lifestyle Python tests: **17 passed**, including raw XPT readability/source
  checks, target verification, matched cohort and partition checks, and all four
  models' held-out metrics. No fitting or reconstruction was performed.
- Local Flask test client: frozen active artifact loads; valid input returns
  the expected response schema, score and unchanged threshold
  `0.5435921636671758`; invalid input returns 422. `Pipeline.fit` was explicitly
  forbidden during this smoke check. No live service or network call was used.
- Scoped Pint and `git diff --check`: passed.
- Hash checks preserve all fitted artifacts/sidecars, `.env`, versioned lifestyle
  results and the historical reproducibility manifest. The generated tracked
  Python cache was restored to its verified pre-review bytes after the smoke
  check. Nineteen existing files changed within the correction scope, plus this
  new report; all other 316 files in the 335-file pre-QA snapshot are unchanged.
  Existing unrelated changes were preserved.

The original run manifest intentionally retains the original CDC experiment
source hash. That source subsequently changed in label text only; the manifest
remains historical evidence rather than being rewritten to pretend otherwise.

## Before Chapter 5

Use corrected target definitions and current screenshots. Explain exclusion
flow/complete-case selection, survey/self-report limitations, common grouped
partitioning, training-only preprocessing, validation-only F1 thresholds, paired
bootstrap uncertainty and RF's recall trade-off. Calibration remains unsuitable
for a claim of clinically validated individual risk. Validation predictions and
fitted research models were not retained, so threshold selection cannot be
independently replayed from saved scores; source/tests document the procedure.

The study is defensible as an internal matched-cohort FYP comparison of
cross-sectional reported status. It does not establish causality, future-onset
prediction, national population estimates or validity for Malaysian patients.
Manual responsive/keyboard/browser review and final dissertation figures remain
human checks; rendered Laravel feature tests do not replace that visual review.
