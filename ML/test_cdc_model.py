"""Artifact and HTTP contract tests. Generated data are test fixtures only."""
import json
import math
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import numpy as np
import pandas as pd

from cdc_model import CdcModel, FEATURES, FULL_FEATURES, MODEL_VERSION, LEGACY_ARTIFACT_DIR, export_model, validate_features

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "ml_experiments" / "cdc"))
sys.path.insert(0, str(ROOT / "ml_experiments" / "cdc" / "tests"))
from test_experiment import valid_frame
from experiment import DATASET_FILENAME, build_pipeline, partition_indices, select_threshold, TARGET
import app as prediction_app


class CdcArtifactTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temporary = tempfile.TemporaryDirectory()
        cls.directory = Path(cls.temporary.name)
        cls.csv = cls.directory / DATASET_FILENAME
        cls.data = valid_frame(240)
        cls.data.to_csv(cls.csv, index=False)
        cls.artifacts = cls.directory / "artifacts"
        cls.metadata = export_model(cls.csv, cls.artifacts)
        cls.model = CdcModel(cls.artifacts)
        cls.values = {name: int(cls.data.iloc[0][name]) for name in FEATURES}

    @classmethod
    def tearDownClass(cls):
        cls.temporary.cleanup()

    def test_export_reuses_original_train_and_validation_partitions(self):
        data = self.data
        target = data[TARGET].to_numpy(dtype=int)
        partitions = partition_indices(data[FULL_FEATURES], target)
        expected = build_pipeline("logistic_regression")
        expected.fit(data.iloc[partitions["train"]][FEATURES], target[partitions["train"]])
        expected_threshold = select_threshold(target[partitions["validation"]], expected.predict_proba(data.iloc[partitions["validation"]][FEATURES])[:, 1])
        self.assertEqual(self.metadata["threshold"], expected_threshold)
        np.testing.assert_array_equal(expected.named_steps["scaler"].mean_, self.model.pipeline.named_steps["scaler"].mean_)
        np.testing.assert_array_equal(expected.named_steps["model"].coef_, self.model.pipeline.named_steps["model"].coef_)
        self.assertEqual(self.metadata["features"], FEATURES)
        self.assertEqual(self.metadata["model_version"], MODEL_VERSION)
        self.assertIn("index_sha256", self.metadata["partitions"]["test"])

    def test_exact_transformation_contributions_reconstruct_score(self):
        result = self.model.predict(dict(reversed(list(self.values.items()))))
        expected = self.model.pipeline.predict_proba(pd.DataFrame([self.values], columns=FEATURES))[0, 1]
        self.assertEqual(result["score"], expected)
        explanation = result["explanation"]
        total = explanation["intercept"] + sum(item["value"] for item in explanation["contributions"])
        self.assertAlmostEqual(total, explanation["log_odds"], places=11)
        self.assertAlmostEqual(1 / (1 + math.exp(-total)), expected, places=12)
        self.assertEqual([item["feature"] for item in explanation["contributions"]], FEATURES)
        self.assertEqual(result["predicted_outcome"], int(expected >= result["threshold"]))

    def test_validation_rejects_missing_unknown_extra_nonfinite_and_fractional_inputs(self):
        invalid = [None, [], {}, {**self.values, "Pregnancies": 1}]
        invalid += [{**self.values, field: value} for field, value in [
            ("Sex", "unknown"), ("Sex", True), ("Sex", 2), ("Age", 0), ("Age", 14),
            ("BMI", 25.5), ("BMI", 99), ("Income", 0), ("Education", 7),
            ("MentHlth", 31), ("PhysHlth", -1), ("HighBP", float("nan")), ("BMI", float("inf")), ("BMI", 10**400),
        ]]
        for values in invalid:
            with self.subTest(values=repr(values)):
                with self.assertRaises(ValueError):
                    validate_features(values)
        for sex in [0, 1]:
            self.assertEqual(validate_features({**self.values, "Sex": sex})["Sex"], sex)
        self.assertEqual(len(validate_features(self.values)), 10)
        self.assertEqual(FEATURES, ['HighBP', 'HighChol', 'BMI', 'Smoker', 'PhysActivity', 'Fruits', 'Veggies', 'GenHlth', 'Sex', 'Age'])

    def test_missing_and_tampered_artifacts_fail_closed_before_deserialization(self):
        missing = CdcModel(self.directory / "missing")
        self.assertIsNone(missing.pipeline)
        self.assertIn("export", missing.error)
        tampered = self.directory / "tampered"
        tampered.mkdir(exist_ok=True)
        (tampered / "metadata.json").write_text(json.dumps(self.metadata), encoding="utf-8")
        (tampered / "pipeline.joblib").write_bytes(b"untrusted invalid bytes")
        with patch("cdc_model.joblib.load", side_effect=AssertionError("must verify checksum first")) as loader:
            self.assertIsNone(CdcModel(tampered).pipeline)
            loader.assert_not_called()

    def test_incompatible_metadata_is_not_loaded(self):
        incompatible = self.directory / "incompatible"
        incompatible.mkdir(exist_ok=True)
        for key, value in [("scikit_learn_version", "0.0"), ("features", FEATURES[::-1]), ("threshold", float("nan")), ("model_version", "unrecognised")]:
            metadata = {**self.metadata, key: value}
            (incompatible / "metadata.json").write_text(json.dumps(metadata), encoding="utf-8")
            with patch("cdc_model.joblib.load") as loader:
                self.assertIsNone(CdcModel(incompatible).pipeline)
                loader.assert_not_called()

    def test_missing_csv_reports_setup_failure(self):
        with self.assertRaises(FileNotFoundError):
            export_model(self.directory / "missing" / DATASET_FILENAME, self.directory / "unused")

    def test_http_endpoint_uses_loaded_pipeline_and_never_trains(self):
        with patch.object(prediction_app, "cdc_model", self.model), patch("sklearn.pipeline.Pipeline.fit", side_effect=AssertionError("HTTP must never train")):
            client = prediction_app.app.test_client()
            response = client.post("/predict/cdc", json=self.values)
            self.assertEqual(response.status_code, 200)
            self.assertEqual(response.json["score"], self.model.predict(self.values)["score"])
            self.assertEqual(response.json["features"], FEATURES)
            self.assertEqual(client.post("/predict/cdc", json={"Sex": 0}).status_code, 422)
            self.assertEqual(client.post("/predict/cdc", data="bad", content_type="application/json").status_code, 422)
        with patch.object(prediction_app, "cdc_model", CdcModel(self.directory / "missing")):
            response = prediction_app.app.test_client().post("/predict/cdc", json=self.values)
            self.assertEqual(response.status_code, 503)
            self.assertEqual(response.json["code"], "cdc_setup_required")

    def test_local_deployment_artifact_is_served_when_present(self):
        if prediction_app.cdc_model.pipeline is None:
            self.skipTest("Export the local deployment artifact to run this additional smoke test.")
        with patch("sklearn.pipeline.Pipeline.fit", side_effect=AssertionError("HTTP must never train")):
            response = prediction_app.app.test_client().post("/predict/cdc", json=self.values)
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json["model_version"], MODEL_VERSION)
        self.assertEqual(response.json["artifact_id"], prediction_app.cdc_model.metadata["artifact_id"])
        self.assertEqual(response.json["threshold"], prediction_app.cdc_model.metadata["threshold"])
        self.assertEqual(response.json["feature_configuration"], 'simplified_10')
        self.assertEqual(prediction_app.cdc_model.pipeline.named_steps['model'].coef_.shape, (1, 10))

    def test_legacy_21_feature_artifact_and_payload_cannot_be_used_by_active_endpoint(self):
        if LEGACY_ARTIFACT_DIR.is_dir():
            self.assertIsNone(CdcModel(LEGACY_ARTIFACT_DIR).pipeline)
        full_values = {name: int(self.data.iloc[0][name]) for name in FULL_FEATURES}
        self.assertEqual(prediction_app.app.test_client().post('/predict/cdc', json=full_values).status_code, 422)


if __name__ == "__main__":
    unittest.main()
