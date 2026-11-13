"""Evaluation contracts; synthetic fixtures never write research result files."""
import tempfile
import unittest
from pathlib import Path

import numpy as np
import pandas as pd

from ml_experiments.cdc.experiment import partition_indices
from ml_experiments.cdc_lifestyle_comparison.evaluation import (
    BINARY, DETAILED, metrics, log_lifestyle, paired_differences, validate_cohort,
)
from ml_experiments.cdc_lifestyle_comparison.reconstruction import reconstruct_frame
from ml_experiments.cdc_lifestyle_comparison.sources import save_json
from test_reconstruction import raw_fixture


class EvaluationTest(unittest.TestCase):
    def test_invalid_missing_and_nonfinite_inputs_and_duplicate_people_are_rejected(self):
        cohort, _ = reconstruct_frame(raw_fixture())
        validate_cohort(cohort)
        for column, value in [("Sex", 2), ("Age", 14), ("GenHlth", 0), ("BMI", 25.5), ("ActivityMinutes", -1), ("FruitFrequency", np.nan), ("VegetableFrequency", np.inf), ("HighBP", "unknown")]:
            changed = cohort.copy()
            if isinstance(value, str):
                changed[column] = changed[column].astype(object)
            changed.loc[0, column] = value
            with self.assertRaises(ValueError):
                validate_cohort(changed)
        cohort.loc[1, "respondent_id"] = cohort.loc[0, "respondent_id"]
        with self.assertRaisesRegex(ValueError, "duplicate"):
            validate_cohort(cohort)

    def test_both_representations_share_one_reproducible_grouped_split(self):
        cohort, _ = reconstruct_frame(raw_fixture())
        cohort.loc[150:179, BINARY] = cohort.loc[:29, BINARY].to_numpy()
        first = partition_indices(cohort[BINARY], cohort.Diabetes_binary.to_numpy(dtype=int), 42)
        second = partition_indices(cohort[BINARY], cohort.Diabetes_binary.to_numpy(dtype=int), 42)
        group_ids = pd.MultiIndex.from_frame(cohort[BINARY]).factorize()[0]
        observed = set()
        for name, indices in first.items():
            np.testing.assert_array_equal(indices, second[name])
            self.assertTrue(set(group_ids[indices]).isdisjoint(observed))
            observed.update(group_ids[indices])
            self.assertEqual(set(cohort.iloc[indices].Diabetes_binary), {0, 1})
        self.assertEqual(sum(map(len, first.values())), len(cohort))

    def test_log_transform_preserves_seven_shared_predictors_and_zero(self):
        cohort, _ = reconstruct_frame(raw_fixture())
        selected = cohort[DETAILED]
        transformed = log_lifestyle(selected)
        pd.testing.assert_frame_equal(selected.drop(columns=DETAILED[4:7]), transformed.drop(columns=DETAILED[4:7]))
        self.assertTrue(transformed.loc[selected.ActivityMinutes.eq(0), "ActivityMinutes"].eq(0).all())
        self.assertAlmostEqual(transformed.iloc[0].FruitFrequency, np.log1p(selected.iloc[0].FruitFrequency))

    def test_metrics_use_the_frozen_threshold_and_known_confusion_matrix(self):
        result = metrics(np.array([0, 0, 1, 1]), np.array([.1, .4, .35, .8]), .5)
        self.assertEqual(result["confusion_matrix"], [[2, 0], [1, 1]])
        self.assertEqual(result["accuracy"], .75)
        self.assertEqual(result["precision"], 1)
        self.assertEqual(result["recall_sensitivity"], .5)
        self.assertEqual(result["specificity"], 1)
        self.assertAlmostEqual(result["f1"], 2 / 3)
        self.assertAlmostEqual(result["roc_auc"], .75)
        self.assertAlmostEqual(result["average_precision"], 5 / 6)
        self.assertAlmostEqual(result["brier_score"], .158125)

    def test_paired_bootstrap_identical_predictions_have_zero_difference_and_interval(self):
        target = np.tile([0, 0, 1, 1], 16)
        scores = np.tile([.1, .4, .35, .8], 16)
        result = paired_differences(target, scores, scores, .5, .5, np.arange(64), repetitions=40)
        self.assertEqual(result["valid_repetitions"], 40)
        for value in result["metrics"].values():
            self.assertEqual(value, {"difference": 0., "lower": 0., "upper": 0.})

    def test_versioned_output_cannot_overwrite_existing_results(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "research.json"
            save_json(path, {"fixture": True})
            with self.assertRaises(FileExistsError):
                save_json(path, {"fixture": False})
            self.assertIn('"fixture": true', path.read_text())


if __name__ == "__main__":
    unittest.main()
