from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.impute import SimpleImputer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    confusion_matrix,
    f1_score,
    precision_score,
    recall_score,
    roc_auc_score,
)
from sklearn.model_selection import StratifiedKFold, cross_val_predict
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "pima-indians-diabetes.csv"
MODEL_DIR = BASE_DIR / "models"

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

if not DATA_PATH.exists():
    raise FileNotFoundError(f"Dataset not found: {DATA_PATH}")

data = pd.read_csv(DATA_PATH, header=None, names=COLUMNS)
X = data.drop(columns="Outcome")
y = data["Outcome"]

# In this dataset, zero in these fields represents a missing measurement.
X[ZERO_MEANS_MISSING] = X[ZERO_MEANS_MISSING].replace(0, np.nan)

models = {
    "logistic_regression": Pipeline(
        [
            ("imputer", SimpleImputer(strategy="median")),
            ("scaler", StandardScaler()),
            ("model", LogisticRegression(max_iter=1000)),
        ]
    ),
    "random_forest": Pipeline(
        [
            ("imputer", SimpleImputer(strategy="median")),
            ("model", RandomForestClassifier(random_state=42)),
        ]
    ),
}

cv = StratifiedKFold(n_splits=5, shuffle=True, random_state=42)

print(f"Rows loaded: {len(data)}")
print("Outcome counts:")
print(y.value_counts().sort_index())

MODEL_DIR.mkdir(parents=True, exist_ok=True)

for name, model in models.items():
    probabilities = cross_val_predict(
        model, X, y, cv=cv, method="predict_proba"
    )[:, 1]
    predictions = (probabilities >= 0.5).astype(int)

    tn, fp, fn, tp = confusion_matrix(
        y, predictions, labels=[0, 1]
    ).ravel()

    precision = precision_score(y, predictions, zero_division=0)
    recall = recall_score(y, predictions, zero_division=0)
    specificity = tn / (tn + fp) if (tn + fp) else 0
    f1 = f1_score(y, predictions, zero_division=0)
    auc = roc_auc_score(y, probabilities)

    print(f"\n{name.replace('_', ' ').title()}")
    print(f"  Precision:   {precision:.3f}")
    print(f"  Recall:      {recall:.3f}")
    print(f"  Specificity: {specificity:.3f}")
    print(f"  F1 score:    {f1:.3f}")
    print(f"  ROC-AUC:     {auc:.3f}")

    # Fit on all available rows and save for the API.
    model.fit(X, y)
    model_path = MODEL_DIR / f"{name}.joblib"
    joblib.dump(model, model_path)
    print(f"  Saved model: {model_path}")

    