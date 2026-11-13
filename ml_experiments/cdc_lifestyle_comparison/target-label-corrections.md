# Verified target wording corrections — final QA, 9 November 2026

The original three-class→binary conversion places prediabetes in **class 0**;
only reported diabetes is class 1. The new direct comparison covers all 253,680
rows with zero feature-row or label mismatches. See the versioned reconstruction
audit and original author notebook preserved under ignored raw sources.

The final QA corrected presentation and documentation as listed below. Class 1
means **reported diabetes**. Class 0 means **other included statuses: no diabetes,
prediabetes/borderline and pregnancy-only diabetes**. This is a cross-sectional
survey classification, not diagnosis or prediction of future disease onset.
No numeric labels, model scores, thresholds, fitted parameters, partitions or
API responses changed. No models were retrained or data reconstructed.

| Affected file | Final QA disposition |
| --- | --- |
| `ML/cdc_model.py` | Corrected future export label text only; export was not run. Inference code is unchanged. |
| `ML/models/cdc/metadata.json` | Frozen historical metadata; intentionally preserved with its matching bundle. Its positive-class text is inaccurate and must not be used in the report. |
| `ML/models/cdc-10/metadata.json` | Same frozen-metadata exception for the active ten-feature model. |
| `ML/models/cdc/pipeline.joblib` | Preserved byte-for-byte; embedded historical metadata has the same wording error. |
| `ML/models/cdc-10/pipeline.joblib` | Preserved byte-for-byte; same embedded-metadata constraint. |
| `ml_experiments/cdc/experiment.py` | Corrected label/target/limitation strings only. |
| `ml_experiments/cdc/results/dataset_audit.json` | Corrected target descriptions only; counts and audit evidence preserved. |
| `ml_experiments/cdc/results/cdc_evaluation.json` | Corrected labels and target limitation only; every numeric result, threshold, curve and partition preserved. |
| `ml_experiments/cdc/README.md` | Corrected target and interpretation; documented the metadata exception. |
| `web/app/Models/PredictionResult.php` | Corrected shared display labels used by saved results, dashboard summaries, history and report/PDF views. |
| `web/resources/views/prediction-result.blade.php` | Corrected source-target explanation. |
| `web/resources/views/admin/cdc-model-evaluation.blade.php` | Corrected original experiment target labels, matrix headings and limitations; distinguished the two experiments and deployed artifact. |
| `web/resources/views/admin/partials/lifestyle-evaluation.blade.php` | Removed obsolete notice about incorrect labels above; confirmed both experiments share the target and use distinct cohorts. |
| `web/resources/views/public/how-our-ai-works.blade.php` | Clarified classification score, source target and absence of a future-onset claim. |
| `docs/cdc-user-assessment-v1.md`, `docs/cdc-user-assessment-v2.md` | Added dated target clarifications; retained historical implementation context. |
| `README.md` | Corrected target and current ten-feature configuration; linked the separate lifestyle study. |

The preliminary questionnaire's “diabetes or prediabetes” diagnosis question is
a valid routing/context question, not itself an incorrect target mapping. Its
corresponding assertion in `web/tests/Feature/CdcPredictionTest.php` need not be
changed for this correction. Do not replace every occurrence of “prediabetes”
indiscriminately.

Recommended display definition: **class 1 = self-reported diabetes; class 0 =
no diabetes, prediabetes/borderline, or pregnancy-only diabetes**. Unknown/refused
status was excluded. Class 0 does not establish medical safety or clinical health.

No prediction recalculation, target relabelling, threshold change, migration or
training is needed to correct these words. If artifact metadata is later corrected,
preserve the old bundles, update JSON and embedded metadata together with their
checksum, verify unchanged fitted weights/preprocessing/thresholds and test loader
compatibility. Never edit just the JSON beside an unchanged executable bundle.
The risk was flagged before edits in final QA. That coordinated artifact
maintenance was not performed because this review preserves the fitted
artifacts and inference behavior. Current application displays do not consume
the frozen `class_labels` text; they use the corrected presentation above.

The original lifestyle reproducibility manifest remains a historical record of
the completed run. The original CDC experiment source subsequently changed in
label text only; its recorded run-time hash must not be silently replaced with
the later source hash. The versioned lifestyle evaluation and reconstruction
audit remain unchanged.
