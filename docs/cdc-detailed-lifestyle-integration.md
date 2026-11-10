# Detailed CDC lifestyle assessment: controlled FYP integration

Integration version: `cdc-lifestyle-integration-v1.0.0` (10 November 2026).
Branch: `feature/cdc-detailed-lifestyle-assessment`.

The approved fitted Random Forest is integrated separately from the original
Logistic Regression. The local environment selects the detailed assessment;
production is explicitly blocked from selecting it by `CdcAssessmentMode`.
This is a supervised academic prototype, not a clinical deployment.

## Model identity and evidence

- Family: `cdc_random_forest`.
- Version: `cdc-rf-lifestyle-prototype-v1.0.0`.
- Threshold: **0.34274159778638547**, class 1 when score >= threshold.
- Artifact ID: `8a0607eddf6e4237a5ab05a0b189fe24f15215684ecd29fd575dee6bbd338c07`.
- Pipeline SHA-256: `3397ac2efe521f337cbf9dcb182a6acd0ce9dbff66cc3ca6b34087b8f12a1830`.
- Contract: `cdc_lifestyle_v1`; encoder: `brfss2015-cv4-encoder-v1`.
- Encoder signature: `f705afd23f812010e9590f4b969bcc8abdd932ee49c8735c0150d471451c2438`.

The fitted package remains at
`ml_experiments/cdc_lifestyle_comparison/data/artifacts/brfss2015-rf-bounded-v1.0.0/prototype/detailed/`.
The existing loader verifies file hashes before deserialization, embedded and
sidecar metadata, estimator/preprocessing identity, feature order, runtime and
fitted state. It loads once at Flask startup and never fits a model.

The new [integration receipt](../ML/cdc_lifestyle_integration_v1.json) binds the
unchanged package to the implemented encoder and serving code. It supersedes
the historical *encoder not yet implemented* development status in the frozen
research metadata for this integration only. No frozen metadata or checksum was
edited. Historical target wording in the old LR bundle also remains unchanged;
current displays retain the corrected target definition.

Class 1 is **survey-reported diabetes**. Class 0 includes no diabetes,
prediabetes/borderline and pregnancy-only diabetes. Neither class confirms or
excludes a diagnosis, predicts future onset, or supports treatment decisions.
Scores are uncalibrated classification scores, not individual disease probabilities.

The [bounded report](../ml_experiments/cdc_lifestyle_comparison/results/brfss2015-rf-bounded-v1.0.0/REPORT.md)
remains the numerical evidence. Its modest matched-cohort improvements concern
previously inspected historical hold-out data, not independent confirmation.
No new threshold search, model training or dataset reconstruction was performed.

## Questionnaire and calculations

The four sections reuse the shared application layout, navigation, colours and
controls, with progress, Back/Continue actions, accessible errors, native selects,
unit examples, a no-JavaScript server-validation path and a separate review.

1. **About you:** diagnosis context, supported survey sex category, exact age,
   height and weight. Known diabetes/prediabetes uses existing-care guidance.
2. **Health history:** professional hypertension and cholesterol history,
   at least 100 lifetime cigarettes and five-category general health.
3. **Activity:** past-month non-work activity, most-time and next-most-exercise
   activity types, sessions per week/month and usual hours/minutes per session.
   Explicit inactivity and no second activity are separate known responses.
4. **Diet:** past-month frequencies for pure juice, fruit excluding juice,
   beans/lentils/soy, dark-green vegetables, orange vegetables and other
   vegetables. Each supports day/week/month, never and less than monthly.
   These are frequencies, not servings, portions, grams or cups.

Only the Python encoder derives lifestyle features. The JavaScript BMI display
and Laravel seven-feature cross-check are validation aids; neither replaces it.

| Derived feature | Applied source procedure |
| --- | --- |
| `ActivityMinutes` | `PA1MIN_`: official activity MET lookup, sex/age capacity, CDC intensity, frequency and duration rounding, short/excluded activity rules, and double qualifying vigorous minutes before summing both records. |
| `FruitFrequency` | `_FRUTSUM/100`: pure juice plus fruit components; each daily count, weekly count/7 or monthly count/30 rounds to hundredths before summing. |
| `VegetableFrequency` | `_VEGESUM/100`: the four vegetable components, each converted and rounded before summing. |
| Seven shared features | `HighBP, HighChol, BMI, Smoker, GenHlth, Sex, Age`; BMI uses whole-number ties-to-even; model age is the original 1–13 band. |

Monthly activity frequency rounds `sessions * 7 / 30` to three decimals before
weekly duration rounds to whole minutes. Raw sex uses Female=2/Male=1, whereas
the model uses Female=0/Male=1. Estimated maximal oxygen capacity is
`60 - .55*age` for males and `48 - .37*age` for females; functional capacity
is `.60 * maxVO2 / 3.5`, following source rounding. The source lookup and
overrides determine intensity; users do not assign their own intensity.
Activity lasting under ten minutes and documented excluded activities produce
the source-defined zero. Known inactivity is a structural zero.

Dietary source code 555 means never (zero); 300 means less than monthly
(0.02/day). Unknown/refused/missing answers are rejected, never imputed as No
or zero. Although the fitted pipeline contains a research imputer, the user
contract requires complete known finite inputs. Fruit above 16/day, vegetables
above 23/day, activity above 99,999 equivalent minutes/week and unsupported
BMI/age are rejected, not clipped. Unusually large activity totals warn at review.
Supported exact age is 18–99; BMI is 12–98 with the existing height/weight bounds.

The full XPT parity check was read-only: 441,456 rows scanned, 274,681 complete
active records, 107,444 known-inactive records, 256,938 usable exact-age formula
checks, 2,415,002 dietary component checks and 382,621 dietary total checks.
**Zero mismatches** were found in the checked calculated variables. Public age
capping prevents exact-age formula verification above 79; no exact ages were
invented. Twenty anonymous source fixtures retain source inputs/intermediates
for regression tests, without identifiers or target labels.

Sources: [CDC calculated variables, version 4](https://www.cdc.gov/brfss/annual_data/2015/pdf/2015_Calculated_Variables_Version4_08_10_17-508c.pdf),
[CDC 2015 codebook](https://www.cdc.gov/brfss/annual_data/2015/pdf/codebook15_llcp.pdf),
[CDC questionnaire](https://www.cdc.gov/brfss/questionnaires/pdf-ques/2015-brfss-questionnaire-12-29-14.pdf).

## Inference, storage and displays

- `POST /encode/cdc/lifestyle` validates raw answers and returns normalized
  answers, ordered model inputs, derivation versions/signature and encoding hash.
- `POST /predict/cdc/lifestyle` re-encodes raw answers, requires the reviewed
  hash, runs the verified fitted pipeline and applies the frozen threshold.
- Requests never accept a client-supplied unchecked feature vector. The pipeline
  alone applies log1p to the three lifestyle features; no double transform occurs.
- Laravel restricts the service to loopback HTTP, disables redirects, applies
  timeouts and verifies exact model, artifact, dataset, encoder, schema, order,
  finite values, threshold, class and honest explanation metadata.
- Invalid/unknown inputs return validation errors; stale hashes return conflict;
  unavailable/incompatible artifacts fail closed. A failure retains reviewed
  answers for retry and does not silently substitute LR.
- Drafts are owner-, token-, model- and encoder-bound and expire after 30 minutes.
  Confirmation uses consent, CSRF, an idempotency token and atomic persistence.
- Existing columns store family/version/artifact/dataset, full-precision score
  and threshold, encrypted original answers, encrypted derived values and an
  encrypted explanation. Provenance stores recall period, schema, encoder
  signature/hash and calibration status. No migration was needed or run.
  The historical `probability_of_outcome_1` field also carries the score for
  storage compatibility; CDC displays/charts never interpret it as clinical risk.
- RF results show the correct class, date, raw score, threshold, original
  answers and lifestyle units. They provide general follow-up/education links
  and disclaimers, without invented per-person contributions or risk bands.
- Dashboard latest-assessment/history, HTML reports and PDF reports explicitly
  recognize RF. Legacy LR/Pima records remain readable, including after rollback.
  Compatible previous RF results require matching model/version/artifact/dataset,
  threshold/schema, encoder signature/version and calibration status. Threshold
  query parameters use 17 significant digits to preserve the stored double.
  Pima score charts exclude CDC scores.
- Generic completion notifications, report emails and existing reminders reuse
  established behaviour; RF never inherits a Pima score-based alert.
- `/research/model-evaluation` preserves both earlier research comparisons and
  adds separate saved bounded-validation evidence, threshold and local selection
  status. It performs no inference, fitting, threshold search or reconstruction.

## Recommendation compatibility

Lee Wei Quan's recommendation selector and rules remain unchanged. They select
the existing explicitly supported Pima model names; `cdc_random_forest` is not
eligible. An RF-only account produces no Pima recommendation from its RF score.
Existing supported Pima history and preference/education functions continue.

Any later CDC-specific integration needs explicit disease/family/version/artifact
and result-schema approval, ownership and linkage to the saved result, plus a
reviewed non-clinical educational rule mapping. That separate mapping is not
implemented here. No meal plans or exercise programmes were duplicated.

## File inventory

New Python files: `ML/cdc_lifestyle_encoder.py`, `ML/cdc_activity_codes.json`,
`ML/cdc_lifestyle.py`, `ML/check_cdc_lifestyle_parity.py`,
`ML/test_cdc_lifestyle.py`, `ML/tests/fixtures/cdc_lifestyle_golden.json`, and
`ML/cdc_lifestyle_integration_v1.json`. `ML/app.py` only registers the blueprint;
the original `/predict/cdc` implementation is unchanged.

New Laravel files under `web/`:

- Controllers: `AssessmentController`, `CdcLifestyleController`.
- Services: `CdcAssessmentMode`, `CdcLifestyleAssessment`,
  `CdcLifestylePredictionService`, `BoundedCdcEvaluationResults`.
- `config/cdc_assessment.php`.
- Views: `prediction-lifestyle`, `prediction-lifestyle-review`,
  `prediction-lifestyle-result`, `partials/lifestyle-input`,
  `components/lifestyle-values`, `admin/partials/cdc-bounded-validation`.
- JavaScript: `lifestyle-assessment.js`, `lifestyle-inputs.js`.
- Tests: `Feature/CdcLifestyleAssessmentTest.php`,
  `Fixtures/cdc_lifestyle_contract.json`, `Frontend/lifestyle.test.mjs`.

Existing Laravel files minimally extended: `routes/web.php`, `PredictionResult`,
`CdcModelEvaluationController`, `DashboardController`, `resources/js/app.js`,
`resources/css/app.css`, dashboard/admin views, `components/assessment-summary`
and `health-reports/pdf`. This document is also new. The receipt lists exact
paths and hashes. Built Vite assets were refreshed in the ignored build folder.

Before editing, 46 existing dirty/untracked source files were backed up and
verified in `data/integration-preservation-v1/uncommitted-sources.zip` under the
lifestyle experiment. A 349-file baseline confirms only the 11 intended existing
integration paths changed; unrelated work and `.env` remain unchanged. Existing
model bundles, frozen-loader code, datasets and research results were preserved.

## Verification

- Full Laravel suite: **264 passed, zero failures/skips**, including real local
  LR and RF Flask calls. SQLite `:memory:` and fake/array mail isolated all writes.
- New Python encoder/endpoint suite: **12 passed**, including real RF/LR artifact
  inference with fitting forbidden, malformed/stale input and unavailable models.
- Existing lifestyle/bounded research suite: **28 passed**, including saved
  predictions, split/target checks, fitted-state integrity and source parity.
- Frontend: **9 passed**; Vite production build passed; scoped Pint passed.
- A separate read-only check found required local database columns present.
  The actual configured Laravel service successfully encoded and predicted
  synthetic answers through Flask on port 5001 without persistence or email.
- No automated failures remain. Browser visual/usability verification remains
  pending: the computer-use tool stopped because it could not determine the
  current Chrome URL with sufficient confidence. No authenticated user submission
  or visual inspection is claimed. Rendered synthetic previews were generated
  only as test evidence, not as screenshots or a completed browser walkthrough.

### Manual checklist before presentation

Use a controlled local test account and a local mail sink; the normal completion
email workflow still exists. Do not use real clinical data for a demonstration.

1. At desktop and narrow mobile widths, use keyboard navigation through all four
   sections; check focus, labels, progress, Back and review editing.
2. Enter the synthetic contract fixture (35-year-old female, 170 cm, 72.25 kg,
   walking 3/week for 30 minutes, no second activity). Confirm 90 equivalent
   minutes/week, fruit 1/day and vegetables 1.64/day, as specified in the fixture.
3. Try blank/unknown answers, out-of-range BMI, missing activity duration,
   inactivity, second-none, never and less-monthly. Check branching and errors;
   unknown answers must not generate a score. Test existing-care routing.
4. Review and confirm once; verify the RF identity, target wording, date,
   lifestyle units and disclaimer. Refresh/back-submit must not duplicate records.
5. Open dashboard/history, HTML report and PDF; check old LR/Pima records and RF
   units. Check generic completion notification and the local-sink email.
6. Stop the local Flask service temporarily; confirm useful failure/retry without
   a saved assessment or LR substitution, then restart and retry.
7. Exercise the LR switch below; confirm the original form/endpoint and that saved
   RF results remain readable. Restore RF for the supervised prototype.
8. Ask a small number of intended demo users to explain sessions vs minutes,
   frequency vs servings and unknown vs never. Correct comprehension issues
   before presentation; this is interface QA, not another model research cycle.

## Local activation and rollback

`config/cdc_assessment.php` reads `CAREPULSE_CDC_ASSESSMENT`:

- `lifestyle_rf`: detailed flow, allowed only in `local` or `testing`.
- `legacy_lr`: original flow.
- Default: RF only for `APP_ENV=local`; LR elsewhere. PHPUnit forces `testing`
  and new feature tests explicitly opt in. The production guard remains LR even
  if its driver is accidentally configured to RF.

No `.env` or credentials were changed. At completion the local Flask service is
on `http://127.0.0.1:5001` and Laravel on `http://127.0.0.1:8000`. These are
development processes and may need restarting after closing the terminal/laptop.
From the repository root, start Flask without reloading or debug mode:

```powershell
.venv\Scripts\python.exe -B -c "import sys; sys.path.insert(0, 'ML'); from app import app; app.run(host='127.0.0.1', port=5001, debug=False, use_reloader=False)"
```

For rollback, stop the local Laravel process, then in its PowerShell terminal:

```powershell
$env:CAREPULSE_CDC_ASSESSMENT = 'legacy_lr'
cd web
php artisan serve --host=127.0.0.1 --port=8000 --no-reload
```

Use the installed Herd PHP executable if `php` is not on PATH. To restore RF,
restart that local process with the variable set to `lifestyle_rf` (or remove the
process variable to use the local default). If local configuration caching is
introduced, clear/rebuild that local cache after changing the setting. Rollback
needs no migration, model replacement, data conversion or deletion. The original
LR questionnaire, controller/service, frozen artifacts and `/predict/cdc` remain.

The implementation and automated integration gates are complete for a supervised
FYP prototype. Finish the documented browser/comprehension checklist before the
presentation. Clinical or production use is outside this approval.
