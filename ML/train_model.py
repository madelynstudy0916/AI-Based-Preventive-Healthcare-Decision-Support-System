from pathlib import Path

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


# This CSV has no header row, so we supply the standard Pima column names.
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

DATA_PATH = Path(__file__).parent / "data" / "pima-indians-diabetes.csv"

data = pd.read_csv(DATA_PATH, header=None, names=COLUMNS)

if data.shape[1] != 9:
    raise ValueError(f"Expected 9 columns, but found {data.shape[1]}.")

if not data["Outcome"].isin([0, 1]).all():
    raise ValueError("The Outcome column should contain only 0 and 1.")

X = data.drop(columns="Outcome").copy()
y = data["Outcome"]

# In this dataset, zero is commonly treated as missing for these measurements.
zero_means_missing = [
    "Glucose",
    "BloodPressure",
    "SkinThickness",
    "Insulin",
    "BMI",
]
X[zero_means_missing] = X[zero_means_missing].replace(0, np.nan)

models = {
    "Logistic Regression": Pipeline([
        ("fill_missing", SimpleImputer(strategy="median")),
        ("scale", StandardScaler()),
        ("model", LogisticRegression(
            class_weight="balanced",
            max_iter=2000,
        )),
    ]),
    "Random Forest": Pipeline([
        ("fill_missing", SimpleImputer(strategy="median")),
        ("model", RandomForestClassifier(
            n_estimators=300,
            class_weight="balanced",
            random_state=42,
        )),
    ]),
}

cv = StratifiedKFold(n_splits=5, shuffle=True, random_state=42)

print(f"Rows loaded: {len(data)}")
print("Outcome counts:")
print(y.value_counts().sort_index().rename(index={0: "0 (negative)", 1: "1 (positive)"}))

for name, model in models.items():
    # Each record is predicted by a model that did not train on that record.
    probabilities = cross_val_predict(
        model,
        X,
        y,
        cv=cv,
        method="predict_proba",
    )[:, 1]

    predictions = (probabilities >= 0.5).astype(int)
    tn, fp, fn, tp = confusion_matrix(y, predictions, labels=[0, 1]).ravel()

    specificity = tn / (tn + fp) if (tn + fp) else 0

    print(f"\n{name}")
    print(f"  Precision:   {precision_score(y, predictions, zero_division=0):.3f}")
    print(f"  Recall:      {recall_score(y, predictions, zero_division=0):.3f}")
    print(f"  Specificity: {specificity:.3f}")
    print(f"  F1 score:    {f1_score(y, predictions, zero_division=0):.3f}")
    print(f"  ROC-AUC:     {roc_auc_score(y, probabilities):.3f}")