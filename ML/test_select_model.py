import unittest

import numpy as np

from app import app, selected_model
from select_model import evaluate, select_threshold


class ModelSelectionTest(unittest.TestCase):
    def test_threshold_maximizes_positive_f1_then_recall(self):
        labels = np.array([0, 0, 1, 1])
        scores = np.array([0.1, 0.2, 0.35, 0.8])

        threshold, metrics = select_threshold(labels, scores)

        self.assertAlmostEqual(threshold, 0.35)
        self.assertEqual(metrics["f1"], 1.0)
        self.assertEqual(metrics["recall"], 1.0)

    def test_real_dataset_selection_and_test_evaluation_are_reproducible(self):
        results = evaluate()

        self.assertEqual(results["experiment"]["rows"], 768)
        self.assertEqual(results["experiment"]["training_rows"], 576)
        self.assertEqual(results["experiment"]["held_out_test_rows"], 192)
        self.assertEqual(results["selection"]["selected_model"], "logistic_regression")
        self.assertAlmostEqual(
            results["selection"]["candidates"]["logistic_regression"][
                "oof_training_metrics"
            ]["f1"],
            0.6926406926406926,
        )
        self.assertAlmostEqual(results["held_out_test"]["metrics"]["f1"], 0.6582278481012658)
        self.assertEqual(
            results["held_out_test"]["metrics"]["confusion_matrix"],
            [[86, 39], [15, 52]],
        )
        self.assertTrue(results["held_out_test"]["alert_eligible"])

    def test_prediction_api_preserves_both_candidate_results(self):
        response = app.test_client().post(
            "/predict",
            json={
                "pregnancies": 2,
                "glucose": 120,
                "blood_pressure": 70,
                "skin_thickness": 20,
                "insulin": 80,
                "bmi": 25.5,
                "diabetes_pedigree_function": 0.5,
                "age": 35,
            },
        )

        self.assertEqual(response.status_code, 200)
        predictions = response.get_json()["predictions"]
        self.assertEqual(list(predictions), ["logistic_regression", "random_forest"])
        self.assertIn(selected_model, predictions)
        prediction = predictions[selected_model]
        self.assertIn(prediction["predicted_outcome"], [0, 1])
        self.assertTrue(0 <= prediction["probability_of_outcome_1"] <= 1)


if __name__ == "__main__":
    unittest.main()
