"""Bounded-selection regressions; never fit any estimator or overwrite research."""
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import numpy as np
import pandas as pd

from ml_experiments.cdc_lifestyle_comparison.bounded_artifacts import feature_schema, load_artifact, validate_inputs
from ml_experiments.cdc_lifestyle_comparison.bounded_validation import (
    ARTIFACTS, OUTPUT, PREDICTIONS, POLICY, threshold_candidates,
)
from ml_experiments.cdc_lifestyle_comparison.sources import sha256
from ml_experiments.cdc_lifestyle_comparison.sources import PROCESSED, VERSION as PARENT_VERSION
from ml_experiments.cdc_lifestyle_comparison.evaluation import metrics


class BoundedThresholdTest(unittest.TestCase):
    def test_selector_enforces_both_lr_constraints_including_exact_equal_precision(self):
        y = np.array([1, 0, 1, 0, 1, 0, 1, 0])
        score = np.array([.9, .8, .7, .6, .5, .4, .3, .2])
        table, selected = threshold_candidates(y, score, [[3, 1], [2, 2]])
        self.assertEqual(selected["threshold"], .7)
        self.assertEqual(selected["confusion_matrix"], [[3, 1], [2, 2]])
        self.assertEqual(int(table.eligible.sum()), 1)

    def test_objective_is_highest_f1_not_highest_precision_among_eligible_points(self):
        y = np.array([1, 1, 0, 1, 0, 0])
        score = np.array([.9, .8, .7, .6, .5, .4])
        _, selected = threshold_candidates(y, score, [[2, 1], [1, 2]])
        self.assertEqual(selected["threshold"], .6)
        self.assertEqual(selected["confusion_matrix"], [[2, 1], [0, 3]])
        self.assertAlmostEqual(selected["f1"], 6/7)

    def test_no_eligible_point_returns_none_without_relaxing_the_rule(self):
        table, selected = threshold_candidates(np.array([1, 1, 0, 0]), np.array([.3, .2, .9, .8]), [[2, 0], [0, 2]])
        self.assertIsNone(selected)
        self.assertFalse(table.eligible.any())

    def test_equal_f1_prefers_higher_recall_and_is_independent_of_row_order(self):
        y, score = np.array([1, 0, 0, 1, 0]), np.array([.9, .8, .7, .6, .5])
        _, selected = threshold_candidates(y, score, [[1, 2], [1, 1]])
        _, reverse = threshold_candidates(y[::-1], score[::-1], [[1, 2], [1, 1]])
        self.assertEqual(selected["threshold"], .6)
        self.assertEqual(selected, reverse)

    def test_equal_scores_are_a_single_cutoff_and_use_greater_or_equal(self):
        y, score = np.array([1, 1, 0, 0]), np.array([.8, .6, .6, .2])
        table, selected = threshold_candidates(y, score, [[1, 1], [0, 2]])
        self.assertEqual(len(table), 3)
        self.assertEqual(selected["threshold"], .6)
        self.assertEqual(metrics(y, score, selected["threshold"])["confusion_matrix"], selected["confusion_matrix"])

    def test_nonfinite_scores_and_mismatched_reference_labels_are_rejected(self):
        for score in [np.array([.1, np.nan]), np.array([.1, 1.1])]:
            with self.assertRaises(ValueError):
                threshold_candidates(np.array([0, 1]), score, [[1, 0], [0, 1]])
        with self.assertRaises(ValueError):
            threshold_candidates(np.array([0, 1]), np.array([.1, .9]), [[2, 0], [0, 1]])

    def test_research_imputer_does_not_allow_unknown_user_inputs_or_wrong_feature_order(self):
        schema = feature_schema("detailed")
        frame = pd.DataFrame([[1, 0, 28, 0, 150, 1.5, 2, 3, 0, 7]], columns=schema["features"])
        validate_inputs(frame, schema)
        for altered in [frame.iloc[:, ::-1], frame.assign(FruitFrequency=np.nan), frame.assign(ActivityMinutes=-1), frame.assign(Sex=True)]:
            with self.assertRaises(ValueError):
                validate_inputs(altered, schema)


class SavedBoundedArtifactTest(unittest.TestCase):
    def setUp(self):
        if not (ARTIFACTS / "reproduced/binary/manifest.json").exists():
            self.skipTest("Reproduction artifacts are not present yet; no fits occur in tests.")

    def test_both_saved_rf_pipelines_load_with_fit_forbidden_and_reject_tampering_before_deserialization(self):
        for representation in ["binary", "detailed"]:
            with patch("sklearn.pipeline.Pipeline.fit", side_effect=AssertionError("Tests must never fit")):
                pipeline, metadata, schema = load_artifact(ARTIFACTS / "reproduced" / representation)
            self.assertEqual(metadata["training_partition"]["rows"], 204375)
            self.assertEqual(metadata["class_labels"]["1"], "Reported diabetes")
            self.assertTrue(metadata["research_only"])
            self.assertEqual(list(pipeline.feature_names_in_), schema["features"])
        with tempfile.TemporaryDirectory() as temporary:
            directory = Path(temporary)
            original = ARTIFACTS / "reproduced/detailed"
            for name in ["pipeline.joblib", "metadata.json", "feature_schema.json", "manifest.json"]:
                (directory / name).write_bytes((original / name).read_bytes())
            (directory / "pipeline.joblib").write_bytes(b"tampered executable serialization")
            with patch("ml_experiments.cdc_lifestyle_comparison.bounded_artifacts.joblib.load") as loader:
                with self.assertRaisesRegex(ValueError, "integrity"):
                    load_artifact(directory)
                loader.assert_not_called()

    def test_saved_threshold_is_the_validation_only_optimum_and_not_a_test_optimum(self):
        if not (OUTPUT / "threshold_freeze.json").exists():
            self.skipTest("Validation selection has not run.")
        frozen = json.loads((OUTPUT / "threshold_freeze.json").read_text())
        predictions = pd.read_csv(PREDICTIONS / "common-validation-predictions.csv", float_precision="round_trip")
        self.assertEqual(frozen["policy"], POLICY)
        self.assertFalse(frozen["test_data_used_for_selection"])
        self.assertEqual(len(predictions), 19996)
        actual = predictions.Diabetes_binary.to_numpy()
        baseline = metrics(actual, predictions.deployed_lr.to_numpy(), frozen["baseline_thresholds"]["deployed_lr"])
        _, selected = threshold_candidates(actual, predictions.rf_detailed.to_numpy(), baseline["confusion_matrix"])
        self.assertEqual(selected, frozen["selected"])
        self.assertEqual(baseline, frozen["baseline_metrics"]["deployed_lr"])

    def test_final_saved_predictions_match_all_reported_metrics_and_the_prior_freeze(self):
        if not (OUTPUT / "final_evaluation.json").exists():
            self.skipTest("Held-out evaluation has not run.")
        report = json.loads((OUTPUT / "final_evaluation.json").read_text())
        frozen = json.loads((OUTPUT / "threshold_freeze.json").read_text())
        predictions = pd.read_csv(PREDICTIONS / "common-test-predictions.csv", float_precision="round_trip")
        self.assertEqual(len(predictions), 21655)
        self.assertEqual(report["threshold_freeze_sha256"], sha256(OUTPUT / "threshold_freeze.json"))
        self.assertLess(frozen["frozen_at_utc"], report["evaluated_at_utc"])
        self.assertFalse(report["genuinely_untouched_confirmation_available"])
        self.assertFalse(report["deployment_activated"])
        for model, expected in report["metrics"].items():
            actual = metrics(predictions.Diabetes_binary.to_numpy(), predictions[model].to_numpy(), report["thresholds"][model])
            self.assertEqual(actual, expected)
        for evidence in report["reproduction"].values():
            self.assertLessEqual(evidence["max_absolute_score_error"], 1e-12)
            self.assertEqual(evidence["original_threshold_label_mismatches"], 0)
        if frozen["selected"] is not None:
            _, metadata, _ = load_artifact(ARTIFACTS / "candidate/detailed")
            self.assertEqual(metadata["threshold"], frozen["selected"]["threshold"])
        else:
            self.assertFalse((ARTIFACTS / "candidate").exists())

    def test_prototype_package_preserves_fitted_state_and_known_scores_without_activation(self):
        if not (OUTPUT / "prototype_artifact.json").exists():
            self.skipTest("No A-approved prototype package is present.")
        import joblib

        evidence = json.loads((OUTPUT / "prototype_artifact.json").read_text())
        with patch("sklearn.pipeline.Pipeline.fit", side_effect=AssertionError("No further fits")):
            pipeline, metadata, schema = load_artifact(ARTIFACTS / "prototype/detailed")
            self.assertEqual(joblib.hash(pipeline, hash_name="sha1"), evidence["fitted_pipeline_signature"])
            self.assertFalse(evidence["activation_performed"])
            self.assertEqual(evidence["model_fits_during_packaging"], 0)
            self.assertEqual(metadata["feature_configuration"], "detailed_lifestyle_10")
            self.assertEqual(metadata["class_labels"]["1"], "Reported diabetes")
            predictions = pd.read_csv(PREDICTIONS / "common-validation-predictions.csv", float_precision="round_trip").iloc[:32]
            cohort = pd.read_csv(PROCESSED / f"cohort-{PARENT_VERSION}.csv").set_index("respondent_id")
            inputs = cohort.loc[predictions.respondent_id, schema["features"]]
            validate_inputs(inputs, schema)
            np.testing.assert_allclose(pipeline.predict_proba(inputs)[:, 1], predictions.rf_detailed, rtol=0, atol=1e-12)


if __name__ == "__main__":
    unittest.main()
