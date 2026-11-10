# Coordinated controlled-prototype implementation specification

Status: **A — numerical bounded-validation gates passed; prepared, not activated.**
This is an implementation specification, not a completed questionnaire/serving
upgrade. No additional model research or threshold tuning is proposed.

## 1. Frozen model and supported contract

Use the newly prepared package identified in [prototype_artifact.json](prototype_artifact.json):

- Model family: `cdc_random_forest`.
- Model version: **`cdc-rf-lifestyle-prototype-v1.0.0`**.
- Feature configuration: `detailed_lifestyle_10`.
- Inference contract: `cdc_lifestyle_v1`.
- Threshold: **`0.34274159778638547`**, classify 1 when `score >= threshold`.
- Dataset: `CDC BRFSS 2015 matched lifestyle cohort`; dataset identifier is the
  cohort SHA-256 in model metadata, not the old prepared 253,680-row CSV identity.
- Package directory:
  `ml_experiments/cdc_lifestyle_comparison/data/artifacts/brfss2015-rf-bounded-v1.0.0/prototype/detailed/`.
- Bundle SHA-256:
  `3397ac2efe521f337cbf9dcb182a6acd0ce9dbff66cc3ca6b34087b8f12a1830`.
- Artifact identity:
  `8a0607eddf6e4237a5ab05a0b189fe24f15215684ecd29fd575dee6bbd338c07`.

The package contains `pipeline.joblib`, `metadata.json`, `feature_schema.json`
and `manifest.json`. The artifact loader verifies all three file hashes before
deserializing, then identity, embedded/sidecar/schema agreement, pinned runtime,
fitted RF type/parameters, feature order and stable transform. The manifest
documents the non-circular identity/hash convention. Do not manually edit these
files; intentional packaging changes require a new immutable package version.

Class 1 means **reported diabetes**. Class 0 includes no diabetes,
prediabetes/borderline and pregnancy-only diabetes. Unknown/refused/missing
target status was excluded. Output is an experimental classification of
cross-sectional survey status, not diagnosis, future onset or clinical probability.

The package retains an explicit research/uncalibrated flag. Controlled-prototype
approval does not authorize clinical deployment or a claim of independent
validation in Malaysian patients.

## 2. Exact model vector and preprocessing

Supply pre-transform values in this order:

```text
HighBP, HighChol, BMI, Smoker, ActivityMinutes, FruitFrequency,
VegetableFrequency, GenHlth, Sex, Age
```

| Feature | Input contract |
| --- | --- |
| HighBP | Professional hypertension history: 0/1, preserving pregnancy-only/borderline exclusions from the source yes category. |
| HighChol | Known professionally reported high cholesterol: 0/1. Never-tested/unknown must not become 0. |
| BMI | Whole-number kg/m², ties to even. Keep the existing user-domain 12–98. |
| Smoker | At least 100 lifetime cigarettes: 0/1, including former smokers. |
| ActivityMinutes | CDC-compatible `PA1MIN_` moderate-equivalent minutes/week, integer. |
| FruitFrequency | `_FRUTSUM/100`, times/day, including pure juice, range 0–16. |
| VegetableFrequency | `_VEGESUM/100`, times/day, range 0–23. |
| GenHlth | Integer 1 Excellent through 5 Poor. |
| Sex | Model Female=0/Male=1; raw activity derivation must use Female=2/Male=1. |
| Age | `_AGEG5YR` integer 1–13; activity derivation separately needs completed years. |

The research schema records training BMI up to 100. Prototype raw-input/API
validation must enforce the narrower **12–98** domain on which the common LR
comparison was made; do not change training or silently clip values. Prototype
activity age domain is **18–99 years**, as recorded in metadata. The old LR flow
keeps its own existing domain when selected.

The pipeline applies fixed `log1p` to only the three lifestyle features, then
the original training-fitted median imputer and RF. No scaler and no additional
log transform in Laravel/API inputs. Although an imputer exists, unknown user
answers remain unsupported: complete finite inputs are mandatory.

## 3. Questionnaire and canonical CDC encoder

Implement a separate versioned assessment, for example `CdcLifestyleAssessment`,
without changing the old `CdcAssessment` constants or rewriting past snapshots.
Retain preliminary diagnosis-context routing; it is not an extra model input.
Keep shared age, recorded sex, height, weight, history, lifetime smoking and
general-health questions compatible with the existing model definitions.

The raw lifestyle panel must collect:

- `EXERANY2`, then the first and second CDC-coded activity type
  (`EXRACT11`, `EXRACT21`), frequency and period (`EXEROFT1`, `EXEROFT2`) and
  usual hours/minutes (`EXERHMM1`, `EXERHMM2`). Preserve second-activity none,
  explicit inactivity and unknown as distinct responses.
- Six frequency categories: `FRUITJU1`, `FRUIT1`, `FVBEANS`, `FVGREEN`,
  `FVORANG`, `VEGETAB1`, with frequency/period, never and unknown/refusal options.
  Preserve the original past-month reference period, category boundaries,
  pure-juice and soy/bean inclusions and exclusions from other vegetables.

Use one canonical Python raw-answer encoder with versioned lookup tables. Do
not use ordinary exercise minutes, self-rated intensity, servings, grams or cups
as model substitutes. Port the official CDC MET/age/raw-sex intensity calculation,
frequency/duration rounding, short/excluded activity rules, vigorous-equivalence
and structural-zero handling. Preserve the verified dietary frequency decoder
and component rounding; never count a missing component as zero.

Check exact-age formula fixtures and raw-variable/intermediate/final-total parity
against the existing XPT. Its public `_AGE80` is capped and cannot supply exact
age above 80; do not fabricate years from an age band. The detailed derivation
references and questionnaire definitions are in the
[readiness review](../../deployment-readiness-review-2026-11-10.md).

Validate units, bounds, survey encodings and contradictory answers; reject or
ask for correction rather than guessing or silently clipping. Unknown/partial
answers must not generate an RF score. Add plain-language examples, branching,
keyboard/mobile validation and a review screen. Conduct the planned short
comprehension walkthrough before activation; this is product QA, not another
model-selection study or a clinical-performance dataset.

## 4. Flask and Laravel changes as one versioned flow

Proposed new loopback endpoints:

1. `POST /encode/cdc/lifestyle`: accept versioned raw answers; return validated
   derived features, schema/encoder versions and a canonical encoding hash for
   the review step. Never infer or fit here.
2. `POST /predict/cdc/lifestyle`: accept confirmed raw answers and expected
   encoding/version identity; re-encode, reject stale/mismatched data and infer
   with the explicit approved package. Clients cannot inject an unchecked vector.

Keep **`/predict/cdc` unchanged**. Add a dedicated RF loader/service; do not
relax LR type/scaler/log-odds checks to accept a different estimator. Load and
verify the trusted fixed RF path at startup. Never train, export, reconstruct,
download or tune in a request. Fail closed with a useful unavailable/validation
response, never silently switch algorithms.

The response should preserve the shared fields: model family/version, artifact
identity, dataset name/identifier, feature configuration/order, score, frozen
threshold and integer outcome. Add explicit schema/encoder/calibration versions.
Return an honest `explanation.method = not_available` initially. Do not invent
LR coefficients, additive log-odds, personal causes or SHAP values.

Add a separate `CdcLifestylePredictionService` with strict identity, loopback,
timeout, numeric score/threshold and classification validation. Preserve current
LR service behavior. Bind drafts to owner, token, form/model/encoder version and
derived hash. Revalidate on confirmation; reject version changes, cross-user
drafts and stale encodings. Preserve consent, CSRF, idempotency and atomic saves.

## 5. Persistence, displays and reporting

Reuse encrypted `input_snapshot`, `feature_snapshot` and `explanation` together
with existing model/version/artifact/dataset/score/threshold fields. Raw snapshots
must retain periods, units, exact age used, form and encoder versions; feature
snapshots retain the ten unlogged derived values. Do not overwrite historical
records or recalculate them under the new RF.

Update model-family recognition explicitly: current `isCdc()` and result labels
recognize only CDC LR, and unknown RF would otherwise fall into Pima display
branches. Use explicit LR/RF/Pima family/version dispatch for labels, inputs,
explanation method and reporting. Preserve all old result rendering. For RF,
show classification, experimental score, threshold, raw/derived review and
limitations without individual contribution charts.

Keep score histories separate across incompatible family/version/artifact,
schema, threshold and calibration identities. A model switch is not a health
improvement. Reports/PDFs must identify detailed units and the correct target.
Do not store dietary/activity frequency as an existing blood-glucose/weight
measurement type; the saved assessment snapshots suffice for initial history.
Additional monitoring is optional later scope, not required for this upgrade.

Extend CDC notification recognition before activation so RF retains generic
completion messages and never inherits Pima clinical-risk alert behavior.

Keep both existing administrator research comparisons available. Add this
bounded validation as a separate saved-file evidence section, showing its
matched cohorts, frozen threshold, calibration limitations and prepared-versus-
active status. Read JSON evidence only; do not fit or tune during page requests.

## 6. Personalised recommendation integration

The existing recommendation selector is Pima-only. Do not simply reuse its
selected-model file or compare CDC scores with Pima thresholds. Add an explicit
allowed CDC family/version/artifact policy, ownership checks and deterministic
linkage to the relevant saved result; preserve historical Pima and preference
education behavior.

Review any outcome-based educational rules before allowing them to consume RF.
Class 0 does not mean clinically healthy; class 1 is not a diagnosis. Base general
education on recorded answers and preferences without generating treatment,
exercise prescriptions or urgent alerts from this experimental score. If rule
semantics are not approved, keep that integration disabled rather than silently
using an old Pima result as the new RF assessment's recommendation evidence.

## 7. Regression, activation and rollback gates

Required tests before user activation:

- CDC encoding parity and boundary cases: raw/model sex mapping, exact age,
  weekly/monthly conversion and rounding, short/light/excluded activity,
  second none, structural zero versus unknown, all six diet groups, missing
  components, bounds and no double log transform.
- Artifact hashes/schema/runtime/type and tamper rejection; fixed-vector score
  parity, score-equals-threshold classification and explicit no-fit HTTP tests.
- LR/RF endpoint/contract separation, no fallback, unavailable response handling,
  owner isolation, consent, stale drafts, duplicate submission and encryption.
- Historical LR/Pima and new RF rendering, explanation-method dispatch, report
  filtering/identity separation, notification behavior and recommendation-family
  isolation.
- Existing Python/Laravel/frontend regression suites and manual keyboard/mobile,
  review/error and rollback walkthroughs. No shared database migration or
  credentials change is implied by this specification.

Use a reviewed application configuration/route selection defaulting to the
existing LR until all gates pass. Do not edit `.env` or the old artifacts. Keep
the old LR endpoint/bundle available. Rollback selects LR explicitly for new
assessments; invalidate incompatible pending drafts and preserve all RF history.
Never silently reinterpret an RF submission as LR or rewrite completed records.

The model-development decision is final: retain the frozen RF package/threshold.
Remaining work is coordinated product implementation and QA, not another search
over thresholds, algorithms, seeds, datasets or clinical outcomes.
