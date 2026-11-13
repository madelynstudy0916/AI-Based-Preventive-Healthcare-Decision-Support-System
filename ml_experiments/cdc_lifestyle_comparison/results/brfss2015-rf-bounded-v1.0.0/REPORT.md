# Final bounded BRFSS Random Forest validation

Completed **10 November 2026**. Recommendation **A: suitable for a controlled,
non-clinical prototype after the coordinated implementation and QA gates**.
The model is prepared, **not activated**. The existing deployed ten-feature LR,
questionnaire, `/predict/cdc`, environment and frozen artifacts remain unchanged.

## 1. Recovery and reproduction

No recoverable lifestyle RF pipelines were found in the project. Exactly **two
RFs were reproduced**, binary and detailed, using the original **204,375 training
respondents** and unchanged split, seed 42, features, class weighting and
hyperparameters: 100 trees, depth 16, min leaf 2, sqrt feature sampling, two
workers. Detailed preprocessing remains fixed lifestyle-only log1p followed by
the training-fitted median imputer and RF. No LR was trained, no data reconstructed,
and no hyperparameter search or calibrator was introduced.

The original 45,305 saved RF test probabilities reproduce within
**2.22e-16 (binary)** and **3.33e-16 (detailed)**, tolerance 1e-12, with **zero
classification mismatches** at their original thresholds. Every old result is
preserved. Fits and all later packages are separate versioned research artifacts.

## 2. Cohort and threshold protocol

The original RF split manifest and all original deployed-LR partition-index
hashes were verified. Exclude binary input vectors present in either LR training
or its threshold-selection validation data; retain the shared LR-supported BMI
domain. The resulting matched cohorts are:

| Cohort | Rows | Class 0 | Class 1 | Common binary-feature groups |
| --- | ---: | ---: | ---: | ---: |
| Validation | 19,996 | 17,443 | 2,553 | 910 |
| Historical held-out | 21,655 | 19,054 | 2,601 | 923 |

RF training/validation/test group overlap is zero. Common validation/test groups
are disjoint and absent from the deployed LR's training and original validation
groups. IDs, order and source fingerprints are recorded in [protocol.json](protocol.json).

Threshold eligibility uses exactly the requested two validation constraints:
RF recall >= actual deployed LR recall; RF precision >= that LR precision.
Binary RF is a reference, not an extra selection constraint. Among eligible
points maximize F1; exact-count ties prefer higher recall, then higher threshold.
Counts/cross-products avoid rounding-dependent eligibility decisions.

Of **18,902 distinct validation cutoffs**, **234** qualify. The chosen threshold
is **`0.34274159778638547`**, replacing the detailed research reference threshold
0.4222637843376171 for this new package only. The original results are unchanged.

The threshold was saved in [threshold_freeze.json](threshold_freeze.json) at
**06:17:34 UTC / 14:17:34 Malaysia time**, before held-out evaluation completed
at **06:20:52 UTC / 14:20:52 Malaysia time**. No test scores/labels were arguments
to the selector; no test threshold sweep or subsequent adjustment occurred.

## 3. Matched validation results

| Model / operating point | Precision | Recall | F1 | ROC-AUC | AP | FN | FP | Confusion matrix: actual rows / predicted columns |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| Deployed LR, 0.543592 | 0.3625 | 0.6565 | 0.4670 | 0.8468 | 0.4646 | 877 | 2,948 | `[[14495,2948],[877,1676]]` |
| Binary RF, original 0.374770 | 0.3916 | 0.6161 | 0.4788 | 0.8491 | 0.4580 | 980 | 2,444 | `[[14999,2444],[980,1573]]` |
| Detailed RF, original 0.422264 | 0.4198 | 0.5652 | 0.4818 | 0.8519 | 0.4705 | 1,110 | 1,994 | `[[15449,1994],[1110,1443]]` |
| **Detailed RF, frozen 0.342742** | **0.3708** | **0.6584** | **0.4744** | **0.8519** | **0.4705** | **872** | **2,853** | `[[14590,2853],[872,1681]]` |

The requested rule is **met**: RF recall 65.84% >= LR 65.65%; RF precision
37.08% >= LR 36.25%. There are five fewer false negatives and 95 fewer false
positives. The constrained F1 is intentionally below the original detailed RF's
less-sensitive F1; selecting the unconstrained maximum would violate the recall
requirement. Changing the threshold does not change ROC-AUC/AP or calibration.

## 4. Frozen-threshold historical held-out results

| Model | Precision | Recall | F1 | ROC-AUC | AP | FN | FP | Confusion matrix |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| Deployed LR | 0.3568 | 0.5994 | 0.4473 | 0.8400 | 0.4305 | 1,042 | 2,811 | `[[16243,2811],[1042,1559]]` |
| Binary RF, original threshold | 0.3597 | 0.5963 | 0.4487 | 0.8341 | 0.4349 | 1,050 | 2,761 | `[[16293,2761],[1050,1551]]` |
| **Detailed RF, frozen threshold** | **0.3663** | **0.6163** | **0.4595** | **0.8430** | **0.4448** | **998** | **2,773** | `[[16281,2773],[998,1603]]` |

Detailed RF versus actual deployed LR has **44 fewer false negatives**, **38
fewer false positives**, recall +1.69 percentage points, precision +0.96 points
and F1 +0.01223. It also has 52 fewer FN and 12 more FP than binary RF at its
frozen original threshold. These are matched comparisons, not differences
between unrelated old/new test cohorts.

Conditional paired-group bootstrap intervals (300 resamples, seed 42, models
and thresholds frozen) for detailed RF minus LR:

| Metric | Difference | Nominal 95% interval |
| --- | ---: | --- |
| F1 | +0.01223 | +0.00400 to +0.02233 |
| AP | +0.01432 | +0.00085 to +0.02825 |
| ROC-AUC | +0.00295 | -0.00017 to +0.00602 |
| Brier | -0.03773 | -0.04197 to -0.03392 |

The ROC-AUC interval includes zero; do not claim superiority on every measure.
The benefits are modest. FN/FP concern reported survey labels, not laboratory
diagnoses or clinically confirmed missed cases.

**These held-out records were previously inspected** in the original research
and readiness review. The threshold was newly selected only on validation data,
but the analysis is post-hoc operating-point validation, **not untouched
independent confirmation**. Bootstrap intervals condition on these fits/splits
and omit survey-design, training and model-selection uncertainty. No new
untouched cohort or prospective/Malaysian clinical validation is claimed.

## 5. Calibration is separate

| Historical held-out model | Brier | Log loss | Mean score | Observed positive fraction | Ten-bin absolute gap |
| --- | ---: | ---: | ---: | ---: | ---: |
| LR | 0.1302 | 0.4032 | 0.3019 | 0.1201 | 0.1818 |
| Binary RF | 0.0941 | 0.3134 | 0.1794 | 0.1201 | 0.0593 |
| Detailed RF | 0.0925 | 0.2981 | 0.1814 | 0.1201 | 0.0613 |

Scores overestimate the overall positive fraction. Detailed RF has lower
Brier/log loss but a slightly worse binned calibration gap than binary RF.
Lower Brier is not proof of adequate calibration; neither these summaries nor
threshold adjustment creates a validated individual probability. No calibrator
was fitted. Save/display scores as **experimental classification scores**, not
personal disease percentages or future-onset probabilities. Exact validation
and held-out reliability bins are retained in the JSON evidence.

## 6. Versioned artifacts and verification

See [prototype_artifact.json](prototype_artifact.json) for the final package
identity, file hashes and fitted-state signature. Its model version is
**`cdc-rf-lifestyle-prototype-v1.0.0`**, threshold as frozen above. The standalone
schema fixes feature order, encodings, units and missing-value policy. Metadata
explicitly defines reported diabetes as class 1 and all other included statuses,
including prediabetes and pregnancy-only diabetes, as class 0.

The new package is under
`data/artifacts/brfss2015-rf-bounded-v1.0.0/prototype/detailed/`; binary and detailed
reproduction packages are separately retained under the same version's
`reproduced/` directory. Raw/processed predictions and large bundles are ignored
local research data. Preserve them with the dissertation's local reproducibility
backup; aggregate evidence/source/specification remains separate from bundles.

The bundle is not a replacement for `ML/models/cdc-10`. Old frozen bundle/sidecar
wording and checksums remain untouched. The new package has corrected target
metadata, matching embedded/sidecar/schema identities and a tested non-circular
integrity convention. Packaging verified identical fitted-state signature and
performed zero fits.

New tests cover selection constraints/objective/ties/no-eligible handling,
schema/missingness, artifact tamper rejection, validation-only optimum, frozen
chronology, all saved metric recomputation and prototype state/score parity.
**All 28 Python tests passed, with zero failures or skips** (17 original lifestyle
tests plus 11 bounded-validation/artifact tests). The final preservation audit
verified **337 pre-existing files with zero modifications**, including all
uncommitted application work, previous research evidence, frozen models and
`.env`. All four new reproduction/candidate/prototype bundles passed integrity
and fit-free loading checks. Protocol, fit/selection code hashes and freeze-before-
test chronology were verified. See [verification.json](verification.json).

No Laravel application code changed, so the previous full Laravel QA result is
not represented as a newly repeated suite. Full application regression testing
is an explicit gate for the later coordinated upgrade. No activation, shared
database change, questionnaire change or modification of `/predict/cdc` occurred.

## 7. Final recommendation and remaining work

**A — the detailed RF meets the requested validation rule and retains both
precision and recall advantages on the frozen historical hold-out. Prepare it
for a controlled academic prototype, not clinical deployment.**

No additional threshold/model research cycle is needed. Do not activate it yet.
Implement the [coordinated specification](implementation-specification.md):

1. CDC-compatible raw questionnaire and one versioned encoder, with domain,
   derivation-parity, missingness and comprehension checks.
2. Separate RF Flask encoding/prediction routes and strict Laravel contract,
   leaving the deployed LR endpoint intact.
3. Versioned encrypted persistence, RF-specific honest result explanations,
   historical/report/notification family handling and compatible history.
4. Explicitly approved CDC recommendation selection/rules; preserve Pima and
   preference education, never infer diagnosis or treatment from the score.
5. Focused and full application regression tests, manual walkthrough and
   explicit configuration/rollback approval before any activation.

This conclusion concerns classification of cross-sectional **reported diabetes**.
It does not justify a diagnosis, undiagnosed-disease screening, future-onset
prediction, a causal lifestyle effect or general superiority of detailed inputs
for every algorithm/population.
