# CDC lifestyle model deployment-readiness review

Review date: **10 November 2026, Malaysia time**.

## Decision

**C. Perform a small, explicitly bounded additional validation before deployment.**
Keep the current ten-feature Logistic Regression active meanwhile. Detailed RF
has a measurable ranking/precision advantage in these research data, but its
current operating point misses more positive survey labels, it has no retained
fitted serving artifact, and validation predictions needed for threshold review
were not saved. The questionnaire and inference contract are also incompatible
with a simple artifact swap. A is not justified now. B is the fallback if the
validation or questionnaire gates below fail; detailed monitoring would still
require separate implementation approval.

This is an experimental classifier of **reported survey status**. Class 1 means
reported diabetes. Class 0 includes no diabetes, prediabetes/borderline and
pregnancy-only diabetes; unknown/refused/missing target responses were excluded.
Neither retaining LR nor selecting RF establishes diagnosis, undiagnosed-disease
screening, future-onset prediction, clinical benefit or Malaysian validity.

## 1. Matched model evidence

### Original lifestyle comparison: 45,305 common test respondents

There are 6,311 positive and 38,994 other included labels. All four research fits
share the 295,016-person cohort and its grouped train/validation/test manifest.
Thresholds below were selected using validation F1, not the test set.

| Research fit | Threshold | Precision | Recall | FN | FP | F1 | ROC-AUC | Average precision | Brier | Log loss |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| LR binary | 0.563514 | 0.4132 | 0.6156 | 2,426 | 5,517 | 0.4945 | 0.8513 | 0.5048 | 0.1330 | 0.4108 |
| LR detailed | 0.567846 | 0.4135 | 0.6129 | 2,443 | 5,486 | 0.4938 | 0.8511 | 0.5036 | 0.1342 | 0.4137 |
| RF binary | 0.374770 | 0.4033 | 0.6493 | 2,213 | 6,062 | 0.4976 | 0.8475 | 0.4988 | 0.0996 | 0.3254 |
| RF detailed | 0.422264 | 0.4421 | 0.5961 | 2,549 | 4,747 | 0.5077 | 0.8545 | 0.5120 | 0.0982 | 0.3124 |

Detailed RF versus binary RF avoids 1,315 false positives but adds **336 false
negatives**. Recall decreases **5.32 percentage points**. Its AP difference is
+0.01316, with the original conditional paired-group bootstrap interval
[+0.00819, +0.01904]. LR does not show an AP improvement from detailed features.
These results support an algorithm-dependent trade-off, not universal superiority
of detailed questions. The activity definitions differ as well as their detail.

### Actual deployed LR: an additional honest matched-subset check

The research LR above is **not** the deployed `cdc-lr-10-v2.0.0` fit. Its threshold,
training cohort and partitions differ. The deployed artifact's own 38,951-person
test metrics cannot be compared directly with the 45,305-person lifestyle test.

For this review, the original LR split was reproduced without fitting anything;
all three partition-index hashes match the frozen deployed metadata. The new
lifestyle test contains 3,556 rows whose binary vectors occur in original LR
training groups and 20,094 in original LR validation groups. Scoring the entire
new test with that LR would therefore violate the intended group separation.

Remove both sets using predictor-group membership, not score or outcome. The
remaining **21,655 respondents** are unseen in both models' training/threshold
selection groups: 19,054 class 0 and 2,601 class 1. No rows violate the deployed
BMI range. Use the saved RF scores and fresh inference from the frozen LR with
all existing thresholds unchanged:

| Fit on the same 21,655 people | Threshold | Precision | Recall | FN | FP | F1 | ROC-AUC | AP | Brier | Log loss |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Actual deployed LR | 0.543592 | 0.3568 | 0.5994 | 1,042 | 2,811 | 0.4473 | 0.8400 | 0.4305 | 0.1302 | 0.4032 |
| Research binary RF | 0.374770 | 0.3597 | 0.5963 | 1,050 | 2,761 | 0.4487 | 0.8341 | 0.4349 | 0.0941 | 0.3134 |
| Research detailed RF | 0.422264 | 0.4007 | 0.5336 | 1,213 | 2,076 | 0.4577 | 0.8430 | 0.4448 | 0.0925 | 0.2981 |

Compared with the actual deployed LR, detailed RF avoids **735 false positives**
but adds **171 false negatives**; recall is lower by **6.57 percentage points**.
Nominal 95% paired intervals from 300 seed-42 resamples of the common test groups,
with fits and thresholds frozen, give RF-minus-LR differences:

| Metric | Difference | Conditional 95% interval |
| --- | ---: | --- |
| AP | +0.01432 | +0.00085 to +0.02825 |
| F1 | +0.01043 | +0.00082 to +0.02125 |
| ROC-AUC | +0.00295 | -0.00017 to +0.00602 |
| Brier | -0.03773 | -0.04197 to -0.03392 |

This is a **post-hoc, restricted historical benchmark**, not a fresh independent
deployment trial or a population estimate. Group exclusion changes its case mix;
no hyperparameter or threshold was selected from it. Intervals condition on the
existing fits/splits and omit training, survey-design and model-selection
uncertainty. Do not present the small AP/F1 improvements as clinical superiority.
FN/FP refer to survey labels, not laboratory-confirmed missed cases or diagnoses.

Local review evidence is saved separately in ignored
`data/deployment-readiness-joint-clean.json` and
`data/deployment-readiness-calibration.json`. Original experiment outputs are
unchanged. The same group-exclusion rule yields **19,996 common validation rows**
(17,443 class 0; 2,553 class 1), suitable for the bounded follow-up below.

### Calibration and threshold interpretation

On the matched 21,655-person subset, observed positive prevalence is **0.1201**:

| Fit | Mean score | Ten-bin weighted absolute calibration gap |
| --- | ---: | ---: |
| Actual deployed LR | 0.3019 | 0.1818 |
| Binary RF | 0.1794 | 0.0593 |
| Detailed RF | 0.1814 | 0.0613 |

All three overestimate the overall positive fraction. RF improves these
descriptive calibration summaries relative to LR, but detailed RF's binned gap
is slightly worse than binary RF's. None supports a clinically calibrated
individual probability. Brier/log loss combine calibration and discrimination;
lower Brier alone is not proof of better calibration. See the
[scikit-learn calibration documentation](https://scikit-learn.org/stable/modules/calibration.html).

The original full validation set already shows the operating-point issue:
binary RF recall/precision = **0.6554/0.4134**, detailed RF = **0.6074/0.4424**.
Positive-class F1 optimization does not encode a sensitivity-first deployment
objective. Lowering detailed RF's threshold cannot reduce recall for fixed
scores, but the precision and false-positive cost must be measured; no acceptable
alternative threshold can currently be quantified from aggregate metrics.

Only held-out **test** scores were saved. Fitted RFs and row-level validation
scores were not retained; sampled test PR curves cannot replace them. I did not
sweep test thresholds or assert that a lower threshold solves the problem.
Threshold adjustment also cannot improve ROC-AUC/AP or fix score calibration.
Independent tuning data are essential, as explained in
[scikit-learn's threshold guidance](https://scikit-learn.org/stable/modules/classification_threshold.html).

## 2. Artifact and feature readiness

Repository-wide artifact inspection found the existing Pima and CDC LR bundles,
but **no fitted lifestyle RF bundle**. The experiment's `run()` fits pipelines in
memory, saves aggregate results and test scores, then discards the estimators.
There is no retained fitted imputer/RF, standalone serving schema, deployable
model identity or validated RF inference contract. Source code defining a
pipeline is not a deployable fitted pipeline.

The research specification is known: seed 42, RF 100 trees, depth 16, minimum
leaf size 2, sqrt feature sampling, `balanced_subsample`, two workers. Detailed
pipeline order is fixed **log1p on the three lifestyle fields -> training-fitted
median imputer -> RF**; no scaler. A future serialized transform must reference
a durable serving module rather than a temporary script or fragile research-only
import. Never log-transform again in the form or API if the pipeline already does.

Exact **pre-transform** feature order:

```text
HighBP, HighChol, BMI, Smoker, ActivityMinutes, FruitFrequency,
VegetableFrequency, GenHlth, Sex, Age
```

| Input | Required meaning/encoding |
| --- | --- |
| HighBP | `_RFHYPE5`: 1 -> model 0, 2 -> model 1. Pregnancy-only/borderline hypertension is outside its yes category. |
| HighChol | `TOLDHI2`: 1 -> 1, 2 -> 0; never-tested/unknown is not a supported no. |
| BMI | kg/m², whole-number rounding with ties to even. Research accepts 12–100; deployed LR accepts 12–98. A new domain policy must be explicit, not silently inherited. |
| Smoker | `SMOKE100`: at least 100 lifetime cigarettes -> 1; not current smoking or vaping. |
| ActivityMinutes | Official `PA1MIN_` moderate-equivalent minutes/week; research range 0–99,999. |
| FruitFrequency | `_FRUTSUM/100`, times/day, range 0–16. |
| VegetableFrequency | `_VEGESUM/100`, times/day, range 0–23. |
| GenHlth | Original integer 1 Excellent through 5 Poor. |
| Sex | Model Male=1/Female=0; activity derivation needs raw `SEX` Male=1/Female=2. |
| Age | Model `_AGEG5YR` 1–13; exact completed years are separately required for activity derivation. |

This table describes the existing research schema in `reconstruction.py` and
`evaluation.py`; CDC variable dependencies are documented in the
[2015 calculated-variable matrix](https://www.cdc.gov/brfss/annual_data/2015/summary_matrix_15_version12.html).
Special survey codes must be decoded before inference, not supplied as numeric
features. Training on a complete-case cohort does not justify using the imputer
to fill unanswered user questions.

Known research threshold: **0.4222637843376171**. This is not an approved deployment
threshold. Known study version: `brfss2015-lifestyle-v1.0.0`; **no deployment RF
version exists**. A proposed future model ID is `cdc-rf-lifestyle-v1.0.0`, assigned
only after approval and artifact export, with `model_family=cdc_random_forest`
and `feature_configuration=detailed_lifestyle_10`.

New metadata must explicitly define the target, units/ranges/order, raw-answer
and derivation schema versions, pipeline steps, class order `[0,1]`, calibration
status, validation objective and full threshold precision; record cohort/split
hashes, training-only fit provenance, dependencies, source/transform hashes and
artifact integrity. Embedded metadata, sidecar metadata and SHA-256 manifest
must agree under a tested, non-circular identity/hash convention.

The existing frozen LR bundles/sidecars retain inaccurate historical target
wording. They remain byte-for-byte unchanged. Do not edit their checksums or
sidecars manually, rename them as RF, or weaken their loader checks. Current
application displays already use the corrected target definition.

## 3. Questionnaire proposal — design only

Keep the seven shared indicators and existing diagnosis-context routing. Height
and weight still produce rounded BMI; age still produces its original band.
Collect the additional raw information below rather than asking users to enter
computed CDC totals. Use plain labels, examples, number-plus-period controls,
branching and a review summary; assess comprehension before approval.

### Dietary panel

Use the past-month reference period and six frequency controls, each with
day/week/month, explicit never, and unknown/refusal choices:

| Raw field | User-facing category/help |
| --- | --- |
| FRUITJU1 | Pure 100% juice; exclude sweetened fruit drinks. |
| FRUIT1 | Fruit excluding juice, including fresh/frozen/canned forms. |
| FVBEANS | Beans/lentils/soy foods including tofu; not long green beans. |
| FVGREEN | Dark-green vegetables. |
| FVORANG | Orange vegetables such as carrot, pumpkin and sweet potato. |
| VEGETAB1 | Remaining vegetables, including non-fried white potato/vegetable juice; omit previously counted categories, grains and condiments. |

Count eating/drinking frequency, not servings, cups, grams or daily meal count.
Provide category-specific mixed-dish examples and avoid duplicate categorization.
These distinctions follow the
[2015 survey questionnaire, sections 10–11](https://www.cdc.gov/brfss/questionnaires/pdf-ques/2015-brfss-questionnaire-12-29-14.pdf).

The existing research decoder preserves per-component hundredth rounding:
daily counts, weekly /7, monthly /30; less-than-monthly code 300 -> 0.02/day;
never 555 -> 0; 777/999/missing remain unknown. Sum two fruit and four vegetable
components, retaining acceptable complete reports. Reuse verified decoder
fixtures; do not substitute continuous portion estimates or aggregate meal
frequency for these source variables.

### Activity panel

Capture `EXERANY2`, then, when active, two activity blocks:
`EXRACT11/EXRACT21` type, `EXEROFT1/EXEROFT2` weekly/monthly frequency and
`EXERHMM1/EXERHMM2` usual hours/minutes. Preserve first/second activity ordering,
the second-activity none code 88, and unknown values. Use a searchable CDC-coded
activity list; do not let users estimate their own MET/intensity category.

CDC conversion uses the activity MET lookup and exact age/raw sex to calculate
`MAXVO2_` and `FC60_`, then `ACTIN11_/ACTIN21_`. Age-specific vigorous intensity
is tested before the moderate cutoff. Round frequency to .001/week, apply the
documented duration/weekly-minute rounding, exclude bouts under ten minutes and
the specified non-aerobic codes, double qualifying vigorous minutes, and sum
the two contributions into `PA1MIN_`. Explicit inactivity is structural zero;
missing active reports must not become zero. Ordinary exercise minutes or
user-rated moderate/vigorous minutes are not interchangeable. Follow the exact
[CDC calculation procedures, pages 37–45](https://www.cdc.gov/brfss/annual_data/2015/pdf/2015_Calculated_Variables_Version4_08_10_17-508c.pdf).

Activity derivation has no documented age branch beyond 99: the current LR form
accepts 18–120, so older active users need an explicit unsupported-domain rule,
not age clipping. The original public XPT has `_AGE80` but no `AGE` column;
`_AGE80` is capped at 80. Verify raw activity conversion against official
intermediates (`MAXVO2_`, `FC60_`, intensity, duration, frequency and final total),
with separate exact-age formula fixtures; never use an age-band code as years
or fabricate precise age from `_AGE80`. See the
[2015 codebook](https://www.cdc.gov/brfss/annual_data/2015/pdf/codebook15_llcp.pdf).

### Missingness, quality and burden gates

Unknown/refused/blank means no RF score until supported answers are available.
Keep explicit no activity/no second activity/never food distinct from missing.
Reject inconsistent units, non-finite values and unsupported encodings; do not
clip implausible values or invent averages. Research retained 14 extreme activity
totals; any new plausibility policy needs an explicit protocol/domain decision.

The proposal reaches roughly **22 response fields** for an active user including
shared inputs and diagnosis context, versus roughly 12 now. The original study
did not test comprehension or completion burden. A small formative walkthrough
(proposed 5–8 volunteers, no medical-performance claims) should check category
understanding, missing-response rate, errors and completion time. Do not promise
that a simplified two-total questionnaire reproduces these features. Any local
examples/translation need semantic review. Optional incomplete monitoring data
must never silently enter a complete-case prediction.

## 4. Necessary integration changes, only after model approval

| Area and existing dependencies | Planned change/acceptance condition |
| --- | --- |
| Laravel `CdcAssessment`, prediction forms/review, JS, controller draft/version checks | Add a versioned detailed flow, raw-answer validation and supported-domain handling. Keep the current flow available for rollback. Protect review/consent, ownership, draft expiry/version mismatch and submission idempotency. |
| Canonical feature encoder | Implement one authoritative, versioned Python CDC derivation adapter shared by validation and serving. An encode-only local endpoint can supply the review vector; prediction re-derives it from confirmed raw answers and rejects mismatches. Laravel validates raw form structure; clients cannot inject computed features. Validate parity against official XPT intermediates and final values before enabling scoring. |
| Flask `cdc_model.py`, `app.py` | Add a separate loader and versioned lifestyle endpoint. Existing loader explicitly requires LR, scaler and old feature names. Load only a trusted fixed artifact path, verify types/order/version/checksums at startup, never fit or download in requests. Keep `/predict/cdc` unchanged. |
| `CdcPredictionService` contract | Add explicit RF/version/schema dispatch. Current validation requires `cdc_logistic_regression`, `simplified_10` and exact additive LR log-odds reconstruction, so it must not accept RF by relaxing checks globally. Keep shared response identity/score/threshold/class validation. RF explanations should explicitly be unavailable initially; never invent coefficients, additive log-odds or individual causes. No SHAP expansion is required. |
| Model naming and result display | Update family-specific labels, `isCdc()` recognition, feature labels and explanation-method rendering. Today RF would fall into legacy Pima display branches. Historical LR/Pima displays must retain their actual identity. |
| Saved assessment records | Existing encrypted input/feature/explanation snapshots and model/version/artifact/dataset fields are reusable. Preserve raw diet/activity units, observation period, encoder/schema version and derived vector together; add dedicated provenance fields only if snapshot coverage is insufficient. Never recalculate or relabel historical results. No database change is executed in this review. |
| Monitoring, history, HTML/PDF reports | Compare scores only for the same family/version/artifact/schema/threshold/calibration identity. Separate actual lifestyle observations from experimental classification scores; avoid interpreting a model switch as a health improvement. Current measurement types do not include diet/activity; monitoring-only collection needs a reviewed data design rather than storing minutes as a clinical measurement type. |
| Notifications | Extend CDC family recognition before enabling RF. Preserve generic completion messages and no CDC clinical-risk alerts; do not let an unrecognized RF family inherit Pima alert behavior. |
| Personalised recommendations | `PersonalisedRecommendationService` currently obtains its selected family from Pima-only `ModelSelection`, then matches outcome/preferences. It does not automatically consume CDC. Define an explicit owner-scoped allowed family/version/artifact policy and separately reviewed educational rules. Class 0 must not mean clinically healthy, and class 1 must not become a diagnosis. Preserve preference-only education and historical Pima behavior; no automatic treatment/exercise prescriptions from the classifier. |
| Administrator evaluation | Keep both completed experiments intact. Add the new readiness/operating-point evidence as a separately identified saved report; distinguish research versus approved artifact metadata. Never compute fitting/tuning/evaluation in page requests. |
| Automated tests | Add CDC encoder golden/parity cases (raw-sex mapping, exact age, monthly frequency, rounding, short/light/excluded activity, second none, structural zeros, unknowns, six diet groups); artifact/schema/hash/tamper/startup tests; fixed-input RF score/threshold parity; no-fit HTTP tests; LR/RF contract separation; consent/ownership/idempotency/encryption; historical rendering, reporting separation, notifications and recommendation-family isolation; keyboard/mobile/error/review checks. Preserve existing regression tests. |

## 5. Precise, bounded next-phase plan

1. **Approve the operating-point objective before producing new thresholds.**
   Proposed conservative rule: on the common validation rows, detailed RF must
   match or exceed both reference models' recall at their frozen thresholds and
   at least match the deployed LR's precision. Among qualifying thresholds,
   maximize precision; resolve ties by the higher threshold. Record FP/FN and F1.
   These are proposed prototype acceptance rules, not clinical standards. If a
   precision loss is to be allowed, its size/cost must be agreed in advance.
   Do not choose a recall target from the observed test-set 64.93% result.
2. **Recover only the two missing RF pipelines if the gate is approved.** Search
   for an externally retained trusted artifact first. None was found here. If
   genuinely absent, one reproduction fit per binary/detailed RF is necessary
   to obtain validation scores: reuse the unchanged cohort, original 204,375
   training rows, seed, parameters, log transform and pinned runtime. Do not
   train all four again, refit LR, reconstruct data or search hyperparameters.
   Write to a new validation-run directory; export fitted pipelines and all
   partition predictions. Check original-threshold test-score reproduction
   against saved values within a predeclared numerical tolerance (e.g. 1e-12).
   Stop on unexplained mismatch; never overwrite the original study evidence.
3. **Generate reference scores and select on validation only.** Frozen LR can
   supply its scores without fitting. Use the 19,996 shared clean validation
   respondents for all three models; retain reference thresholds. Save the
   full detailed-RF threshold table and apply step 1 mechanically. If no
   qualifying point exists, recommend B rather than weakening the rule after
   seeing test performance.
4. **Freeze once, then report the 21,655-person shared clean test subset.**
   Report precision/recall, FN/FP, F1, ROC-AUC/AP, Brier/log loss, reliability bins
   and paired uncertainty. Do not iterate the threshold after seeing this
   result. This test is already inspected historical evidence; label the new
   operating-point analysis post-hoc, not a fresh independent clinical trial.
   No calibrator is included in this minimal phase. If clinically interpretable
   probabilities are required, the model remains unsuitable under this scope.
5. **Validate questionnaire feasibility before upgrade approval.** Complete
   raw-to-CDC parity/domain checks and the short comprehension walkthrough.
   Reconfirm the intended status-classification use: existing diagnosis routing
   means these survey metrics do not validate screening users without a known
   diagnosis. An undiagnosed/future-disease target would be different work.
6. **Return a written model-selection decision.** Only a justified advantage at
   the agreed operating point, acceptable input burden and reproducible
   artifacts can support A. Otherwise retain LR; approve monitoring separately
   if useful. No single score gain automatically selects a deployment model.
7. **If A is approved, implement the table above as one coordinated upgrade.**
   Export a new versioned RF bundle/schema/metadata/manifest under a separate
   artifact directory with the corrected target and matching integrity hashes.
   Keep old artifacts and endpoint for rollback. Implement encoder, review,
   inference, display/persistence, reporting and family isolation together;
   recommendation integration additionally requires explicit rule approval.
   Run focused Python/Laravel/frontend tests, then the full regression suite
   and manual walkthrough. Activate only after artifact parity and contract
   checks pass; never train/refit on application startup or page requests.

## Verification and preservation in this review

No model fitting, threshold sweep, reconstruction, download, application edit,
artifact/checksum edit, branch change, `.env` edit or shared database write was
performed. The new statistical checks use original fixed thresholds only, with
`Pipeline.fit` forbidden when loading/scoring the deployed LR. The XPT header
was read to verify availability of raw activity/intermediate fields and absence
of exact public `AGE`. All **four existing saved-research verification tests
passed** in this review: source/target identity, raw/shared-feature agreement,
split separation and all four models' saved test metrics. The preservation check
covered **336 existing files with zero changes**, including all uncommitted
application work, fitted artifacts, sidecars and `.env`. `git diff --check` passed.
Only this new review and separate ignored local analysis/snapshot JSON were added.
The prior full QA
result remains 251 Laravel passes / 1 optional live integration skip; it is not
presented as a newly rerun full Laravel suite.
