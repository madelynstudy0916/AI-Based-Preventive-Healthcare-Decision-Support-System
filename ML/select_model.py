"""Select and evaluate a prototype model using training-only cross-validation."""

import argparse
import hashlib
import json
from pathlib import Path

import numpy as np
import pandas as pd
import sklearn
from sklearn.metrics import (
    accuracy_score,
    confusion_matrix,
    f1_score,
    precision_score,
    recall_score,
    roc_auc_score,
)
from sklearn.model_selection import StratifiedKFold, cross_val_predict, train_test_split

from evaluate_model_comparison import (
    COLUMNS,
    DATA_PATH,
    FOLD_COUNT,
    SEED,
    ZERO_MEANS_MISSING,
    build_models,
)

BASE_DIR = Path(__file__).resolve().parent
RESULTS_PATH = BASE_DIR / "results" / "model_selection.json"
MODEL_NAMES = ("logistic_regression", "random_forest")
TEST_SIZE = 0.25


def calculate_metrics(y_true: np.ndarray, predictions: np.ndarray, scores: np.ndarray) -> dict:
    matrix = confusion_matrix(y_true, predictions, labels=[0, 1])
    true_negative, false_positive, false_negative, true_positive = matrix.ravel()

    return {
        "accuracy": float(accuracy_score(y_true, predictions)),
        "precision": float(precision_score(y_true, predictions, pos_label=1, zero_division=0)),
        "recall": float(recall_score(y_true, predictions, pos_label=1, zero_division=0)),
        "specificity": float(
            true_negative / (true_negative + false_positive)
            if true_negative + false_positive
            else 0.0
        ),
        "f1": float(f1_score(y_true, predictions, pos_label=1, zero_division=0)),
        "roc_auc": float(roc_auc_score(y_true, scores)),
        "confusion_matrix": matrix.astype(int).tolist(),
    }


def select_threshold(y_true: np.ndarray, scores: np.ndarray) -> tuple[float, dict]:
    best = None
    for threshold in np.unique(np.concatenate(([0.0], scores, [1.0]))):
        predictions = (scores >= threshold).astype(int)
        metrics = calculate_metrics(y_true, predictions, scores)
        candidate = (metrics["f1"], metrics["recall"], float(threshold))
        if best is None or candidate > best[0]:
            best = (candidate, float(threshold), metrics)

    return best[1], best[2]


def evaluate(data_path: Path = DATA_PATH, model_version: str = "1.0.0") -> dict:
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
    X_train, X_test, y_train, y_test = train_test_split(
        X,
        y,
        test_size=TEST_SIZE,
        random_state=SEED,
        stratify=y,
    )
    splitter = StratifiedKFold(n_splits=FOLD_COUNT, shuffle=True, random_state=SEED)
    candidates = build_models()
    candidate_results = {}

    for name in MODEL_NAMES:
        scores = cross_val_predict(
            candidates[name],
            X_train,
            y_train,
            cv=splitter,
            method="predict_proba",
        )[:, 1]
        threshold, metrics = select_threshold(y_train, scores)
        metrics.pop("confusion_matrix")
        candidate_results[name] = {
            "threshold_from_oof_training_predictions": threshold,
            "oof_training_metrics": metrics,
            "oof_training_confusion_matrix": calculate_metrics(
                y_train, (scores >= threshold).astype(int), scores
            )["confusion_matrix"],
        }
    selected_model = max(
        MODEL_NAMES,
        key=lambda name: (
            candidate_results[name]["oof_training_metrics"]["f1"],
            candidate_results[name]["oof_training_metrics"]["recall"],
            candidate_results[name]["oof_training_metrics"]["roc_auc"],
        ),
    )
    threshold = candidate_results[selected_model]["threshold_from_oof_training_predictions"]
    final_model = candidates[selected_model]
    final_model.fit(X_train, y_train)
    test_scores = final_model.predict_proba(X_test)[:, 1]
    test_metrics = calculate_metrics(y_test, (test_scores >= threshold).astype(int), test_scores)
    positive_prevalence = float(np.mean(y_test))
    positive_only_f1 = 2 * positive_prevalence / (1 + positive_prevalence)
    alert_eligible = (
        test_metrics["f1"] > positive_only_f1
        and test_metrics["roc_auc"] > 0.5
    )

    return {
        "schema_version": 1,
        "experiment": {
            "dataset": data_path.name,
            "dataset_sha256": hashlib.sha256(data_path.read_bytes()).hexdigest(),
            "rows": int(len(data)),
            "training_rows": int(len(y_train)),
            "held_out_test_rows": int(len(y_test)),
            "features": list(X.columns),
            "outcome": "Pima dataset Outcome (0 or 1)",
            "positive_class": 1,
            "train_test_split": {
                "method": "stratified train_test_split",
                "test_fraction": TEST_SIZE,
                "random_seed": SEED,
            },
            "cross_validation": {
                "method": "StratifiedKFold",
                "folds": FOLD_COUNT,
                "shuffle": True,
                "random_seed": SEED,
            },
            "preprocessing": (
                "Documented zero-as-missing fields are converted to NaN before splitting; "
                "median imputation is fitted inside each training fold. StandardScaler is "
                "fitted inside the training fold for Logistic Regression."
            ),
            "candidate_definitions": {
                "logistic_regression": (
                    "Median imputation, StandardScaler, "
                    "LogisticRegression(max_iter=1000, random_state=42)."
                ),
                "random_forest": (
                    "Median imputation, RandomForestClassifier(n_estimators=100, random_state=42)."
                ),
            },
            "evaluation_order": (
                "Candidate models and thresholds are selected using only stratified out-of-fold "
                "training predictions. The selected model is evaluated once on the held-out test set."
            ),
            "software": {"scikit_learn": sklearn.__version__},
        },
        "selection": {
            "primary_metric": "positive-class F1",
            "tie_breakers": ["positive-class recall", "ROC-AUC"],
            "selected_model": selected_model,
            "model_version": model_version,
            "threshold_rule": (
                "For each candidate, maximize positive-class F1 on out-of-fold training predictions; "
                "break F1 ties by higher recall, then by the higher threshold."
            ),
            "candidates": candidate_results,
        },
        "held_out_test": {
            "threshold": threshold,
            "metrics": test_metrics,
            "alert_eligible": alert_eligible,
            "alert_gate": {
                "rule": (
                    "Alerts are enabled only when held-out positive-class F1 exceeds the "
                    "all-positive reference F1 and held-out ROC-AUC exceeds 0.5."
                ),
                "all_positive_reference_f1": positive_only_f1,
            },
            "limitation": (
                "This is a prototype classification evaluation on the Pima dataset, not clinical "
                "validation. Its population applicability is unestablished and it is not a diagnosis."
            ),
        },
    }


def save_results(results: dict, output_path: Path = RESULTS_PATH) -> None:
    output_path.parent.mkdir(parents=True, exist_ok=True)
    output_path.write_text(json.dumps(results, indent=2) + "\n", encoding="utf-8")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", type=Path, default=DATA_PATH)
    parser.add_argument("--output", type=Path, default=RESULTS_PATH)
    parser.add_argument("--model-version", default="1.0.0")
    args = parser.parse_args()

    results = evaluate(args.data, args.model_version)
    save_results(results, args.output)
    print(f"Evaluation saved to: {args.output}")
    print(f"Selected model: {results['selection']['selected_model']}")
    print(f"Selected threshold: {results['held_out_test']['threshold']:.6f}")
    for name, candidate in results["selection"]["candidates"].items():
        print(f"{name} OOF training metrics: {candidate['oof_training_metrics']}")
    print(f"Held-out test metrics: {results['held_out_test']['metrics']}")
    print(f"Higher-likelihood alerts enabled: {results['held_out_test']['alert_eligible']}")


if __name__ == "__main__":
    main()
