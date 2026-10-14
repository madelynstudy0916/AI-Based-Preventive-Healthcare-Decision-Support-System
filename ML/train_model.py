"""Evaluate both candidates, persist the selection, and train the selected model."""

import os
from pathlib import Path

import joblib
import numpy as np
import pandas as pd

from evaluate_model_comparison import COLUMNS, ZERO_MEANS_MISSING, build_models
from select_model import DATA_PATH, MODEL_NAMES, RESULTS_PATH, evaluate, save_results


BASE_DIR = Path(__file__).resolve().parent
MODEL_DIR = BASE_DIR / "models"


def configured_model_version() -> str:
    version = os.environ.get("ML_MODEL_VERSION")
    if version:
        return version

    laravel_env = BASE_DIR.parent / "web" / ".env"
    if laravel_env.is_file():
        for line in laravel_env.read_text(encoding="utf-8").splitlines():
            if line.startswith("ML_MODEL_VERSION="):
                return line.split("=", 1)[1].strip().strip("\"'")

    return "1.0.0"


def main() -> None:
    model_version = configured_model_version()
    results = evaluate(DATA_PATH, model_version)
    save_results(results, RESULTS_PATH)

    data = pd.read_csv(DATA_PATH, header=None, names=COLUMNS)
    X = data.drop(columns="Outcome").copy()
    X[ZERO_MEANS_MISSING] = X[ZERO_MEANS_MISSING].replace(0, np.nan)
    y = data["Outcome"].to_numpy(dtype=int)
    selected_model = results["selection"]["selected_model"]
    if selected_model not in MODEL_NAMES:
        raise ValueError(f"Unsupported selected model: {selected_model}")

    model = build_models()[selected_model]
    model.fit(X, y)
    MODEL_DIR.mkdir(parents=True, exist_ok=True)
    model_path = MODEL_DIR / f"{selected_model}.joblib"
    joblib.dump(model, model_path)
    print(f"Evaluation saved to: {RESULTS_PATH}")
    print(f"Selected model trained on all dataset rows after held-out evaluation: {model_path}")


if __name__ == "__main__":
    main()
