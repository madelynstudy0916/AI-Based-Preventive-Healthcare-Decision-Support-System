# Shared system integration contract

This Laravel application is the identity and record owner for the shared system. Recommendation, health-education, and future admin features must use the existing `users.id` primary key and Laravel authentication session. Do not create a second user table or derive an identity from submitted measurements. On server-side requests, obtain the ID from the authenticated Laravel user; never accept a client-supplied user ID as authorization.

## Agreed prediction data

One assessment creates one `health_records` row and two related `prediction_results` rows:

- `logistic_regression` and `random_forest` remain separate model results.
- Each result carries `predicted_outcome` (`0` or `1`), `probability_of_outcome_1` (`0` to `1`), `assessment_date`, `model_name`, and `model_version`.
- Both results refer to the same health record and authenticated `user_id`.

The current API does not select a winner or return a combined estimate. Integrating modules must consume the two model-specific results as separate estimates; do not average them or silently treat either one as a clinically agreed risk score. Any future canonical/consensus outcome requires an explicit project decision and a versioned contract change.

## Provisional user preferences

The Laravel user account may store two optional, user-editable prototype preferences: `food_pattern` (`no_preference`, `plant_forward`, `vegetarian`, `vegan`, `pescatarian`) and `movement_interest` (`no_preference`, `walking`, `cycling`, `swimming`, `dancing`, `gardening`). These are provisional values pending review with the Personalized Health Recommendation and Education System lead and tutor. They belong to the authenticated existing user and are not health measurements. They must not affect either prediction model or create a risk category.

The current rule-based recommendation foundation only selects education knowledge-base cards. Cards are categorized as `diet` or `activity` and may target one value from the matching preference list. An untargeted card (`target_preference` is null) is general to all users within its category. A targeted card is eligible only when its target exactly matches the corresponding saved preference; a missing preference matches only untargeted cards. Only published cards are displayed. Each matched card explains the preference/category match and identifies the published article as its content source. These are general educational resources, not individualized diet/exercise plans, diagnoses, medical advice, or risk mappings. The application has no separate content approval or external citation/provenance field; administrators are instructed to publish only reviewed and approved general education content, and the published status is currently the visibility gate.

## Health information and limitations

The associated health record contains the exact submitted measurements: `pregnancies`, `glucose`, `blood_pressure`, `skin_thickness`, `insulin`, `bmi`, `diabetes_pedigree_function`, and `age`, plus `measured_at` for the actual measurement date and time. `assessment_date` remains the prediction assessment timestamp. Existing health records are preserved and have `measured_at` backfilled from `created_at` (or `assessment_date` if `created_at` is missing). These are sensitive health information. Other modules should receive only the minimum fields required for their purpose, through an authenticated server-side integration scoped to the same `user_id`.

The models were trained on the Pima Indians Diabetes dataset, whose participants are Pima Indian women aged 21 and older. Applicability to other populations has not been established. Their outputs are experimental prototype estimates, not medically validated risks and not diagnoses. Recommendation or education features must preserve this population limitation and must not present model output as diagnosis or treatment advice.

Input validation uses the observed non-missing ranges in the checked-in training CSV: pregnancies 0–17, glucose 44–199, blood pressure 24–122, skin thickness 7–99, insulin 14–846, BMI 18.2–67.1, diabetes pedigree function 0.078–2.42, and age 21–81. Pregnancies and age are whole numbers. As in the training preprocessing, zero is accepted as a missing-measurement sentinel for glucose, blood pressure, skin thickness, insulin, and BMI; the model pipeline imputes those values. These are training-data domain checks, not medical reference ranges.

`ML_MODEL_VERSION` labels the deployed model artifact version stored with each prediction. Increment it when deploying a changed model artifact.
