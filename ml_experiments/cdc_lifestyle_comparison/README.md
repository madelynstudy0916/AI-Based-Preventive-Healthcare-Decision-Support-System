# Binary versus detailed lifestyle features: completed research experiment

Study: **Comparative Evaluation of Binary and Detailed Lifestyle Features for
Diabetes-Related Status Prediction**. Version `brfss2015-lifestyle-v1.0.0`.
Completed 9 November 2026. This is a separate offline research experiment.
No existing model, original experiment result, questionnaire, prediction endpoint,
environment file or shared database was changed. No shared database migration
was run; Laravel tests build their isolated SQLite in-memory test schema.

## Completion and saved evidence

Reconstruction and all four new model evaluations are complete. Verification
reads the saved data/predictions and does not repeat download, reconstruction or
training. The actual JSON locations include the version directory:

- `results/brfss2015-lifestyle-v1.0.0/reconstruction_audit.json`
- `results/brfss2015-lifestyle-v1.0.0/lifestyle_evaluation.json`
- `data/processed/cohort-brfss2015-lifestyle-v1.0.0.csv`
- `data/processed/split-manifest-brfss2015-lifestyle-v1.0.0.csv`
- `data/processed/heldout-predictions-brfss2015-lifestyle-v1.0.0.csv`

The two JSON files are not at the unversioned `results/` root. Raw/processed data
and local test logs are ignored by Git. Versioned aggregate results are retained.
No fitted production artifact is exported by this experiment.

## Sources and direct target verification

Official source: [CDC 2015 annual release](https://www.cdc.gov/brfss/annual_data/annual_2015.html).
Direct CDC download returned HTTP 403 on this connection. The original release
archive was retrieved from [this public archival copy](https://stillhere.ai-ministries.com/data/brfss/LLCP2015XPT.zip)
and checked against its [published archive manifest](https://stillhere.ai-ministries.com/data/brfss/manifest.json).
This is an archival checksum, not a separately obtained CDC-signed checksum.

- ZIP: 98,843,355 bytes; SHA-256
  `38bfd48c64b99328c67feac36cedfff6f2991d49e89c4ffd549083cb626764f0`.
- Extracted XPT: 1,165,490,800 bytes, 441,456 observations and 330 variables.
  Its full hash is recorded in the reconstruction audit. Readability and dimensions
  are checked by the saved-research tests.
- The author's three-class CSV was acquired from a
  [pinned archival copy](https://huggingface.co/datasets/jason1966/alexteboul_diabetes-health-indicators-dataset/resolve/4a3870447f360a84c4b56f681c6d9db0693f8407/diabetes_012_health_indicators_BRFSS2015.csv),
  SHA-256 `a971809d0786d2d7d7f6070f83dfe8af9d860ea33a79e0e2701c8a49f78f9861`.
- [Author's notebook](https://www.kaggle.com/code/alexteboul/diabetes-health-indicators-dataset-notebook)
  was preserved through its public notebook API response, hash
  `72e481d76bb5bd9bd6fda6fe6e5b7b3cb49f1a495bd2a336832795b57b9cbca9`.
  The resumed acquisition manifest describes already-downloaded files as local
  sources; the actual transport origins are recorded explicitly above.
- Original project binary CSV remains unchanged, SHA-256
  `19f367e3e3350768f0c144c5d73ee5b355f67a57eaaa86ca7bd8aec594d8b1d0`.

Direct comparison checked **all 253,680 rows**, all 21 feature values in row
order, and the binary label derived from the original three-class label.
**Feature-row mismatches: 0. Label mismatches: 0.** The author's actual conversion
code is checked as well. Three-class counts: 213,703 no diabetes; 4,631 prediabetes;
35,346 diabetes. In the binary file the first two categories combine to 218,334
zeros, and diabetes remains 35,346 ones.

| DIABETE3 | Survey status | Study target |
| --- | --- | ---: |
| 1 | Reported diabetes | 1 |
| 2 | Reported only during pregnancy | 0 |
| 3 | No reported diabetes | 0 |
| 4 | Prediabetes/borderline diabetes | 0 |
| 7, 9, system missing | Unknown, refused, missing | Excluded |

Thus **prediabetes belongs to class 0** for this preserved binary target.
Class 0 is not a claim of clinical health. Neither subtype nor laboratory-confirmed
or undiagnosed diabetes is established. See [target-label-corrections.md](target-label-corrections.md)
for the completed wording corrections and the frozen deployed-metadata exception.

## Feature reconstruction

CDC references: [codebook](https://www.cdc.gov/brfss/annual_data/2015/pdf/codebook15_llcp.pdf),
[2015 calculated-variable procedures](https://www.cdc.gov/brfss/annual_data/2015/pdf/2015_Calculated_Variables_Version4_08_10_17-508c.pdf),
[variable matrix](https://www.cdc.gov/brfss/annual_data/2015/summary_matrix_15_version12.html).

| Feature | Source and encoding |
| --- | --- |
| HighBP | `_RFHYPE5`: 1→0, 2→1; 9 missing. Derived from `BPHIGH4`; pregnancy-only/borderline are not coded hypertension. |
| HighChol | `TOLDHI2`: 1→1, 2→0; 7/9/blank missing. |
| BMI | `_BMI5 / 100`, original whole-number pandas rounding retained in both arms. |
| Smoker | `SMOKE100`: 1→1, 2→0; at least 100 lifetime cigarettes; 7/9/blank missing. |
| GenHlth | `GENHLTH`: original 1 Excellent through 5 Poor; 7/9/blank missing. |
| Sex | `SEX`: Male 1→1; Female 2→0. |
| Age | `_AGEG5YR`: 1–13 retained; 14 missing. No change to exact-age inputs. |
| Binary activity | `_TOTINDA`: 1→1, 2→0; 9 missing, checked against `EXERANY2`. |
| Binary diet | `_FRTLT1`, `_VEGLT1`: 1→1, 2→0; 9 missing, checked against daily total ≥1. |
| Detailed activity | `PA1MIN_`: weekly moderate-equivalent minutes. Documented inactivity (`EXERANY2=2`) receives structural zero; active respondents require complete activity data. |
| Detailed diet | `_FRUTSUM/100`, `_VEGESUM/100`: daily consumption frequencies; not portions. |

Fruit totals combine `FRUITJU1` and `FRUIT1`, including 100% juice. Vegetable
totals combine beans, green, orange and other vegetables. Six raw diet questions
are independently decoded and checked against the six calculated components.
Daily codes 101–199 retain counts; weekly 201–299 divide by 7; monthly 301–399
divide by 30. Code 300 becomes 0.02/day, 555 becomes zero; 777/999/blank stay
missing. Official hundredth rounding and two-implied-decimal scaling are respected.
Component sums and the binary thresholds agree for every eligible respondent.

Activity is taken from the official calculated total, avoiding a new implementation
of the MET/intensity lookup. Its derivation includes duration, frequency, age/sex,
vigorous-minute doubling and short/light-activity rules. It is not equivalent to
testing `any exercise = minutes > 0`. There are 3,298 eligible respondents reporting
activity but zero qualifying equivalent minutes. This definition difference limits
claims about pure information granularity.

The installed pandas XPORT reader decoded IBM zero as exactly `2**-260`
(`5.397605346934028e-79`). This was verified in its installed float converter and
against [upstream pandas source](https://github.com/pandas-dev/pandas/blob/main/pandas/io/sas/sas_xport.py).
Only that exact artifact in documented zero-capable calculated fields is restored
to zero. This is a transport-decoding correction, not missing-value imputation.
NaN and unknown/refused codes remain missing. Counts per field are in the audit;
the original XPT and initial extracted-reader cache remain unmodified.

## Matched cohort and exclusions

| Sequential eligibility rule | Excluded at this step | Remaining |
| --- | ---: | ---: |
| Original release | — | 441,456 |
| Known target | 798 | 440,658 |
| Seven shared predictors available | 102,885 | 337,773 |
| Binary lifestyle available | 31,769 | 306,004 |
| Complete acceptable dietary reports | 86 | 305,918 |
| Complete activity or documented inactivity | 10,902 | **295,016** |

Total excluded: **146,440**. Final classes: **252,943 zeros / 42,073 ones**.
The eligibility mask is applied once before both representations; all ten inputs
are complete in each view of the same cohort. There are 77,318 documented inactive
respondents retained with zero activity minutes. The audit records raw missing and
special-code counts, included/excluded predictor profiles and state counts, feature
quantiles, derivation checks, repeated vectors and source hashes.

The new cohort is larger than the original prepared cohort because it does not
require the eleven excluded predictors. Old and new experiment point metrics
must not be subtracted to claim a lifestyle effect. Only the paired within-study
comparison uses the same people. Fourteen retained reports exceed 20,160 equivalent
minutes/week; they are flagged as extreme self-reports, not silently replaced.
Fixed log1p reduces their influence; no test-informed clipping was performed.

## Locked evaluation methodology

All four models use the same seed-42 split manifest. The existing greedy grouped
class-count stratification is reused, targeting 70/15/15. Identical binary
10-feature vectors stay together across all four runs. These repeated vectors
are not necessarily duplicate respondents; this conservative split tests unseen
coarse patterns and is not ordinary random respondent generalization.

| Partition | Respondents | Class 0 | Class 1 | Binary-feature groups |
| --- | ---: | ---: | ---: | ---: |
| Train | 204,375 | 174,924 | 29,451 | 83,683 |
| Validation | 45,336 | 39,025 | 6,311 | 2,417 |
| Test | 45,305 | 38,994 | 6,311 | 2,416 |

Respondent IDs are unique and excluded from predictors. Both representations
contain the same seven shared values and target labels. Split/group overlap,
respondent-order hashes and saved file hashes are checked by automated tests.

The original pure `build_pipeline`, `calculate_metrics`, `select_threshold`,
`partition_indices`, calibration, curve and subgroup helpers are reused without
running or altering the original experiment CLI.

- LR: C=1, balanced classes, lbfgs, max_iter=1000, training-only imputer/scaler.
- RF: 100 trees, depth 16, min leaf 2, sqrt feature sampling,
  balanced_subsample, two workers. No scaling is required.
- Detailed lifestyle columns receive fixed log1p within either pipeline. This
  was specified before fitting; the seven shared predictors are unchanged.
- No missing model values reach inference. The original pipeline imputer is
  retained for consistent training structure, not to fabricate unknown answers.
- Each threshold maximizes positive-class F1 on validation only; ties prefer
  sensitivity, then higher threshold. No test selection or validation/test refit.
- Calibration is evaluated on held-out scores; no post-hoc calibrator is fitted.
- Paired percentile confidence intervals use 300 seed-42 resamples of common
  held-out binary-feature groups, with models and thresholds frozen.

## Genuine held-out results

| Model | Threshold | Accuracy | Precision | Sensitivity | Specificity | F1 | ROC-AUC | Average precision | Brier | Log loss |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| LR binary | 0.563514 | 0.8247 | 0.4132 | 0.6156 | 0.8585 | 0.4945 | 0.8513 | 0.5048 | 0.1330 | 0.4108 |
| LR detailed | 0.567846 | 0.8250 | 0.4135 | 0.6129 | 0.8593 | 0.4938 | 0.8511 | 0.5036 | 0.1342 | 0.4137 |
| RF binary | 0.374770 | 0.8173 | 0.4033 | 0.6493 | 0.8445 | 0.4976 | 0.8475 | 0.4988 | 0.0996 | 0.3254 |
| RF detailed | 0.422264 | 0.8390 | 0.4421 | 0.5961 | 0.8783 | 0.5077 | 0.8545 | 0.5120 | 0.0982 | 0.3124 |

Confusion matrices, actual rows / predicted columns:

- LR binary: `[[33477,5517],[2426,3885]]`
- LR detailed: `[[33508,5486],[2443,3868]]`
- RF binary: `[[32932,6062],[2213,4098]]`
- RF detailed: `[[34247,4747],[2549,3762]]`

Detailed-minus-binary average precision:

- LR: **−0.00121**, paired 95% interval **[−0.00174, +0.00007]**.
- RF: **+0.01316**, paired 95% interval **[+0.00819, +0.01904]**.

For RF, ROC-AUC increases by 0.00701 [0.00518, 0.00899] and F1 by 0.01009
[0.00394, 0.01650]. Its sensitivity nevertheless decreases from 0.6493 to
0.5961 at the separately validation-selected thresholds. LR does not demonstrate
an average-precision improvement. The benefit is **algorithm-dependent**, not a
general finding that detailed questions are always superior or clinically useful.

Observed positive fraction in the test set is 0.1393. Calibration summaries
derived from the saved reliability-bin values are:

| Model | Mean score | Ten-bin weighted absolute calibration gap |
| --- | ---: | ---: |
| LR binary | 0.3169 | 0.1779 |
| LR detailed | 0.3191 | 0.1801 |
| RF binary | 0.1970 | 0.0577 |
| RF detailed | 0.2002 | 0.0609 |

All average scores exceed observed prevalence. Class weighting is relevant;
these scores are not validated individual disease probabilities. RF detailed
has lower Brier/log loss but slightly larger ten-bin absolute calibration gap.
Lower Brier loss alone does not establish better calibration. The gap depends
on binning and is descriptive, not a clinical acceptance criterion.

## Admin integration and verification

`/research/model-evaluation` now contains **Lifestyle Feature Representation
Experiment**, alongside the untouched original four-model comparison. It reads
the versioned JSON and matching audit through a separate validated loader.
It includes dataset/target/cohort details, all metrics, AP/AUC comparison charts,
paired intervals, confusion matrices, reliability diagrams with exact bin tables,
interpretation and limitations. Missing/invalid/mismatched files produce an
unavailable state for this section only. No web request runs Python or training.
Existing administrator and email-verification permissions remain in force.

The original section retains its legacy labels, with an explicit verified-target
notice in the new section. See the correction inventory before any later label
patch. The current deployed artifact and questionnaire remain untouched.

Run verification from the repository root; these commands do not retrain completed
research models:

```powershell
.\.venv\Scripts\python.exe -m unittest discover -s ml_experiments/cdc_lifestyle_comparison/tests -v
cd web
php vendor/bin/phpunit tests/Feature/LifestyleModelEvaluationTest.php tests/Feature/CdcModelEvaluationTest.php tests/Feature/ModelEvaluationTest.php
```

Tests cover source readability/hash checks, direct target comparison, raw feature
agreement, zero decoding and missingness, matching people/labels, split integrity,
known metrics, paired resampling, immutable version outputs, admin access and
malformed-result handling. Every saved test metric is independently recomputed
from the genuine held-out predictions. Threshold selection and training-only
preprocessing are checked in source and tests; current validation scores/fitted
models were not retained for an independent threshold replay.

Initial experiment verification outcomes (before the final QA review):

- New study Python tests: **17 passed**, including read-only checks against the
  original XPT and recomputation from saved held-out predictions.
- Existing ML/Flask/Pima artifact tests: **12 passed**; original CDC tests:
  **9 passed**. Isolated test fixtures do not replace completed research models.
- Final focused Laravel evaluation tests: **16 passed, 108 assertions**.
- Full Laravel suite: **247/252 passed, four failures, one skipped**. The fresh
  baseline was 243/248 passed with exactly the same failures/skip. No new failing
  tests. The full run preceded the last calibration-display refinement; focused
  evaluation tests passed again afterward.
- JavaScript: **6 passed**. Vite build and scoped Pint formatting passed.
- Preservation audit: **321 pre-existing files checked**; only the three intended
  existing web integration files changed. No unexpected changes.

At that stage, the unchanged baseline failures were the inclusive-range and Malaysia-time report
tests in `HealthReportTest`, `HealthUpdateReminderTest::test_record_only_entry_is_authenticated_and_does_not_run_a_prediction`,
and `PredictionTest::test_homepage_is_preserved_and_prediction_page_requires_authentication`.
The optional local-Flask submission test was skipped. The complete suite was
then still red; these failures were investigated in the subsequent
[final QA review](final-qa-review.md), which records their causes and corrections.

The explicit `sources`, `reconstruction` and `evaluation` modules are offline
entry points for a future deliberate reproduction. **Do not rerun them just to
view the page.** Versioned result writes refuse replacement; select a new version
for an intentionally changed protocol. Raw files are reused and checksummed.
Changing this version constant also requires deliberately updating the admin
loader/configuration to the reviewed new schema/version.

## Academic validity and Chapter 5

This is a defensible internal matched-cohort comparison for an FYP, with the
following scope: classification of self-reported diabetes-related status in a
selected 2015 US survey sample. It is not a prospective risk study, clinical
diagnosis, causal analysis or validation in Malaysian patients.

Chapter 5 should include the corrected target table and direct mismatch evidence;
the exclusion flow and included/excluded profiles; explicit lifestyle units;
the shared split and preprocessing; all four metrics/matrices/curves; paired
uncertainty; and the RF sensitivity/discrimination trade-off. Explain the XPORT
zero correction and archive provenance. Report the LR null result alongside RF
improvement. Do not compare the old 253,680-row metrics directly with this cohort
as evidence of a representation effect.

Limitations needing emphasis: complete-case selection, cholesterol diagnosis
access, source BMI pregnancy exclusion, self-report and reverse causation,
activity-definition/age-sex dependencies, extreme reports, conservative grouping,
single-seed/fixed-hyperparameter design, class-weighted calibration, and absence
of survey-weighted or external validation. Bootstrap intervals condition on this
fit/split and do not account for training or survey-design uncertainty.

Remaining human checks are responsive/keyboard/visual review of the admin page
and incorporation of these findings/figures into the FYP chapter. The separate
legacy wording review is complete, with a documented frozen-metadata exception.
No deployment selection is implied. See the [final QA review](final-qa-review.md)
for current verification status and the complete correction scope.

## Initial experiment files

Created here: `.gitignore`, `sources.py`, `reconstruction.py`, `evaluation.py`,
three test modules, this README, the target-label correction inventory, versioned
audit/evaluation JSON and a reproducibility manifest. Raw sources, caches,
cohort, manifest, predictions and local test logs are ignored generated data.

Web additions: `app/Services/LifestyleEvaluationResults.php`,
`resources/views/admin/partials/lifestyle-evaluation.blade.php`,
`tests/Feature/LifestyleModelEvaluationTest.php`.

Initial existing web edits were limited to `CdcModelEvaluationController.php`,
`config/cdc_evaluation.php` and one include in `admin/cdc-model-evaluation.blade.php`.
At that initial stage no existing research result, trained artifact, production
model/service, questionnaire, route permission, `.env` or database setting was
changed. Subsequent final QA corrected target descriptions in the original
research JSON and exporter source, preserving all numbers and fitted artifacts;
the original run's reproducibility manifest remains historical evidence.
