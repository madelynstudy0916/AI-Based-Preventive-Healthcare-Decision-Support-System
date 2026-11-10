"""Trusted local CDC artifact export and inference; never fit during HTTP requests."""

from __future__ import annotations

import argparse
import hashlib
import json
import math
import sys
from datetime import datetime, timezone
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import sklearn
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import Pipeline

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from ml_experiments.cdc.experiment import (  # noqa: E402
    DATA_PATH, DATASET_FILENAME, FEATURES as FULL_FEATURES, SIMPLIFIED_FEATURES,
    RESULTS_PATH, SEED, TARGET, VALUE_RANGES,
    _sha256, build_pipeline, calculate_metrics, load_dataset, partition_indices,
    select_threshold, write_json,
)

FEATURES = list(SIMPLIFIED_FEATURES)
LEGACY_ARTIFACT_DIR = Path(__file__).resolve().parent / "models" / "cdc"
ARTIFACT_DIR = Path(__file__).resolve().parent / "models" / "cdc-10"
MODEL_VERSION = "cdc-lr-10-v2.0.0"
MODEL_FAMILY = "cdc_logistic_regression"
SETUP_MESSAGE = "CDC model unavailable. Run .venv\\Scripts\\python.exe ML\\cdc_model.py export, then restart the Python service."


def export_model(data_path: Path = DATA_PATH, output_dir: Path | None = None, configuration: str = "simplified") -> dict:
    """Reproduce the original grouped split, train only on train, select on validation."""
    data = load_dataset(data_path)
    fingerprint = _sha256(data_path)
    if configuration not in {"full", "simplified"}:
        raise ValueError("Unsupported CDC feature configuration.")
    columns = FEATURES if configuration == "simplified" else FULL_FEATURES
    version = MODEL_VERSION if configuration == "simplified" else "cdc-lr-21-v1.0.0"
    output_dir = output_dir or (ARTIFACT_DIR if configuration == "simplified" else LEGACY_ARTIFACT_DIR)
    features = data[columns]
    target = data[TARGET].to_numpy(dtype=int)
    partitions = partition_indices(data[FULL_FEATURES], target, SEED)
    pipeline = build_pipeline("logistic_regression", SEED)
    pipeline.fit(features.iloc[partitions["train"]], target[partitions["train"]])
    validation_scores = pipeline.predict_proba(features.iloc[partitions["validation"]])[:, 1]
    threshold = select_threshold(target[partitions["validation"]], validation_scores)
    # This is a fresh held-out evaluation of THIS artifact, never copied from prior JSON.
    test_scores = pipeline.predict_proba(features.iloc[partitions["test"]])[:, 1]
    metadata = {
        "schema_version": 1,
        "model_family": MODEL_FAMILY,
        "model_version": version,
        "algorithm": "Logistic Regression",
        "feature_configuration": "simplified_10" if configuration == "simplified" else "full_21",
        "features": list(columns),
        "preprocessing": ["training-only median imputation", "training-only StandardScaler"],
        "model_parameters": pipeline.named_steps["model"].get_params(),
        "target": TARGET,
        "class_labels": {"0": "Other included statuses (no diabetes, prediabetes/borderline, or pregnancy-only diabetes)", "1": "Reported diabetes"},
        "dataset": DATASET_FILENAME,
        "dataset_identifier": f"sha256:{fingerprint}",
        "trained_at_utc": datetime.now(timezone.utc).isoformat(),
        "scikit_learn_version": sklearn.__version__,
        "numpy_version": np.__version__,
        "pandas_version": pd.__version__,
        "joblib_version": joblib.__version__,
        "python_version": sys.version.split()[0],
        "threshold": threshold,
        "threshold_selection": "Validation positive-class F1; ties: sensitivity, then higher threshold.",
        "random_seed": SEED,
        "partitions": {
            name: {"rows": len(indices), "index_sha256": hashlib.sha256(indices.astype('<i8').tobytes()).hexdigest()}
            for name, indices in partitions.items()
        },
        "methodology": "Original experiment.partition_indices; identical simplified-feature groups stay together. Training-only median imputer and StandardScaler. No refit on validation/test.",
        "bmi_encoding": "BMI in kg/m² rounded to nearest integer, ties to even, as in the prepared CSV; not multiplied by 100.",
        "valid_ranges": {key: list(VALUE_RANGES[key]) for key in columns},
        "artifact_test_metrics": calculate_metrics(target[partitions["test"]], (test_scores >= threshold).astype(int), test_scores),
        "metrics_provenance": "Computed on the held-out partition for this export. Prior cdc_evaluation.json is unchanged and is not a fitted model.",
        "limitations": [
            "Cross-sectional 2015 US survey; no defined future-onset horizon.",
            "Not clinically validated or individually calibrated; not validated for Malaysia.",
            "A simpler questionnaire does not establish validity for Malaysian users.",
            "Linear contributions describe the model log-odds, not medical causes.",
        ],
    }
    # Research JSON is provenance only, never an estimator or a source of fitted values.
    metadata["research_reproduction"] = {"status": "not_compared", "original_fitted_estimator_available": False}
    if RESULTS_PATH.is_file():
        reference = json.loads(RESULTS_PATH.read_text(encoding="utf-8"))
        candidate = reference.get("models", {}).get(f"logistic_regression_{configuration}", {})
        if (reference.get("dataset", {}).get("identifier") == metadata["dataset_identifier"]
                and candidate.get("features") == list(columns)
                and reference.get("experiment", {}).get("random_seed") == SEED):
            metrics_match = all(
                np.allclose(metadata["artifact_test_metrics"][key], value, rtol=0, atol=1e-12)
                for key, value in candidate["test_metrics"].items()
            )
            threshold_match = math.isclose(threshold, candidate["threshold"], rel_tol=0, abs_tol=1e-12)
            metadata["research_reproduction"] = {
                "status": "reproduced" if threshold_match and metrics_match else "differs_from_prior_evaluation",
                "original_fitted_estimator_available": False,
                "reference_candidate": f"logistic_regression_{configuration}",
                "reference_threshold": candidate["threshold"],
                "threshold_delta": threshold - candidate["threshold"],
                "held_out_metrics_match": metrics_match,
                "note": "New deterministic fit; original fitted estimator was not retained. Held-out metrics verify reproduction only, never select model or threshold.",
            }
    # Stable identity for comparisons: weights, preprocessing, threshold and dataset.
    identity = {"dataset": fingerprint, "version": version, "threshold": threshold, "features": list(columns)}
    for step, attribute in [("model", "coef_"), ("model", "intercept_"), ("scaler", "mean_"), ("scaler", "scale_"), ("imputer", "statistics_")]:
        identity[f"{step}.{attribute}"] = getattr(pipeline.named_steps[step], attribute).tolist()
    metadata["artifact_id"] = hashlib.sha256(json.dumps(identity, sort_keys=True, allow_nan=False).encode()).hexdigest()
    output_dir.mkdir(parents=True, exist_ok=True)
    temporary = output_dir / "pipeline.joblib.tmp"
    joblib.dump({"pipeline": pipeline, "metadata": metadata}, temporary, compress=3)
    metadata["artifact_sha256"] = _sha256(temporary)
    temporary.replace(output_dir / "pipeline.joblib")
    write_json(output_dir / "metadata.json", metadata)
    return metadata


def validate_features(values: object) -> dict[str, int]:
    if not isinstance(values, dict) or set(values) != set(FEATURES):
        raise ValueError("Provide exactly the 10 selected CDC features; unknown and missing answers cannot be scored.")
    result = {}
    for name in FEATURES:
        value = values[name]
        if isinstance(value, bool) or not isinstance(value, (int, float)):
            raise ValueError(f"{name} must be a numeric survey code.")
        minimum, maximum = VALUE_RANGES[name]
        if not minimum <= value <= maximum or not math.isfinite(value) or value != int(value):
            raise ValueError(f"{name} must be an integer from {minimum} to {maximum}.")
        result[name] = int(value)
    return result


class CdcModel:
    """Only deployment-owned local artifacts are loaded. Paths never come from HTTP."""

    def __init__(self, artifact_dir: Path = ARTIFACT_DIR):
        self.pipeline = None
        self.metadata = None
        self.error = None
        try:
            metadata = json.loads((artifact_dir / "metadata.json").read_text(encoding="utf-8"))
            if (metadata["schema_version"] != 1 or metadata["model_family"] != MODEL_FAMILY
                    or metadata["model_version"] != MODEL_VERSION or metadata["features"] != FEATURES
                    or metadata["feature_configuration"] != "simplified_10"
                    or metadata["dataset"] != DATASET_FILENAME or metadata["target"] != TARGET
                    or metadata["scikit_learn_version"] != sklearn.__version__
                    or metadata["numpy_version"] != np.__version__ or metadata["pandas_version"] != pd.__version__
                    or not isinstance(metadata["threshold"], (int, float))
                    or isinstance(metadata["threshold"], bool)
                    or not math.isfinite(metadata["threshold"]) or not 0 < metadata["threshold"] < 1
                    or len(metadata["artifact_id"]) != 64
                    or not metadata["dataset_identifier"].startswith("sha256:")):
                raise ValueError("Incompatible CDC metadata.")
            artifact_path = artifact_dir / "pipeline.joblib"
            if _sha256(artifact_path) != metadata["artifact_sha256"]:
                raise ValueError("CDC artifact checksum mismatch.")
            # joblib is executable serialization: only read the trusted, fixed deployment path.
            bundle = joblib.load(artifact_path)
            if bundle["metadata"] != {key: value for key, value in metadata.items() if key != "artifact_sha256"}:
                raise ValueError("CDC artifact and metadata differ.")
            pipeline = bundle["pipeline"]
            if (not isinstance(pipeline, Pipeline) or list(pipeline.named_steps) != ["imputer", "scaler", "model"]
                    or not isinstance(pipeline.named_steps["model"], LogisticRegression)
                    or list(pipeline.feature_names_in_) != FEATURES
                    or pipeline.named_steps["model"].classes_.tolist() != [0, 1]
                    or pipeline.named_steps["model"].coef_.shape != (1, len(FEATURES))):
                raise ValueError("Incompatible CDC fitted pipeline.")
            self.pipeline = pipeline
            self.metadata = metadata
        except Exception:
            # Do not expose filesystem paths or questionnaire contents to callers.
            self.error = SETUP_MESSAGE

    def predict(self, values: object) -> dict:
        if self.pipeline is None:
            raise RuntimeError(self.error)
        encoded = validate_features(values)
        row = pd.DataFrame([[encoded[name] for name in FEATURES]], columns=FEATURES)
        score = float(self.pipeline.predict_proba(row)[0, 1])
        transformed = self.pipeline[:-1].transform(row)[0]
        model = self.pipeline.named_steps["model"]
        contributions = transformed * model.coef_[0]
        intercept = float(model.intercept_[0])
        log_odds = float(self.pipeline.decision_function(row)[0])
        if not np.isclose(intercept + contributions.sum(), log_odds, atol=1e-10):
            raise RuntimeError("CDC contribution verification failed.")
        metadata = self.metadata
        return {
            "model_family": MODEL_FAMILY,
            "model_version": metadata["model_version"],
            "artifact_id": metadata["artifact_id"],
            "dataset": metadata["dataset"],
            "dataset_identifier": metadata["dataset_identifier"],
            "features": FEATURES,
            "feature_configuration": metadata["feature_configuration"],
            "predicted_outcome": int(score >= metadata["threshold"]),
            "score": score,
            "threshold": metadata["threshold"],
            "explanation": {
                "method": "standardised_linear_log_odds",
                "intercept": intercept,
                "log_odds": log_odds,
                "contributions": [
                    {"feature": name, "input": encoded[name], "value": float(value)}
                    for name, value in zip(FEATURES, contributions)
                ],
                "note": "Coefficient × training-standardised input, relative to the training mean; contributions to model log-odds, not medical causes or percentage-point changes.",
            },
            "note": "Experimental classification of survey-reported status, not a diagnosis or future diabetes probability.",
        }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=["export"])
    parser.add_argument("--data", type=Path, default=DATA_PATH)
    parser.add_argument("--configuration", choices=["simplified", "full"], default="simplified")
    args = parser.parse_args()
    try:
        metadata = export_model(args.data, configuration=args.configuration)
    except (ValueError, FileNotFoundError) as error:
        parser.exit(1, f"CDC setup error: {error}\n")
    print(f"Saved {metadata['model_version']} ({len(metadata['features'])} features)")
    print(f"Validation threshold: {metadata['threshold']!r}; artifact identity: {metadata['artifact_id']}")
    print("Fresh artifact held-out metrics: " + json.dumps(metadata["artifact_test_metrics"]))


if __name__ == "__main__":
    main()
