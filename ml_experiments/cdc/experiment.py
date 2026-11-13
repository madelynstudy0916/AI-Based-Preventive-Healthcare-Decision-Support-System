"""Reproducible, evaluation-only experiments for the prepared CDC BRFSS dataset."""

from __future__ import annotations

import argparse
import hashlib
import json
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

import numpy as np
import pandas as pd
import sklearn
from sklearn.ensemble import RandomForestClassifier
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    accuracy_score,
    average_precision_score,
    brier_score_loss,
    confusion_matrix,
    f1_score,
    precision_recall_curve,
    precision_score,
    recall_score,
    roc_auc_score,
    roc_curve,
)
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "raw" / "diabetes_binary_health_indicators_BRFSS2015.csv"
RESULTS_DIR = BASE_DIR / "results"
AUDIT_PATH = RESULTS_DIR / "dataset_audit.json"
RESULTS_PATH = RESULTS_DIR / "cdc_evaluation.json"
DATASET_FILENAME = "diabetes_binary_health_indicators_BRFSS2015.csv"
DATASET_SOURCE = "https://www.kaggle.com/datasets/alexteboul/diabetes-health-indicators-dataset"
SEED = 42
MODEL_VERSION = "cdc-brfss-binary-1.0.0"
CLASS_LABELS = ["Other included statuses (0)", "Reported diabetes (1)"]

FEATURES = [
    "HighBP",
    "HighChol",
    "CholCheck",
    "BMI",
    "Smoker",
    "Stroke",
    "HeartDiseaseorAttack",
    "PhysActivity",
    "Fruits",
    "Veggies",
    "HvyAlcoholConsump",
    "AnyHealthcare",
    "NoDocbcCost",
    "GenHlth",
    "MentHlth",
    "PhysHlth",
    "DiffWalk",
    "Sex",
    "Age",
    "Education",
    "Income",
]
TARGET = "Diabetes_binary"
COLUMNS = [TARGET, *FEATURES]
SIMPLIFIED_FEATURES = [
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
]
FEATURE_CONFIGURATIONS = {
    "full": FEATURES,
    "simplified": SIMPLIFIED_FEATURES,
}
BINARY_FEATURES = [
    "HighBP",
    "HighChol",
    "CholCheck",
    "Smoker",
    "Stroke",
    "HeartDiseaseorAttack",
    "PhysActivity",
    "Fruits",
    "Veggies",
    "HvyAlcoholConsump",
    "AnyHealthcare",
    "NoDocbcCost",
    "DiffWalk",
    "Sex",
]
VALUE_RANGES = {
    TARGET: (0, 1),
    **{feature: (0, 1) for feature in BINARY_FEATURES},
    "BMI": (12, 98),
    "GenHlth": (1, 5),
    "MentHlth": (0, 30),
    "PhysHlth": (0, 30),
    "Age": (1, 13),
    "Education": (1, 6),
    "Income": (1, 8),
}


def validate_dataset(data: pd.DataFrame) -> pd.DataFrame:
    """Validate the complete schema and coding domains without dropping rows."""
    if list(data.columns) != COLUMNS:
        raise ValueError(
            "The CSV must contain exactly the expected target and 21 feature columns "
            "in their documented order."
        )
    if data.empty:
        raise ValueError("The dataset contains no observations.")

    numeric = data.apply(pd.to_numeric, errors="coerce")
    if numeric.isna().any().any():
        missing = numeric.columns[numeric.isna().any()].tolist()
        raise ValueError(f"The dataset contains missing or non-numeric values: {missing}")
    values = numeric.to_numpy(dtype=np.float64)
    if not np.isfinite(values).all():
        raise ValueError("The dataset contains non-finite values.")

    fractional_columns = [
        column
        for column in numeric.columns
        if not np.equal(numeric[column].to_numpy(), np.floor(numeric[column].to_numpy())).all()
    ]
    if fractional_columns:
        raise ValueError(f"Expected integer-coded values in: {fractional_columns}")

    invalid_values = {}
    for column, (minimum, maximum) in VALUE_RANGES.items():
        invalid = sorted(
            int(value)
            for value in numeric.loc[
                (numeric[column] < minimum) | (numeric[column] > maximum), column
            ].unique()
        )
        if invalid:
            invalid_values[column] = invalid[:20]
    if invalid_values:
        raise ValueError(f"Unexpected values outside documented coding ranges: {invalid_values}")

    if set(numeric[TARGET].unique()) != {0, 1}:
        raise ValueError("Diabetes_binary must contain both classes 0 and 1.")

    return numeric


def load_dataset(path: Path = DATA_PATH) -> pd.DataFrame:
    if path.name != DATASET_FILENAME:
        raise ValueError(f"Expected the exact dataset filename: {DATASET_FILENAME}")
    if not path.is_file():
        raise FileNotFoundError(f"Dataset not found: {path}")
    return validate_dataset(pd.read_csv(path))


def _class_distribution(target: pd.Series | np.ndarray) -> dict[str, dict[str, float | int]]:
    labels = np.asarray(target, dtype=int)
    counts = np.bincount(labels, minlength=2)
    total = int(counts.sum())
    return {
        str(label): {
            "count": int(counts[label]),
            "proportion": float(counts[label] / total) if total else 0.0,
        }
        for label in (0, 1)
    }


def audit_dataset(data: pd.DataFrame, dataset_sha256: str) -> dict[str, Any]:
    validated = validate_dataset(data)
    features = validated[FEATURES]
    feature_duplicate_rows = int(features.duplicated(keep="first").sum())
    duplicate_feature_groups = features.duplicated(keep=False)
    conflicting_duplicate_groups = int(
        validated.loc[duplicate_feature_groups]
        .groupby(FEATURES, dropna=False)[TARGET]
        .nunique()
        .gt(1)
        .sum()
    )
    simplified_features = validated[SIMPLIFIED_FEATURES]
    simplified_duplicate_rows = int(simplified_features.duplicated(keep="first").sum())
    simplified_duplicate_groups = simplified_features.duplicated(keep=False)
    simplified_conflicting_groups = int(
        validated.loc[simplified_duplicate_groups]
        .groupby(SIMPLIFIED_FEATURES, dropna=False)[TARGET]
        .nunique()
        .gt(1)
        .sum()
    )
    exact_duplicate_rows = int(validated.duplicated(keep="first").sum())

    return {
        "schema_version": 1,
        "dataset": DATASET_FILENAME,
        "source": DATASET_SOURCE,
        "underlying_source": "2015 US Behavioral Risk Factor Surveillance System (BRFSS)",
        "dataset_identifier": f"sha256:{dataset_sha256}",
        "sha256": dataset_sha256,
        "record_count": int(len(validated)),
        "column_count": int(len(validated.columns)),
        "feature_count": len(FEATURES),
        "columns": list(validated.columns),
        "feature_types": {
            "binary": BINARY_FEATURES,
            "continuous_integer": ["BMI"],
            "ordinal_or_count": [
                "GenHlth",
                "MentHlth",
                "PhysHlth",
                "Age",
                "Education",
                "Income",
            ],
        },
        "valid_ranges": {
            column: {"minimum": minimum, "maximum": maximum}
            for column, (minimum, maximum) in VALUE_RANGES.items()
        },
        "observed_ranges": {
            column: {
                "minimum": int(validated[column].min()),
                "maximum": int(validated[column].max()),
            }
            for column in validated.columns
        },
        "missing_values": {
            column: int(validated[column].isna().sum())
            for column in validated.columns
        },
        "unexpected_values": {},
        "target": {
            "column": TARGET,
            "class_0": "Other included statuses: no diabetes, prediabetes/borderline, or pregnancy-only diabetes",
            "class_1": "Reported diabetes",
            "distribution": _class_distribution(validated[TARGET]),
        },
        "duplicates": {
            "exact_duplicate_observations_after_first": exact_duplicate_rows,
            "rows_repeating_an_input_feature_vector_after_first": feature_duplicate_rows,
            "feature_groups_with_conflicting_target_labels": conflicting_duplicate_groups,
            "rows_repeating_a_simplified_feature_vector_after_first": simplified_duplicate_rows,
            "simplified_feature_groups_with_conflicting_target_labels": simplified_conflicting_groups,
            "handling": (
                "No observations are removed. Rows sharing an identical simplified 10-feature "
                "input vector are assigned to a single partition. This also keeps identical "
                "21-feature inputs together and limits leakage in both configurations."
            ),
        },
        "sensitive_demographic_features": [
            {"feature": "Sex", "codes": [0, 1], "note": "Demographic attribute."},
            {
                "feature": "Age",
                "codes": list(range(1, 14)),
                "note": "Age category code; not an exact age.",
            },
            {"feature": "Education", "codes": list(range(1, 7)), "note": "Socioeconomic proxy."},
            {"feature": "Income", "codes": list(range(1, 9)), "note": "Socioeconomic proxy."},
        ],
        "licence_status": (
            "The local CSV does not include a licence statement. Confirm the Kaggle uploader's "
            "terms and the original CDC/BRFSS data terms before redistribution."
        ),
        "limitations": [
            "Prepared, cross-sectional US survey observations; this outcome is not a time-defined prediction of future diabetes onset.",
            "BRFSS data include self-reported responses and may contain reporting or recall bias.",
            "Survey-derived findings are not validated for Malaysian users.",
            "Dataset provenance and redistribution licence remain to be confirmed.",
        ],
    }


def partition_indices(
    features: pd.DataFrame,
    target: np.ndarray,
    random_seed: int = SEED,
) -> dict[str, np.ndarray]:
    """Create reproducible splits that keep duplicate inputs to both models together."""
    if len(features) != len(target):
        raise ValueError("Features and target must have the same number of observations.")
    if len(features) < 20:
        raise ValueError("At least 20 observations are required for grouped stratification.")

    groups = pd.MultiIndex.from_frame(features[SIMPLIFIED_FEATURES]).factorize(sort=False)[0]
    group_class_counts = np.zeros((int(groups.max()) + 1, 2), dtype=np.int64)
    np.add.at(group_class_counts, (groups, target), 1)

    fractions = np.asarray([0.70, 0.15, 0.15])
    target_class_counts = fractions[:, None] * group_class_counts.sum(axis=0)
    assigned_class_counts = np.zeros_like(target_class_counts)
    group_sizes = group_class_counts.sum(axis=1)
    rng = np.random.default_rng(random_seed)
    group_order = np.lexsort((rng.random(len(group_sizes)), -group_sizes))
    group_partition = np.full(len(group_sizes), -1, dtype=np.int8)

    for group_index in group_order:
        candidate_scores = []
        for partition_index in range(3):
            projected = assigned_class_counts.copy()
            projected[partition_index] += group_class_counts[group_index]
            normalized_error = (
                (projected - target_class_counts) / np.maximum(target_class_counts, 1)
            )
            candidate_scores.append(float(np.square(normalized_error).sum()))
        selected_partition = int(np.argmin(candidate_scores))
        group_partition[group_index] = selected_partition
        assigned_class_counts[selected_partition] += group_class_counts[group_index]

    row_partition = group_partition[groups]
    partitions = {
        "train": np.flatnonzero(row_partition == 0),
        "validation": np.flatnonzero(row_partition == 1),
        "test": np.flatnonzero(row_partition == 2),
    }
    if any(len(indices) == 0 for indices in partitions.values()):
        raise ValueError("Grouped stratification produced an empty partition.")
    for name, indices in partitions.items():
        if len(np.unique(target[indices])) != 2:
            raise ValueError(f"The {name} partition does not contain both target classes.")
    group_sets = {
        name: set(groups[indices].tolist())
        for name, indices in partitions.items()
    }
    if (
        group_sets["train"] & group_sets["validation"]
        or group_sets["train"] & group_sets["test"]
        or group_sets["validation"] & group_sets["test"]
    ):
        raise RuntimeError("An identical input-feature group crossed data partitions.")

    return partitions


def build_pipeline(algorithm: str, random_seed: int = SEED) -> Pipeline:
    if algorithm == "logistic_regression":
        return Pipeline(
            [
                ("imputer", SimpleImputer(strategy="median")),
                ("scaler", StandardScaler()),
                (
                    "model",
                    LogisticRegression(
                        C=1.0,
                        class_weight="balanced",
                        max_iter=1000,
                        random_state=random_seed,
                        solver="lbfgs",
                    ),
                ),
            ]
        )
    if algorithm == "random_forest":
        return Pipeline(
            [
                ("imputer", SimpleImputer(strategy="median")),
                (
                    "model",
                    RandomForestClassifier(
                        class_weight="balanced_subsample",
                        max_depth=16,
                        max_features="sqrt",
                        min_samples_leaf=2,
                        n_estimators=100,
                        n_jobs=2,
                        random_state=random_seed,
                    ),
                ),
            ]
        )
    raise ValueError(f"Unsupported algorithm: {algorithm}")


def calculate_metrics(
    actual: np.ndarray,
    predicted: np.ndarray,
    probability: np.ndarray,
) -> dict[str, Any]:
    matrix = confusion_matrix(actual, predicted, labels=[0, 1])
    true_negative, false_positive, false_negative, true_positive = (
        int(value) for value in matrix.ravel()
    )
    specificity_denominator = true_negative + false_positive
    return {
        "accuracy": float(accuracy_score(actual, predicted)),
        "precision": float(precision_score(actual, predicted, zero_division=0)),
        "recall_sensitivity": float(recall_score(actual, predicted, zero_division=0)),
        "specificity": (
            float(true_negative / specificity_denominator)
            if specificity_denominator
            else None
        ),
        "f1": float(f1_score(actual, predicted, zero_division=0)),
        "roc_auc": float(roc_auc_score(actual, probability)),
        "precision_recall_auc": float(average_precision_score(actual, probability)),
        "brier_score": float(brier_score_loss(actual, probability)),
        "confusion_matrix": matrix.astype(int).tolist(),
    }


def select_threshold(actual: np.ndarray, probability: np.ndarray) -> float:
    precision, recall, thresholds = precision_recall_curve(actual, probability)
    if len(thresholds) == 0:
        return 0.5
    f1_values = (
        2 * precision[:-1] * recall[:-1]
        / np.maximum(precision[:-1] + recall[:-1], np.finfo(float).eps)
    )
    best_f1 = np.max(f1_values)
    best_indices = np.flatnonzero(np.isclose(f1_values, best_f1))
    best_index = max(
        best_indices,
        key=lambda index: (recall[index], thresholds[index]),
    )
    return float(thresholds[best_index])


def _sample_curve(x_values: np.ndarray, y_values: np.ndarray, limit: int = 201) -> dict[str, list[float]]:
    if len(x_values) <= limit:
        selected = np.arange(len(x_values))
    else:
        selected = np.unique(np.linspace(0, len(x_values) - 1, limit).astype(int))
    return {
        "x": [float(value) for value in x_values[selected]],
        "y": [float(value) for value in y_values[selected]],
    }


def _calibration_data(actual: np.ndarray, probability: np.ndarray, bins: int = 10) -> dict[str, list]:
    edges = np.linspace(0.0, 1.0, bins + 1)
    assignments = np.minimum(np.digitize(probability, edges[1:-1]), bins - 1)
    mean_predicted = []
    fraction_positive = []
    counts = []
    for bin_index in range(bins):
        selected = assignments == bin_index
        if selected.any():
            mean_predicted.append(float(np.mean(probability[selected])))
            fraction_positive.append(float(np.mean(actual[selected])))
            counts.append(int(selected.sum()))
    return {
        "mean_predicted_probability": mean_predicted,
        "observed_positive_fraction": fraction_positive,
        "count": counts,
    }


def _subgroup_metrics(
    actual: np.ndarray,
    predicted: np.ndarray,
    probability: np.ndarray,
) -> dict[str, Any]:
    result = calculate_metrics(actual, predicted, probability) if len(np.unique(actual)) == 2 else None
    if result is None:
        matrix = confusion_matrix(actual, predicted, labels=[0, 1])
        tn, fp, fn, tp = (int(value) for value in matrix.ravel())
        result = {
            "accuracy": float(accuracy_score(actual, predicted)),
            "precision": float(precision_score(actual, predicted, zero_division=0)),
            "recall_sensitivity": float(recall_score(actual, predicted, zero_division=0)),
            "specificity": float(tn / (tn + fp)) if tn + fp else None,
            "f1": float(f1_score(actual, predicted, zero_division=0)),
            "roc_auc": None,
            "precision_recall_auc": None,
            "brier_score": float(brier_score_loss(actual, probability)),
            "confusion_matrix": matrix.astype(int).tolist(),
        }
    return result


def evaluate_subgroups(
    test_rows: pd.DataFrame,
    actual: np.ndarray,
    predicted: np.ndarray,
    probability: np.ndarray,
) -> dict[str, Any]:
    subgroup_values: dict[str, Any] = {"sex_code": {}, "age_category": {}}
    for code in (0, 1):
        mask = test_rows["Sex"].to_numpy(dtype=int) == code
        if mask.any():
            subgroup_values["sex_code"][str(code)] = {
                "count": int(mask.sum()),
                "metrics": _subgroup_metrics(actual[mask], predicted[mask], probability[mask]),
            }

    age_codes = test_rows["Age"].to_numpy(dtype=int)
    age_bands = {
        "18-39 years (codes 1-4)": np.isin(age_codes, [1, 2, 3, 4]),
        "40-59 years (codes 5-8)": np.isin(age_codes, [5, 6, 7, 8]),
        "60+ years (codes 9-13)": np.isin(age_codes, [9, 10, 11, 12, 13]),
    }
    for label, mask in age_bands.items():
        if mask.any():
            subgroup_values["age_category"][label] = {
                "count": int(mask.sum()),
                "metrics": _subgroup_metrics(actual[mask], predicted[mask], probability[mask]),
            }
    return subgroup_values


def _model_parameters(algorithm: str, random_seed: int) -> dict[str, Any]:
    if algorithm == "logistic_regression":
        return {
            "C": 1.0,
            "class_weight": "balanced",
            "max_iter": 1000,
            "random_state": random_seed,
            "solver": "lbfgs",
            "preprocessing": ["median imputation", "standard scaling"],
        }
    return {
        "class_weight": "balanced_subsample",
        "max_depth": 16,
        "max_features": "sqrt",
        "min_samples_leaf": 2,
        "n_estimators": 100,
        "n_jobs": 2,
        "random_state": random_seed,
        "preprocessing": ["median imputation"],
    }


def run_experiment(
    data: pd.DataFrame,
    dataset_sha256: str,
    random_seed: int = SEED,
) -> dict[str, Any]:
    validated = validate_dataset(data)
    features = validated[FEATURES]
    target = validated[TARGET].to_numpy(dtype=int)
    partitions = partition_indices(features, target, random_seed)
    train_indices = partitions["train"]
    validation_indices = partitions["validation"]
    test_indices = partitions["test"]
    audit = audit_dataset(validated, dataset_sha256)
    experiment_models: dict[str, Any] = {}

    for configuration_name, columns in FEATURE_CONFIGURATIONS.items():
        for algorithm in ("logistic_regression", "random_forest"):
            result_key = f"{algorithm}_{configuration_name}"
            pipeline = build_pipeline(algorithm, random_seed)
            pipeline.fit(features.iloc[train_indices][columns], target[train_indices])

            training_probability = pipeline.predict_proba(
                features.iloc[train_indices][columns]
            )[:, 1]
            validation_probability = pipeline.predict_proba(
                features.iloc[validation_indices][columns]
            )[:, 1]
            threshold = select_threshold(target[validation_indices], validation_probability)
            test_probability = pipeline.predict_proba(
                features.iloc[test_indices][columns]
            )[:, 1]
            training_prediction = (training_probability >= threshold).astype(int)
            validation_prediction = (validation_probability >= threshold).astype(int)
            test_prediction = (test_probability >= threshold).astype(int)

            false_positive_rate, true_positive_rate, _ = roc_curve(
                target[test_indices], test_probability, drop_intermediate=True
            )
            precision, recall, _ = precision_recall_curve(
                target[test_indices], test_probability
            )
            experiment_models[result_key] = {
                "algorithm": algorithm,
                "algorithm_label": (
                    "Logistic Regression" if algorithm == "logistic_regression" else "Random Forest"
                ),
                "feature_configuration": configuration_name,
                "feature_configuration_label": (
                    "Full model (21 features)"
                    if configuration_name == "full"
                    else "Simplified model (10 features)"
                ),
                "features": list(columns),
                "feature_count": len(columns),
                "parameters": _model_parameters(algorithm, random_seed),
                "threshold": threshold,
                "threshold_selection": (
                    "Validation-set positive-class F1 maximization; ties prefer higher "
                    "sensitivity, then the higher threshold."
                ),
                "training_metrics": calculate_metrics(
                    target[train_indices], training_prediction, training_probability
                ),
                "validation_metrics": calculate_metrics(
                    target[validation_indices], validation_prediction, validation_probability
                ),
                "test_metrics": calculate_metrics(
                    target[test_indices], test_prediction, test_probability
                ),
                "subgroup_test_metrics": evaluate_subgroups(
                    validated.iloc[test_indices],
                    target[test_indices],
                    test_prediction,
                    test_probability,
                ),
                "chart_data": {
                    "roc_curve": _sample_curve(false_positive_rate, true_positive_rate),
                    "precision_recall_curve": _sample_curve(recall, precision),
                    "calibration": _calibration_data(target[test_indices], test_probability),
                },
            }

    split_details = {}
    for name, indices in partitions.items():
        split_details[name] = {
            "rows": int(len(indices)),
            "proportion": float(len(indices) / len(validated)),
            "class_distribution": _class_distribution(target[indices]),
        }

    return {
        "schema_version": 1,
        "dataset": {
            "name": DATASET_FILENAME,
            "source": DATASET_SOURCE,
            "underlying_source": "2015 US Behavioral Risk Factor Surveillance System (BRFSS)",
            "identifier": f"sha256:{dataset_sha256}",
            "sha256": dataset_sha256,
            "record_count": int(len(validated)),
            "feature_count": len(FEATURES),
            "features": list(FEATURES),
            "target": {
                "name": TARGET,
                "class_0": "Other included statuses: no diabetes, prediabetes/borderline, or pregnancy-only diabetes",
                "class_1": "Reported diabetes",
                "distribution": audit["target"]["distribution"],
            },
            "sensitive_demographic_features": audit["sensitive_demographic_features"],
            "audit": audit,
        },
        "experiment": {
            "model_version": MODEL_VERSION,
            "trained_at_utc": datetime.now(timezone.utc).isoformat(),
            "random_seed": random_seed,
            "requested_split": {"train": 0.70, "validation": 0.15, "test": 0.15},
            "split_method": (
                "Seeded, greedy class-count stratification across simplified-feature groups; "
                "target fractions are 70/15/15. Rows with identical simplified 10-feature "
                "inputs are kept together so neither feature configuration sees identical "
                "inputs across partitions."
            ),
            "partitions": split_details,
            "preprocessing": (
                "No rows are dropped. Feature columns are selected before fitting. Median "
                "imputation is fitted inside each training-only pipeline; Logistic Regression "
                "also fits StandardScaler on training data. The validated CSV has no missing "
                "values, so imputation is included for explicit, leakage-safe pipeline behavior."
            ),
            "class_imbalance": (
                "Original class distribution is preserved in every partition. Logistic "
                "Regression uses class_weight='balanced'; Random Forest uses "
                "class_weight='balanced_subsample'. The validation partition selects each "
                "model's threshold; the test partition is not used for model selection."
            ),
            "model_selection": (
                "Four experiments use the same fixed grouped-stratified partitions. Thresholds "
                "are selected separately for each model using validation positive-class F1; "
                "test results are calculated only after model fitting and threshold selection."
            ),
            "duplicate_handling": audit["duplicates"],
            "software": {
                "python": __import__("platform").python_version(),
                "pandas": pd.__version__,
                "scikit_learn": sklearn.__version__,
            },
        },
        "class_labels": CLASS_LABELS,
        "models": experiment_models,
        "recommendation": {
            "selected_model": None,
            "message": (
                "No production or clinical model is recommended. These experiments support "
                "comparison only; test metrics do not establish clinical validity or suitability "
                "for Malaysian users."
            ),
        },
        "limitations": [
            "The prepared US BRFSS survey data are cross-sectional; class 1 is reported diabetes and class 0 includes no diabetes, prediabetes/borderline and pregnancy-only diabetes, not future onset over a defined time horizon.",
            "Self-reporting, survey sampling, and preparation choices may introduce bias or information loss.",
            "Class imbalance is retained; class weighting and threshold selection do not remove its limitations.",
            "The dataset's US source population and survey definitions have not been validated for Malaysian users.",
            "A predicted probability or classification score is not a diagnosis or a clinically calibrated individual risk estimate.",
            "Held-out test performance does not establish clinical validity, generalizability, fairness, or prospective benefit.",
            "Subgroup results are descriptive and do not establish fairness or clinical validity.",
            "The dataset uploader's licence and redistribution terms have not been verified.",
        ],
    }


def _sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as dataset_file:
        for block in iter(lambda: dataset_file.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def write_json(path: Path, value: dict[str, Any]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary_path = path.with_suffix(path.suffix + ".tmp")
    temporary_path.write_text(
        json.dumps(value, indent=2, allow_nan=False) + "\n",
        encoding="utf-8",
    )
    temporary_path.replace(path)


def main(argv: list[str] | None = None) -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    subparsers = parser.add_subparsers(dest="command", required=True)
    for command in ("audit", "train"):
        command_parser = subparsers.add_parser(command)
        command_parser.add_argument("--data", type=Path, default=DATA_PATH)
        command_parser.add_argument("--output-dir", type=Path, default=RESULTS_DIR)
    arguments = parser.parse_args(argv)

    data = load_dataset(arguments.data)
    sha256 = _sha256(arguments.data)
    audit = audit_dataset(data, sha256)
    output_dir = arguments.output_dir
    write_json(output_dir / "dataset_audit.json", audit)
    print(f"Dataset audit saved: {output_dir / 'dataset_audit.json'}")
    print(
        f"Validated {audit['record_count']:,} records, {audit['feature_count']} features; "
        f"SHA-256 {sha256}"
    )

    if arguments.command == "train":
        results = run_experiment(data, sha256)
        write_json(output_dir / "cdc_evaluation.json", results)
        print(f"Four CDC evaluation experiments saved: {output_dir / 'cdc_evaluation.json'}")
        for name, result in results["models"].items():
            metrics = result["test_metrics"]
            print(
                f"{name}: accuracy={metrics['accuracy']:.4f}, "
                f"recall={metrics['recall_sensitivity']:.4f}, "
                f"specificity={metrics['specificity']:.4f}, "
                f"F1={metrics['f1']:.4f}, ROC-AUC={metrics['roc_auc']:.4f}, "
                f"PR-AUC={metrics['precision_recall_auc']:.4f}"
            )


if __name__ == "__main__":
    main()
