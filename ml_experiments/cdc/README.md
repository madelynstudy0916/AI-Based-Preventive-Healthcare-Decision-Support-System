# CDC Diabetes Model Evaluation

**User assessment V2:** this directory remains the original research evaluation
of all four candidates. The separate `ML/cdc_model.py export` deterministically
reproduces the **10-feature Logistic Regression** procedure and saves its fitted
pipeline in `ML/models/cdc-10/`. The original evaluated estimator was not retained;
the new fit reproduces its validation threshold and held-out metrics. The
21-feature artifacts in `ML/models/cdc/` and research JSON remain unchanged.
See [CDC user assessment V2](../../docs/cdc-user-assessment-v2.md) for setup,
provenance, input restrictions, verification and the pending migration approval.
Statements below about evaluation-only output refer to `experiment.py`, not the
separate exporter. This remains an experimental prototype, not a clinical deployment.

This directory contains a separate, evaluation-only experiment for the prepared
`diabetes_binary_health_indicators_BRFSS2015.csv` dataset. It does not modify the
existing `ML` Pima training code, Flask API, production assessments, or health
records. The experiment is never run by a Laravel page request.

## Dataset setup and audit

Manually download the **Diabetes Binary  Health Indicators BRFSS2015** file from
the [Kaggle dataset page](https://www.kaggle.com/datasets/alexteboul/diabetes-health-indicators-dataset)
and place the exact file here:

```text
ml_experiments/cdc/data/raw/diabetes_binary_health_indicators_BRFSS2015.csv
```

Do not substitute the balanced CDC file, the three-class file, Pima, or another
dataset. The raw CSV is ignored by Git and must remain unchanged. The command
validates its exact column order, numeric/integer coding, target classes, missing
values, and documented value ranges. It creates `results/dataset_audit.json`
with the record count, file SHA-256, class distribution, observed ranges,
duplicates, sensitive demographic fields, provenance, licence question, and
limitations. It does not remove rows.

The local CSV has no embedded licence statement. Check the Kaggle uploader's
terms and the original CDC/BRFSS terms before redistributing the file or
resulting materials.

## Python dependencies

The repository root's `.venv` already provides pandas, NumPy, and scikit-learn.
Use that environment, or install the same packages into another Python 3.10+
environment:

```powershell
python -m pip install pandas numpy scikit-learn
```

No Flask service or new prediction API is used. No trained model artifact is
saved; the output contains evaluation metadata and chart data only.

## Commands

From the repository root in PowerShell:

```powershell
.\.venv\Scripts\python.exe .\ml_experiments\cdc\experiment.py audit
.\.venv\Scripts\python.exe .\ml_experiments\cdc\experiment.py train
```

`audit` only validates and writes the audit JSON. `train` performs the same
audit and trains all four experiments, then writes:

```text
ml_experiments/cdc/results/dataset_audit.json
ml_experiments/cdc/results/cdc_evaluation.json
```

The results JSON contains actual train, validation, and untouched test metrics,
confusion matrices, ROC/precision-recall/calibration chart data, model
parameters, selected validation thresholds, subgroup summaries, software
versions, partitions, class counts, dataset hash, and limitations. Results are
written atomically. Re-run `train` explicitly after replacing or updating the
CSV; opening the website never triggers training.

## Experiment design

- Target: `Diabetes_binary` (1 = reported diabetes; 0 = other included statuses:
  no diabetes, prediabetes/borderline and pregnancy-only diabetes).
  Raw `DIABETE3=1` maps to 1; `2,3,4` map to 0; unknown/refused/missing are
  excluded. The original author conversion and all 253,680 prepared rows were
  verified by the separate lifestyle reconstruction, with zero label mismatches.
- Full configuration: all 21 input features.
- Simplified configuration: `HighBP`, `HighChol`, `BMI`, `Smoker`,
  `PhysActivity`, `Fruits`, `Veggies`, `GenHlth`, `Sex`, and `Age`.
- Algorithms: Logistic Regression and Random Forest; each is trained using its
  selected feature configuration.
- Random seed: 42.
- Partitions: seeded greedy stratification by target-class row counts across
  simplified-feature groups, targeting 70%/15%/15%. Rows sharing an identical
  simplified 10-feature input vector are grouped together, which also prevents
  identical full-model inputs crossing partitions. Actual partition sizes and
  class distributions are written to the results JSON.
- No observations are removed. The class distribution is retained; class
  weighting is used in each algorithm.
- Random Forest uses 100 trees, maximum depth 16, minimum leaf size 2,
  square-root feature sampling, and two workers to keep the explicit full-dataset
  experiment tractable on a development machine.
- Median imputation is part of each training-only pipeline. Logistic
  Regression additionally standardizes features in its pipeline. The validated
  file currently has no missing values.
- Each model's probability threshold is selected on validation data by positive
  class F1, with ties resolved by sensitivity and then the higher threshold.
  The test set is not used for model selection or threshold selection.
- Test metrics include accuracy, precision, sensitivity/recall, specificity,
  F1, ROC-AUC, average precision (PR-AUC), Brier score, and the confusion
  matrix. Subgroup results are descriptive only.

## Evaluation page

Start Laravel as usual, sign in with a verified administrator account, then open
`/research/model-evaluation`. The page loads the saved JSON only. If the dataset
or valid results are absent, it shows an unavailable state instead of example
metrics. The page is separate from `/prediction`, and the CDC results are not
connected to the Pima Flask endpoint or recommendation module.

## Interpretation and limitations

This is a classification experiment on prepared 2015 US BRFSS survey
observations. Its positive target is reported diabetes; prediabetes and
pregnancy-only diabetes are included in class 0. It is
not a time-defined prediction of future onset. Self-reporting and survey
preparation can introduce bias. The source population is not validated for
Malaysian users, and neither test metrics nor subgroup comparisons establish
clinical validity, calibration for individual use, fairness, or prospective
benefit. These four research fits are separate from the deployed CDC artifact.

Target descriptions in this README, the exporter source and the saved audit and
evaluation JSON were corrected on 2026-11-09. No labels, partitions, numerical
results, fitted estimators or thresholds changed, and no training was rerun.
The deployed bundles and their sidecars retain frozen historical label metadata;
see the [correction inventory](../cdc_lifestyle_comparison/target-label-corrections.md).

## Tests

From the experiment directory:

```powershell
..\..\.venv\Scripts\python.exe -m unittest discover -s tests -v
```

Any small generated records used by unit tests are test fixtures only; they are
never persisted or represented as experiment results.

Laravel feature tests are run from `web` with `php artisan test`.
