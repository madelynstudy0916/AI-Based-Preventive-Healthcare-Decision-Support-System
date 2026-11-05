import unittest
from pathlib import Path

import numpy as np
import pandas as pd

from experiment import (
    COLUMNS,
    DATASET_FILENAME,
    FEATURES,
    DATA_PATH,
    SIMPLIFIED_FEATURES,
    TARGET,
    audit_dataset,
    calculate_metrics,
    load_dataset,
    partition_indices,
    run_experiment,
    select_threshold,
    validate_dataset,
)


def valid_frame(row_count=200):
    rows = []
    for index in range(row_count):
        row = {
            "Diabetes_binary": index % 2,
            "HighBP": (index // 2) % 2,
            "HighChol": (index // 3) % 2,
            "CholCheck": (index // 4) % 2,
            "BMI": 18 + index % 70,
            "Smoker": (index // 5) % 2,
            "Stroke": (index // 6) % 2,
            "HeartDiseaseorAttack": (index // 7) % 2,
            "PhysActivity": (index // 8) % 2,
            "Fruits": (index // 9) % 2,
            "Veggies": (index // 10) % 2,
            "HvyAlcoholConsump": (index // 11) % 2,
            "AnyHealthcare": (index // 12) % 2,
            "NoDocbcCost": (index // 13) % 2,
            "GenHlth": 1 + index % 5,
            "MentHlth": index % 31,
            "PhysHlth": (index * 2) % 31,
            "DiffWalk": (index // 14) % 2,
            "Sex": (index // 15) % 2,
            "Age": 1 + index % 13,
            "Education": 1 + index % 6,
            "Income": 1 + index % 8,
        }
        rows.append(row)
    return pd.DataFrame(rows, columns=COLUMNS)


class CdcExperimentTest(unittest.TestCase):
    def test_supplied_dataset_has_expected_row_and_column_counts(self):
        if not DATA_PATH.is_file():
            self.skipTest("The manually downloaded CDC CSV is not present.")

        data = load_dataset(DATA_PATH)

        self.assertEqual(len(data), 253680)
        self.assertEqual(len(data.columns), 22)
        self.assertEqual(data[TARGET].value_counts().to_dict(), {0: 218334, 1: 35346})

    def test_feature_and_target_mapping_matches_documented_configurations(self):
        data = validate_dataset(valid_frame())

        self.assertEqual(list(data.columns), COLUMNS)
        self.assertEqual(list(data.drop(columns=TARGET).columns), FEATURES)
        self.assertEqual(
            SIMPLIFIED_FEATURES,
            [
                "HighBP",
                "HighChol",
                "BMI",
                "Smoker",
                "PhysActivity",
                "Fruits",
                "Veggies",
                "GenHlth",
                "Sex",
                "Age",
            ],
        )
        self.assertEqual(set(data[TARGET].unique()), {0, 1})

    def test_csv_validation_rejects_missing_columns_values_and_invalid_codes(self):
        data = valid_frame()
        with self.assertRaisesRegex(ValueError, "exactly the expected"):
            validate_dataset(data.drop(columns="Income"))

        data.loc[0, "Age"] = np.nan
        with self.assertRaisesRegex(ValueError, "missing or non-numeric"):
            validate_dataset(data)

        data = valid_frame()
        data.loc[0, "HighBP"] = 2
        with self.assertRaisesRegex(ValueError, "outside documented coding ranges"):
            validate_dataset(data)

    def test_dataset_filename_is_exact(self):
        with self.assertRaisesRegex(ValueError, DATASET_FILENAME):
            load_dataset(Path(DATASET_FILENAME.replace(".csv", "-balanced.csv")))

    def test_missing_dataset_file_is_reported(self):
        missing_path = DATA_PATH.parent / "missing" / DATASET_FILENAME
        with self.assertRaises(FileNotFoundError):
            load_dataset(missing_path)

    def test_grouped_partitions_are_reproducible_stratified_and_disjoint(self):
        data = validate_dataset(valid_frame())
        features = data[FEATURES]
        target = data[TARGET].to_numpy(dtype=int)
        first = partition_indices(features, target, random_seed=37)
        second = partition_indices(features, target, random_seed=37)

        for name in ("train", "validation", "test"):
            np.testing.assert_array_equal(first[name], second[name])
            self.assertEqual(set(target[first[name]]), {0, 1})
        self.assertEqual(
            set(np.concatenate(list(first.values()))),
            set(range(len(data))),
        )
        group_ids = pd.MultiIndex.from_frame(features[SIMPLIFIED_FEATURES]).factorize(sort=False)[0]
        group_sets = {
            name: set(group_ids[indices].tolist())
            for name, indices in first.items()
        }
        self.assertFalse(group_sets["train"] & group_sets["validation"])
        self.assertFalse(group_sets["train"] & group_sets["test"])
        self.assertFalse(group_sets["validation"] & group_sets["test"])

    def test_dataset_audit_reports_duplicates_and_sensitive_features_without_dropping_rows(self):
        data = valid_frame()
        duplicated = pd.concat([data, data.iloc[[0]]], ignore_index=True)
        audit = audit_dataset(duplicated, "test-hash")

        self.assertEqual(audit["record_count"], len(duplicated))
        self.assertGreater(audit["duplicates"]["exact_duplicate_observations_after_first"], 0)
        self.assertEqual(audit["sha256"], "test-hash")
        self.assertIn("Sex", [item["feature"] for item in audit["sensitive_demographic_features"]])
        self.assertTrue(audit["licence_status"])

    def test_metric_calculation_and_validation_threshold_selection(self):
        actual = np.array([0, 0, 1, 1])
        predicted = np.array([0, 1, 0, 1])
        probability = np.array([0.1, 0.4, 0.7, 0.8])
        metrics = calculate_metrics(actual, predicted, probability)

        self.assertEqual(metrics["confusion_matrix"], [[1, 1], [1, 1]])
        self.assertAlmostEqual(metrics["accuracy"], 0.5)
        self.assertAlmostEqual(metrics["recall_sensitivity"], 0.5)
        self.assertAlmostEqual(metrics["specificity"], 0.5)
        self.assertAlmostEqual(metrics["f1"], 0.5)
        self.assertAlmostEqual(metrics["roc_auc"], 1.0)
        self.assertAlmostEqual(metrics["brier_score"], 0.075)
        threshold = select_threshold(actual, probability)
        self.assertAlmostEqual(threshold, 0.7)

    def test_experiment_metrics_are_reproducible_on_test_only_fixture_data(self):
        fixture = valid_frame()
        first = run_experiment(fixture, "test-fixture-hash", random_seed=37)
        second = run_experiment(fixture, "test-fixture-hash", random_seed=37)

        self.assertEqual(first["experiment"]["partitions"], second["experiment"]["partitions"])
        for model_key, first_model in first["models"].items():
            second_model = second["models"][model_key]
            self.assertAlmostEqual(first_model["threshold"], second_model["threshold"], places=6)
            for metrics_name in ("training_metrics", "validation_metrics", "test_metrics"):
                first_metrics = first_model[metrics_name]
                second_metrics = second_model[metrics_name]
                self.assertEqual(
                    first_metrics["confusion_matrix"],
                    second_metrics["confusion_matrix"],
                )
                for metric in (
                    "accuracy",
                    "precision",
                    "recall_sensitivity",
                    "specificity",
                    "f1",
                    "roc_auc",
                    "precision_recall_auc",
                    "brier_score",
                ):
                    self.assertAlmostEqual(
                        first_metrics[metric],
                        second_metrics[metric],
                        places=6,
                    )


if __name__ == "__main__":
    unittest.main()
