# Shared system integration contract

## Current user assessment contract: CDC V2

The ordinary user's `/prediction` route collects four sections and produces
exactly ten CDC BRFSS inputs in this order: `HighBP`, `HighChol`, `BMI`, `Smoker`,
`PhysActivity`, `Fruits`, `Veggies`, `GenHlth`, `Sex`, `Age`. It validates a
server-side review and calls the saved 10-feature Logistic Regression pipeline
at internal `/predict/cdc`. Version: `cdc-lr-10-v2.0.0`; validation threshold:
`0.5435921636671758`; artifact directory: `ML/models/cdc-10/`. No training occurs
in an HTTP request. The separate previous-diagnosis answer allows both No and
Not sure and retains their distinction; it is never sent as a model feature.

One CDC assessment still creates one owned `health_records` row and one
`prediction_results` row. Actual age and calculated BMI belong in the health
record; legacy-only measurements remain null. Added encrypted snapshots hold
questionnaire inputs, exact feature codes and verified linear explanations.
Full-precision model scores/thresholds, dataset fingerprint and fitted-model
identity are persisted separately from the legacy decimal probability field.
Clients cannot supply trusted model results or ownership. Repeated confirmed
tokens resolve to the original result; an explicit new current survey is a
new health-information submission. CDC notices remain generic.

Both evaluation pages and historical Pima/21-feature CDC rows remain available.
Pima, CDC 21-feature and CDC 10-feature scores must not be merged into a single
calibrated trend. Compare CDC scores only when version, fitted-model identity
and dataset match. US income, education and healthcare-coverage questions are
absent from the active assessment. Missing or unsupported answers stop scoring
without a substitute. Existing recommendation and education engines remain unchanged.

The additive `2026_11_03_081352_add_cdc_assessment_metadata` migration is still
pending on shared Supabase. **Do not apply it without explicit owner approval
and a verified backup.** The controller checks schema before querying tokens
and returns a friendly 503 with retained review on missing schema/save errors.
No successful save is claimed until the database transaction commits.

See [CDC user assessment V2](../docs/cdc-user-assessment-v2.md) for the full
contract, commands, schema, approval plan, tests and report updates. V1 used
`cdc-lr-21-v1.0.0`; its artifacts and saved results remain historical. The
following Pima description is retained as historical integration documentation.

This Laravel application is the identity and record owner for the shared system. Recommendation, health-education, and future admin features must use the existing `users.id` primary key and Laravel authentication session. Do not create a second user table or derive an identity from submitted measurements. On server-side requests, obtain the ID from the authenticated Laravel user; never accept a client-supplied user ID as authorization.

## Agreed prediction data

One new assessment creates one `health_records` row and one related `prediction_results` row for the selected model. The selected candidate is derived by `ML/train_model.py` from `ML/data/pima-indians-diabetes.csv`: stratified five-fold out-of-fold training predictions compare positive-class F1, then recall and ROC-AUC. The chosen threshold maximizes positive-class F1 on out-of-fold training scores; threshold ties prefer higher recall and then the higher threshold. A stratified held-out test set is used once for final evaluation, not selection.

`ML/results/model_selection.json` records the dataset hash, candidate metrics, selected model/version, threshold, held-out results, confusion matrix, and whether the generic performance gate allows higher-estimated-likelihood in-app alerts. `ML/app.py` loads only the selected model artifact and returns its result. New Laravel predictions persist that one result, with the selected classification threshold applied to its probability. The `prediction_results` table retains historical rows from earlier dual-model assessments; those records are not rewritten. User-facing dashboard, health records, and report views display only the selected model's saved result, without exposing its model name. The tutor-facing admin evaluation page identifies both candidates and the measured selection results.

The project uses Pima dataset Outcome class 1 as the positive classification target. A score at or above the selected training-derived threshold may be described only as a higher estimated likelihood of that dataset outcome. It is a prototype classification, not a diagnosis or clinically validated risk category. A held-out gate disables alerts when selected-model test F1 does not exceed the all-positive reference F1 or test ROC-AUC does not exceed 0.5.

To reproduce evaluation and train the selected deployment artifact, run `python ML/train_model.py` from the repository root using the checked-in Python environment. Restart the ML API after retraining. Do not select a model from historical user records or from the held-out test results.

Assessment-completed and eligible higher-estimated-likelihood notifications remain unchanged: they are private in-app records, deduplicated by health-record ID, and link to the report for that assessment date. Health-update reminders have an independent opt-in preference and per-user 7-, 14-, or 30-day interval. They are due only when the latest saved health-information submission is at least one full selected interval old; repeating a prediction with identical submitted information does not reset that clock. Users without records, disabled reminders, and unverified email addresses are excluded. Each health-update cycle has independent in-app and email delivery tracking. Health-update reminders currently take the sole routine-email slot, with a limit of one routine reminder email per user per Malaysia calendar day; future routine reminder types must follow that priority/limit. The scheduler checks daily in `Asia/Kuala_Lumpur`; `health-reminders:dry-run` is read-only. A separate authenticated record-only form accepts available partial information without running a prediction or requiring tests. No daily activity reminder or monthly summary is implemented.

## Provisional user preferences

The Laravel user account may store two optional, user-editable prototype preferences: `food_pattern` (`no_preference`, `plant_forward`, `vegetarian`, `vegan`, `pescatarian`) and `movement_interest` (`no_preference`, `walking`, `cycling`, `swimming`, `dancing`, `gardening`). These are provisional values pending review with the Personalized Health Recommendation and Education System lead and tutor. They belong to the authenticated existing user and are not health measurements. They must not affect either prediction model or create a risk category.

The current rule-based recommendation foundation only selects education knowledge-base cards. Cards are categorized as `diet` or `activity` and may target one value from the matching preference list. An untargeted card (`target_preference` is null) is general to all users within its category. A targeted card is eligible only when its target exactly matches the corresponding saved preference; a missing preference matches only untargeted cards. Only published cards are displayed. Each matched card explains the preference/category match and identifies the published article as its content source. These are general educational resources, not individualized diet/exercise plans, diagnoses, medical advice, or risk mappings. The application has no separate content approval or external citation/provenance field; administrators are instructed to publish only reviewed and approved general education content, and the published status is currently the visibility gate.

## Health information and limitations

The associated health record contains the exact submitted measurements: `pregnancies`, `glucose`, `blood_pressure`, `skin_thickness`, `insulin`, `bmi`, `diabetes_pedigree_function`, and `age`, plus `measured_at` for the actual measurement date and time. `assessment_date` remains the prediction assessment timestamp. Existing health records are preserved and have `measured_at` backfilled from `created_at` (or `assessment_date` if `created_at` is missing). These are sensitive health information. Other modules should receive only the minimum fields required for their purpose, through an authenticated server-side integration scoped to the same `user_id`.

The models were trained on the Pima Indians Diabetes dataset, whose participants are Pima Indian women aged 21 and older. Applicability to other populations has not been established. Their outputs are experimental prototype estimates, not medically validated risks and not diagnoses. Recommendation or education features must preserve this population limitation and must not present model output as diagnosis or treatment advice.

Input validation uses the observed non-missing ranges in the checked-in training CSV: pregnancies 0–17, glucose 44–199, blood pressure 24–122, skin thickness 7–99, insulin 14–846, BMI 18.2–67.1, diabetes pedigree function 0.078–2.42, and age 21–81. Pregnancies and age are whole numbers. As in the training preprocessing, zero is accepted as a missing-measurement sentinel for glucose, blood pressure, skin thickness, insulin, and BMI; the model pipeline imputes those values. These are training-data domain checks, not medical reference ranges.

`ML_MODEL_VERSION` labels the deployed model artifact version stored with each prediction. Increment it when deploying a changed model artifact.
