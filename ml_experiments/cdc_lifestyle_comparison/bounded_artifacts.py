"""Versioned research RF persistence and strict, fit-free artifact verification."""
from __future__ import annotations

import hashlib
import json
import platform
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import sklearn
from sklearn.ensemble import RandomForestClassifier
from sklearn.impute import SimpleImputer
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import FunctionTransformer

from ml_experiments.cdc_lifestyle_comparison.reconstruction import BINARY, DETAILED, TARGET_DEFINITION
from ml_experiments.cdc_lifestyle_comparison.sources import sha256

FEATURES = {"binary": BINARY, "detailed": DETAILED}


def log_detailed_features(frame: pd.DataFrame) -> pd.DataFrame:
    """Stable import path; exactly the original fixed detailed-lifestyle transform."""
    result = frame.copy()
    result[DETAILED[4:7]] = np.log1p(result[DETAILED[4:7]])
    return result


def canonical_hash(value: dict) -> str:
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":"), allow_nan=False).encode()).hexdigest()


def write_json(path: Path, value: dict) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("x", encoding="utf-8", newline="\n") as stream:
        json.dump(value, stream, indent=2, allow_nan=False)
        stream.write("\n")


def feature_schema(representation: str) -> dict:
    columns = FEATURES[representation]
    ranges = {"HighBP": [0, 1], "HighChol": [0, 1], "BMI": [12, 100], "Smoker": [0, 1],
              "GenHlth": [1, 5], "Sex": [0, 1], "Age": [1, 13]}
    ranges.update({"PhysActivity": [0, 1], "Fruits": [0, 1], "Veggies": [0, 1]} if representation == "binary"
                  else {"ActivityMinutes": [0, 99999], "FruitFrequency": [0, 16], "VegetableFrequency": [0, 23]})
    return {
        "schema_version": 1, "feature_configuration": f"{representation}_lifestyle_10", "features": columns,
        "input_stage": "Pre-transform, complete finite numeric inputs; log1p is inside the detailed pipeline only.",
        "ranges": {name: ranges[name] for name in columns},
        "integer_features": [name for name in columns if name not in ["FruitFrequency", "VegetableFrequency"]],
        "units": {"BMI": "kg/m2, whole-number ties-to-even rounding", "Age": "CDC _AGEG5YR code, not years",
                  "Sex": "Male=1, Female=0", "ActivityMinutes": "PA1MIN_ moderate-equivalent minutes/week",
                  "FruitFrequency": "_FRUTSUM/100 times/day; includes 100% juice, not servings",
                  "VegetableFrequency": "_VEGESUM/100 times/day, not servings"},
        "target_definition": TARGET_DEFINITION,
        "class_labels": {"0": "Other included statuses: no diabetes, prediabetes/borderline, pregnancy-only diabetes",
                         "1": "Reported diabetes"},
        "missing_policy": "Unknown/refused/missing/partial answers are unsupported; never fill unanswered user inputs.",
        "research_only": True,
    }


def validate_inputs(frame: pd.DataFrame, schema: dict) -> None:
    if list(frame.columns) != schema["features"] or frame.empty:
        raise ValueError("Feature names/order must match the versioned schema.")
    for name, (low, high) in schema["ranges"].items():
        values = frame[name]
        if (not pd.api.types.is_numeric_dtype(values) or pd.api.types.is_bool_dtype(values)
                or not np.isfinite(values.to_numpy(dtype=float)).all() or not values.between(low, high).all()):
            raise ValueError(f"Unsupported complete numeric input: {name}")
        if name in schema["integer_features"] and not values.eq(np.floor(values)).all():
            raise ValueError(f"Expected integer-coded feature: {name}")


def save_artifact(directory: Path, pipeline: Pipeline, representation: str, metadata: dict) -> dict:
    directory.mkdir(parents=True, exist_ok=False)
    schema = feature_schema(representation)
    write_json(directory / "feature_schema.json", schema)
    identity = {**metadata, "feature_schema_sha256": sha256(directory / "feature_schema.json"),
                "representation": representation, "features": FEATURES[representation], "class_order": [0, 1],
                "target_definition": TARGET_DEFINITION, "class_labels": schema["class_labels"], "research_only": True,
                "calibration_status": "Uncalibrated class-weighted classifier score; not clinical probability."}
    embedded = {**identity, "artifact_id": canonical_hash(identity)}
    joblib.dump({"pipeline": pipeline, "metadata": embedded, "feature_schema": schema}, directory / "pipeline.joblib", compress=3)
    sidecar = {**embedded, "artifact_sha256": sha256(directory / "pipeline.joblib")}
    write_json(directory / "metadata.json", sidecar)
    write_json(directory / "manifest.json", {
        "schema_version": 1, "artifact_id": embedded["artifact_id"],
        "hash_convention": "Identity hashes canonical metadata without artifact_id/artifact_sha256; bundle embeds that metadata; sidecar adds bundle SHA; manifest hashes the three files, never itself.",
        "files": {name: sha256(directory / name) for name in ["pipeline.joblib", "metadata.json", "feature_schema.json"]},
    })
    return sidecar


def load_artifact(directory: Path) -> tuple[Pipeline, dict, dict]:
    """Use only trusted fixed research paths; reject mismatches before joblib load."""
    manifest = json.loads((directory / "manifest.json").read_text(encoding="utf-8"))
    names = {"pipeline.joblib", "metadata.json", "feature_schema.json"}
    if set(manifest.get("files", {})) != names:
        raise ValueError("Invalid integrity manifest.")
    if any(sha256(directory / name) != manifest["files"][name] for name in names):
        raise ValueError("Artifact integrity mismatch.")
    metadata = json.loads((directory / "metadata.json").read_text(encoding="utf-8"))
    schema = json.loads((directory / "feature_schema.json").read_text(encoding="utf-8"))
    representation = metadata["representation"]
    embedded = {key: value for key, value in metadata.items() if key != "artifact_sha256"}
    identity = {key: value for key, value in embedded.items() if key != "artifact_id"}
    software = {"python": platform.python_version(), "numpy": np.__version__, "pandas": pd.__version__, "scikit_learn": sklearn.__version__}
    if (canonical_hash(identity) != metadata["artifact_id"] or manifest["artifact_id"] != metadata["artifact_id"]
            or sha256(directory / "pipeline.joblib") != metadata["artifact_sha256"]
            or sha256(directory / "feature_schema.json") != metadata["feature_schema_sha256"]
            or schema != feature_schema(representation) or metadata["target_definition"] != TARGET_DEFINITION
            or metadata["software"] != software or metadata["joblib_version"] != joblib.__version__
            or metadata["transform_code_sha256"] != sha256(Path(__file__))
            or metadata["model_family"] != "cdc_random_forest"):
        raise ValueError("Incompatible identity/schema/target metadata.")
    bundle = joblib.load(directory / "pipeline.joblib")
    pipeline = bundle["pipeline"]
    expected_steps = ["imputer", "model"] if representation == "binary" else ["lifestyle_log1p", "imputer", "model"]
    if (bundle["metadata"] != embedded or bundle["feature_schema"] != schema
            or not isinstance(pipeline, Pipeline) or list(pipeline.named_steps) != expected_steps
            or not isinstance(pipeline.named_steps["imputer"], SimpleImputer)
            or not isinstance(pipeline.named_steps["model"], RandomForestClassifier)
            or list(pipeline.feature_names_in_) != FEATURES[representation]
            or pipeline.named_steps["model"].classes_.tolist() != [0, 1]
            or pipeline.named_steps["model"].get_params() != metadata["model_parameters"]
            or len(pipeline.named_steps["model"].estimators_) != 100):
        raise ValueError("Incompatible fitted RF bundle.")
    if representation == "detailed" and (
        not isinstance(pipeline.named_steps["lifestyle_log1p"], FunctionTransformer)
        or pipeline.named_steps["lifestyle_log1p"].func is not log_detailed_features
    ):
        raise ValueError("Unexpected detailed transformation.")
    return pipeline, metadata, schema
