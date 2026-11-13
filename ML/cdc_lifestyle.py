"""Fit-free inference and separately versioned endpoints for the approved RF."""
from pathlib import Path
import sys

import pandas as pd
from flask import Blueprint, request

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from ml_experiments.cdc_lifestyle_comparison.bounded_artifacts import load_artifact, validate_inputs
from cdc_lifestyle_encoder import encode, EncodingError, SCHEMA_VERSION, ENCODER_VERSION, FEATURES

MODEL_VERSION = "cdc-rf-lifestyle-prototype-v1.0.0"
THRESHOLD = 0.34274159778638547
ARTIFACT_ID = "8a0607eddf6e4237a5ab05a0b189fe24f15215684ecd29fd575dee6bbd338c07"
ARTIFACT_DIR = ROOT / "ml_experiments/cdc_lifestyle_comparison/data/artifacts/brfss2015-rf-bounded-v1.0.0/prototype/detailed"


class CdcLifestyleModel:
    def __init__(self, directory=ARTIFACT_DIR):
        self.pipeline = None
        self.error = "The approved detailed CDC artifact is unavailable. No assessment was generated."
        try:
            pipeline, metadata, schema = load_artifact(Path(directory))
            if (metadata["model_version"] != MODEL_VERSION or metadata["threshold"] != THRESHOLD
                    or metadata["artifact_id"] != ARTIFACT_ID or metadata["feature_configuration"] != "detailed_lifestyle_10"
                    or metadata["features"] != FEATURES):
                raise ValueError("Incompatible approved artifact.")
            self.pipeline, self.metadata, self.schema = pipeline, metadata, schema
        except Exception:
            self.pipeline = None

    def predict(self, encoded):
        if self.pipeline is None:
            raise RuntimeError(self.error)
        features = encoded["features"]
        frame = pd.DataFrame([[features[name] for name in FEATURES]],columns=FEATURES)
        validate_inputs(frame,self.schema)
        if not 12 <= features["BMI"] <= 98:
            raise ValueError("Unsupported prototype BMI domain.")
        score = float(self.pipeline.predict_proba(frame)[0,1])
        return {"model_family":"cdc_random_forest","model_version":MODEL_VERSION,"artifact_id":ARTIFACT_ID,
                "dataset":self.metadata["dataset"],"dataset_identifier":self.metadata["dataset_identifier"],
                "feature_configuration":"detailed_lifestyle_10","features":FEATURES,
                "schema_version":SCHEMA_VERSION,"encoder_version":ENCODER_VERSION,"encoder_signature":encoded["encoder_signature"],
                "encoding_hash":encoded["encoding_hash"],"feature_values":features,
                "score":score,"threshold":THRESHOLD,"predicted_outcome":int(score >= THRESHOLD),
                "explanation":{"method":"not_available","note":"Individual Random Forest contributions are not provided. No LR coefficients or causal explanation are inferred."},
                "calibration_status":"uncalibrated_classification_score",
                "note":"Class 1 is reported diabetes; class 0 includes other included statuses such as prediabetes and pregnancy-only diabetes. Not diagnosis, clinical probability or future onset."}


def create_blueprint(model=None):
    blueprint = Blueprint("cdc_lifestyle", __name__)
    blueprint.model = model if model is not None else CdcLifestyleModel()

    @blueprint.post("/encode/cdc/lifestyle")
    def encode_lifestyle():
        try:
            return encode(request.get_json(silent=True))
        except EncodingError as error:
            return {"error":"Please correct the questionnaire answers.","errors":error.errors},422

    @blueprint.post("/predict/cdc/lifestyle")
    def predict_lifestyle():
        payload = request.get_json(silent=True)
        try:
            encoded = encode(payload)
            if not isinstance(payload.get("expected_encoding_hash"),str) or payload["expected_encoding_hash"] != encoded["encoding_hash"]:
                return {"error":"The reviewed encoding has changed. Review the questionnaire again."},409
        except EncodingError as error:
            return {"error":"Please correct the questionnaire answers.","errors":error.errors},422
        if blueprint.model.pipeline is None:
            return {"error":blueprint.model.error,"code":"cdc_lifestyle_setup_required"},503
        try:
            return blueprint.model.predict(encoded)
        except (ValueError,RuntimeError):
            return {"error":"Detailed CDC inference is unavailable. No assessment was generated."},503

    return blueprint
