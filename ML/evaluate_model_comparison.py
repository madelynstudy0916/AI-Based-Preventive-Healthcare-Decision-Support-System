"""Evaluation-only comparison; does not modify the live Flask API or model files."""

import argparse
import hashlib
import json
from pathlib import Path

import numpy as np
import pandas as pd
import sklearn
from sklearn.ensemble import RandomForestClassifier
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    accuracy_score,
    balanced_accuracy_score,
    confusion_matrix,
    f1_score,
    precision_score,
    recall_score,
    roc_auc_score,
)
from sklearn.model_selection import StratifiedKFold
from sklearn.neural_network import MLPClassifier
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "pima-indians-diabetes.csv"
RESULTS_PATH = BASE_DIR / "results" / "model_comparison.json"

COLUMNS = [
    "Pregnancies",
    "Glucose",
    "BloodPressure",
    "SkinThickness",
    "Insulin",
    "BMI",
    "DiabetesPedigreeFunction",
    "Age",
    "Outcome",
]
ZERO_MEANS_MISSING = [
    "Glucose",
    "BloodPressure",
    "SkinThickness",
    "Insulin",
    "BMI",
]
SEED = 42
FOLD_COUNT = 5
METRIC_NAMES = [
    "accuracy",
    "balanced_accuracy",
    "sensitivity_recall",
    "specificity",
    "precision",
    "f1",
    "roc_auc",
]


def build_models() -> dict[str, Pipeline]:
    return {
        "logistic_regression": Pipeline(
            [
                ("imputer", SimpleImputer(strategy="median")),
                ("scaler", StandardScaler()),
                ("model", LogisticRegression(max_iter=1000, random_state=SEED)),
            ]
        ),
        "random_forest": Pipeline(
            [
                ("imputer", SimpleImputer(strategy="median")),
                ("model", RandomForestClassifier(n_estimators=100, random_state=SEED)),
            ]
        ),
        "mlp": Pipeline(
            [
                ("imputer", SimpleImputer(strategy="median")),
                ("scaler", StandardScaler()),
                (
                    "model",
                    MLPClassifier(
                        hidden_layer_sizes=(32, 16),
                        activation="relu",
                        solver="adam",
                        alpha=0.0001,
                        batch_size="auto",
                        learning_rate_init=0.001,
                        max_iter=2000,
                        random_state=SEED,
                    ),
                ),
            ]
        ),
    }


def metric_values(y_true: np.ndarray, y_pred: np.ndarray, score: np.ndarray) -> dict[str, float]:
    matrix = confusion_matrix(y_true, y_pred, labels=[0, 1])
    true_negative, false_positive, false_negative, true_positive = matrix.ravel()

    return {
        "accuracy": float(accuracy_score(y_true, y_pred)),
        "balanced_accuracy": float(balanced_accuracy_score(y_true, y_pred)),
        "sensitivity_recall": float(recall_score(y_true, y_pred, pos_label=1, zero_division=0)),
        "specificity": float(
            true_negative / (true_negative + false_positive)
            if true_negative + false_positive
            else 0.0
        ),
        "precision": float(precision_score(y_true, y_pred, pos_label=1, zero_division=0)),
        "f1": float(f1_score(y_true, y_pred, pos_label=1, zero_division=0)),
        "roc_auc": float(roc_auc_score(y_true, score)),
    }


def evaluate(data_path: Path = DATA_PATH) -> dict:
    if not data_path.is_file():
        raise FileNotFoundError(f"Dataset not found: {data_path}")

    data = pd.read_csv(data_path, header=None, names=COLUMNS)
    if data.isna().any().any():
        raise ValueError("The dataset contains missing values outside the documented zero sentinel.")
    if set(data["Outcome"].unique()) != {0, 1}:
        raise ValueError("Outcome must contain exactly the binary classes 0 and 1.")

    X = data.drop(columns="Outcome").copy()
    X[ZERO_MEANS_MISSING] = X[ZERO_MEANS_MISSING].replace(0, np.nan)
    y = data["Outcome"].to_numpy(dtype=int)

    models = build_models()
    names = [*models, "majority_class_baseline", "majority_vote_ensemble"]
    fold_results = {name: [] for name in names}
    summed_confusion = {name: np.zeros((2, 2), dtype=int) for name in names}
    splitter = StratifiedKFold(n_splits=FOLD_COUNT, shuffle=True, random_state=SEED)

    for fold, (train_indices, test_indices) in enumerate(splitter.split(X, y), start=1):
        X_train = X.iloc[train_indices]
        X_test = X.iloc[test_indices]
        y_train = y[train_indices]
        y_test = y[test_indices]
        fold_predictions = {}

        for name, pipeline in models.items():
            pipeline.fit(X_train, y_train)
            predictions = pipeline.predict(X_test).astype(int)
            scores = pipeline.predict_proba(X_test)[:, 1]
            fold_predictions[name] = predictions
            fold_results[name].append(
                {
                    "fold": fold,
                    "test_size": int(len(test_indices)),
                    "metrics": metric_values(y_test, predictions, scores),
                    "confusion_matrix": confusion_matrix(
                        y_test, predictions, labels=[0, 1]
                    ).tolist(),
                }
            )
            summed_confusion[name] += confusion_matrix(y_test, predictions, labels=[0, 1])

        counts = np.bincount(y_train, minlength=2)
        majority_class = int(np.argmax(counts))
        baseline_predictions = np.full(len(test_indices), majority_class, dtype=int)
        baseline_scores = np.full(len(test_indices), counts[1] / len(y_train), dtype=float)
        fold_results["majority_class_baseline"].append(
            {
                "fold": fold,
                "test_size": int(len(test_indices)),
                "metrics": metric_values(y_test, baseline_predictions, baseline_scores),
                "confusion_matrix": confusion_matrix(
                    y_test, baseline_predictions, labels=[0, 1]
                ).tolist(),
            }
        )
        summed_confusion["majority_class_baseline"] += confusion_matrix(
            y_test, baseline_predictions, labels=[0, 1]
        )

        vote_count = sum(fold_predictions.values())
        ensemble_predictions = (vote_count >= 2).astype(int)
        ensemble_vote_fraction = vote_count.astype(float) / len(models)
        fold_results["majority_vote_ensemble"].append(
            {
                "fold": fold,
                "test_size": int(len(test_indices)),
                "metrics": metric_values(y_test, ensemble_predictions, ensemble_vote_fraction),
                "confusion_matrix": confusion_matrix(
                    y_test, ensemble_predictions, labels=[0, 1]
                ).tolist(),
            }
        )
        summed_confusion["majority_vote_ensemble"] += confusion_matrix(
            y_test, ensemble_predictions, labels=[0, 1]
        )

    model_results = {}
    for name in names:
        metric_summary = {}
        for metric_name in METRIC_NAMES:
            values = [fold["metrics"][metric_name] for fold in fold_results[name]]
            metric_summary[metric_name] = {
                "mean": float(np.mean(values)),
                "std": float(np.std(values, ddof=1)),
            }
        fold_matrices = np.asarray(
            [fold["confusion_matrix"] for fold in fold_results[name]],
            dtype=float,
        )

        model_results[name] = {
            "metrics_across_folds": metric_summary,
            "confusion_matrix_mean_across_folds": fold_matrices.mean(axis=0).tolist(),
            "confusion_matrix_std_across_folds": fold_matrices.std(axis=0, ddof=1).tolist(),
            "confusion_matrix_labels": ["actual_0", "actual_1"],
            "confusion_matrix_prediction_labels": ["predicted_0", "predicted_1"],
            "summed_confusion_matrix": summed_confusion[name].tolist(),
            "folds": fold_results[name],
        }

    return {
        "schema_version": 1,
        "experiment": {
            "dataset": str(data_path.name),
            "dataset_sha256": hashlib.sha256(data_path.read_bytes()).hexdigest(),
            "rows": int(len(data)),
            "features": list(X.columns),
            "outcome": "Outcome (0 or 1)",
            "class_counts": {
                str(label): int(count)
                for label, count in data["Outcome"].value_counts().sort_index().items()
            },
            "cross_validation": {
                "method": "StratifiedKFold",
                "folds": FOLD_COUNT,
                "shuffle": True,
                "random_seed": SEED,
                "same_splits_for_every_candidate": True,
            },
            "preprocessing": (
                "Documented zero-as-missing fields are converted to NaN before splitting; "
                "median imputation is fitted inside each fold's training pipeline. "
                "StandardScaler is fitted inside the training fold for Logistic Regression and MLP."
            ),
            "positive_class": 1,
            "confusion_matrix_layout": "[[true_negative, false_positive], [false_negative, true_positive]]",
            "standard_deviation": "Sample standard deviation across the five fold metric values (ddof=1).",
            "confusion_matrix_standard_deviation": (
                "Element-wise sample standard deviation across the five fold confusion matrices (ddof=1)."
            ),
            "software": {"scikit_learn": sklearn.__version__},
            "candidate_definitions": {
                "logistic_regression": "Median imputation, StandardScaler, LogisticRegression(max_iter=1000, random_state=42); probability threshold 0.5.",
                "random_forest": "Median imputation, RandomForestClassifier(n_estimators=100, random_state=42); default classifier decision threshold.",
                "mlp": (
                    "Median imputation, StandardScaler, MLPClassifier(hidden_layer_sizes=(32, 16), "
                    "activation='relu', solver='adam', alpha=0.0001, batch_size='auto', "
                    "learning_rate_init=0.001, max_iter=2000, random_state=42); "
                    "fixed architecture and settings, no tuning."
                ),
                "majority_class_baseline": (
                    "Predict the most frequent class in that fold's training data; ties select class 0. "
                    "ROC-AUC uses the fold-training class-1 prevalence as the constant score."
                ),
                "majority_vote_ensemble": (
                    "Fit the same-fold Logistic Regression, Random Forest, and MLP models; "
                    "predict class 1 when at least two of the three predict class 1. "
                    "ROC-AUC uses the fraction of member models voting class 1 (0, 1/3, 2/3, 1), "
                    "which is an uncalibrated vote score, not a probability."
                ),
            },
            "metrics": METRIC_NAMES,
            "auc_interpretation": (
                "Model ROC-AUC uses each model's class-1 probability. Ensemble ROC-AUC uses its "
                "vote-fraction score. The constant baseline prevalence score yields a tie-based AUC."
            ),
            "evaluation_scope": (
                "All reported predictions are out-of-fold. No model is refit on all data and no "
                "live model artifact or Flask endpoint is modified."
            ),
        },
        "models": model_results,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", type=Path, default=DATA_PATH, help="Path to the headerless Pima CSV.")
    parser.add_argument("--output", type=Path, default=RESULTS_PATH, help="Path for machine-readable JSON results.")
    args = parser.parse_args()

    results = evaluate(args.data)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(results, indent=2) + "\n", encoding="utf-8")

    print(f"Evaluation results saved to: {args.output}")
    print(f"Rows: {results['experiment']['rows']}")
    print(f"Fold sizes: {[fold['test_size'] for fold in results['models']['mlp']['folds']]}")
    print()
    print(f"{'Model':<26} {'Accuracy':>10} {'Bal. acc.':>10} {'Recall':>10} {'Specificity':>12} {'Precision':>10} {'F1':>10} {'ROC-AUC':>10}")
    for name, result in results["models"].items():
        metrics = result["metrics_across_folds"]
        print(
            f"{name:<26} "
            + " ".join(f"{metrics[metric]['mean']:.3f}+/-{metrics[metric]['std']:.3f}".rjust(13)
                       for metric in METRIC_NAMES)
        )
    for name, result in results["models"].items():
        print(f"\n{name} summed confusion matrix [[TN, FP], [FN, TP]]:")
        print(np.array(result["summed_confusion_matrix"]))


if __name__ == "__main__":
    main()
