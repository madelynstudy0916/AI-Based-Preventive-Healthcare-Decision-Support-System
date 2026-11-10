import json
from pathlib import Path

import numpy as np
import pandas as pd
from flask import Flask, request
from joblib import load

from cdc_model import CdcModel, validate_features


BASE_DIR = Path(__file__).resolve().parent
MODEL_DIR = BASE_DIR / "models"
SELECTION_PATH = BASE_DIR / "results" / "model_selection.json"

FEATURES = [
    "Pregnancies",
    "Glucose",
    "BloodPressure",
    "SkinThickness",
    "Insulin",
    "BMI",
    "DiabetesPedigreeFunction",
    "Age",
]

REQUEST_FIELDS = {
    "Pregnancies": "pregnancies",
    "Glucose": "glucose",
    "BloodPressure": "blood_pressure",
    "SkinThickness": "skin_thickness",
    "Insulin": "insulin",
    "BMI": "bmi",
    "DiabetesPedigreeFunction": "diabetes_pedigree_function",
    "Age": "age",
}

ZERO_MEANS_MISSING = [
    "Glucose",
    "BloodPressure",
    "SkinThickness",
    "Insulin",
    "BMI",
]

models = {}
try:
    with SELECTION_PATH.open(encoding="utf-8") as selection_file:
        selection_results = json.load(selection_file)
    selected_model = selection_results["selection"]["selected_model"]
    if selected_model not in {"logistic_regression", "random_forest"}:
        raise ValueError("Unsupported legacy Pima selection.")
    models = {
        "logistic_regression": load(MODEL_DIR / "logistic_regression.joblib"),
        "random_forest": load(MODEL_DIR / "random_forest.joblib"),
    }
except Exception:
    # Legacy artifact setup must not prevent the separate CDC pipeline starting.
    models = {}

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = 16 * 1024
cdc_model = CdcModel()

from cdc_lifestyle import create_blueprint

app.register_blueprint(create_blueprint())


@app.post("/predict/cdc")
def predict_cdc():
    data = request.get_json(silent=True)
    try:
        validate_features(data)
    except ValueError as error:
        return {"error": str(error)}, 422
    if cdc_model.pipeline is None:
        return {"error": cdc_model.error, "code": "cdc_setup_required"}, 503
    try:
        return cdc_model.predict(data)
    except RuntimeError:
        return {"error": "CDC inference is unavailable; no assessment was generated."}, 503


@app.get("/health")
def health():
    return {"status": "ok", "cdc_ready": cdc_model.pipeline is not None}


@app.post("/predict")
def predict():
    if not models:
        return {"error": "Legacy Pima models unavailable. Run ML/train_model.py explicitly and restart."}, 503
    data = request.get_json(silent=True)

    if not isinstance(data, dict):
        return {"error": "Send the measurements as JSON."}, 400

    missing = [
        field for field in REQUEST_FIELDS.values()
        if field not in data
    ]
    if missing:
        return {"error": "Missing fields: " + ", ".join(missing)}, 400

    try:
        values = {
            column: float(data[field])
            for column, field in REQUEST_FIELDS.items()
        }
    except (TypeError, ValueError):
        return {"error": "Every measurement must be a number."}, 400

    if not all(np.isfinite(value) for value in values.values()):
        return {"error": "Measurements must be finite numbers."}, 400

    row = pd.DataFrame([[values[column] for column in FEATURES]], columns=FEATURES)

    # Apply the same zero-as-missing handling used during training.
    for column in ZERO_MEANS_MISSING:
        if row.at[0, column] == 0:
            row.at[0, column] = np.nan

    predictions = {}
    for name, model in models.items():
        probability = float(model.predict_proba(row)[0][1])
        predictions[name] = {
            "predicted_outcome": int(model.predict(row)[0]),
            "probability_of_outcome_1": round(probability, 4),
        }

    return {
        "predictions": predictions,
        "note": "Prototype result based on the Pima dataset; not a diagnosis.",
    }


if __name__ == "__main__":
   app.run(host="127.0.0.1", port=5001, debug=False)
