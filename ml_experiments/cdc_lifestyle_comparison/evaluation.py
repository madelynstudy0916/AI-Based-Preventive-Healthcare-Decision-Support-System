"""Offline paired comparison. Never trains, selects, or replaces a deployed model."""
from __future__ import annotations

import json
import platform
from datetime import datetime, timezone

import numpy as np
import pandas as pd
import sklearn
from sklearn.metrics import average_precision_score, brier_score_loss, f1_score, log_loss, precision_recall_curve, roc_auc_score, roc_curve
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import FunctionTransformer

from ml_experiments.cdc.experiment import (
    build_pipeline, calculate_metrics, partition_indices, select_threshold, _calibration_data,
    _sample_curve, evaluate_subgroups,
)
from ml_experiments.cdc_lifestyle_comparison.reconstruction import BINARY, DETAILED, SHARED, TARGET, TARGET_DEFINITION, distribution
from ml_experiments.cdc_lifestyle_comparison.sources import PROCESSED, RESULTS, VERSION, sha256, save_json

SEED = 42
BOOTSTRAPS = 300
CONFIGURATIONS = {"binary": BINARY, "detailed": DETAILED}
LIMITATIONS = [
    "Cross-sectional self-reported diabetes status, not clinical diagnosis, undiagnosed disease or future onset.",
    "Prediabetes and pregnancy-only diabetes are in class 0 to preserve the original prepared binary target.",
    "Diet features measure frequency, not portions; fruit includes 100% juice.",
    "PA1MIN_ is moderate-equivalent minutes, not a pure continuous version of any activity. Intensity derivation includes age/sex and excludes some light/short activity.",
    "Complete-case selection, cholesterol ascertainment and the source BMI pregnancy exclusion can introduce selection bias. This cohort differs from the original 253680-row experiment.",
    "Self-report, recall, extreme activity reports and behavior change after diagnosis can affect associations; no causal effect is estimated.",
    "Primary metrics are unweighted sample comparisons. Survey weights/strata/PSUs are retained but population-representative inference is not established.",
    "Class weighting can distort calibration. Brier score alone does not isolate calibration; no post-hoc calibrator or clinical validation is claimed.",
    "Paired bootstrap intervals condition on fitted models and this grouped test split; they do not include training or survey-design uncertainty.",
    "No automatic production selection, new clinical threshold, or validated Malaysian applicability follows from this experiment.",
]


def validate_cohort(data: pd.DataFrame) -> None:
    required = {"respondent_id", TARGET, *BINARY, *DETAILED}
    if required - set(data) or data.empty or data.respondent_id.isna().any() or data.respondent_id.duplicated().any():
        raise ValueError("Incomplete matched cohort schema or duplicate respondent IDs.")
    matrix = data[list(dict.fromkeys([TARGET, *BINARY, *DETAILED]))]
    if not all(pd.api.types.is_numeric_dtype(matrix[name]) for name in matrix) or not np.isfinite(matrix.to_numpy(dtype=float)).all():
        raise ValueError("Complete finite numeric model inputs are required.")
    for name in [TARGET, "HighBP", "HighChol", "Smoker", "PhysActivity", "Fruits", "Veggies", "Sex"]:
        if not data[name].isin([0, 1]).all():
            raise ValueError(f"Unsupported binary values: {name}")
    for name, low, high in [("BMI", 12, 100), ("GenHlth", 1, 5), ("Age", 1, 13)]:
        if not data[name].between(low, high).all() or not data[name].eq(np.floor(data[name])).all():
            raise ValueError(f"Unsupported shared feature values: {name}")
    for name, maximum in [("ActivityMinutes", 99999), ("FruitFrequency", 16), ("VegetableFrequency", 23)]:
        if not data[name].between(0, maximum).all():
            raise ValueError(f"Unsupported detailed values: {name}")
    if set(data[TARGET].unique()) != {0, 1}:
        raise ValueError("Both target classes are required.")


def log_lifestyle(frame: pd.DataFrame) -> pd.DataFrame:
    transformed = frame.copy()
    transformed[DETAILED[4:7]] = np.log1p(transformed[DETAILED[4:7]])
    return transformed


def research_pipeline(algorithm: str, configuration: str) -> Pipeline:
    pipeline = build_pipeline(algorithm, SEED)
    if configuration == "detailed":
        return Pipeline([("lifestyle_log1p", FunctionTransformer(log_lifestyle, feature_names_out="one-to-one")), *pipeline.steps])
    if configuration != "binary":
        raise ValueError("Unknown feature representation.")
    return pipeline


def metrics(actual: np.ndarray, score: np.ndarray, threshold: float) -> dict:
    result = calculate_metrics(actual, (score >= threshold).astype(int), score)
    result["average_precision"] = result.pop("precision_recall_auc")
    result["log_loss"] = float(log_loss(actual, score, labels=[0, 1]))
    return result


def paired_differences(actual, binary, detailed, binary_threshold, detailed_threshold, groups, repetitions=BOOTSTRAPS, seed=SEED):
    """Resample common test groups with replacement; thresholds remain frozen."""
    _, inverse = np.unique(groups, return_inverse=True)
    count = int(inverse.max()) + 1
    rng = np.random.default_rng(seed)
    functions = {
        "roc_auc": lambda y, p, threshold, w: roc_auc_score(y, p, sample_weight=w),
        "average_precision": lambda y, p, threshold, w: average_precision_score(y, p, sample_weight=w),
        "brier_score": lambda y, p, threshold, w: brier_score_loss(y, p, sample_weight=w),
        "f1": lambda y, p, threshold, w: f1_score(y, p >= threshold, sample_weight=w, zero_division=0),
    }
    observed = {key: float(fn(actual, detailed, detailed_threshold, None) - fn(actual, binary, binary_threshold, None)) for key, fn in functions.items()}
    samples = {key: [] for key in functions}
    for _ in range(repetitions):
        weights = np.bincount(rng.integers(0, count, count), minlength=count)[inverse]
        if any(weights[actual == label].sum() == 0 for label in [0, 1]):
            continue
        for key, function in functions.items():
            samples[key].append(float(function(actual, detailed, detailed_threshold, weights) - function(actual, binary, binary_threshold, weights)))
    if any(len(values) < repetitions * .9 for values in samples.values()):
        raise ValueError("Insufficient valid paired bootstrap resamples.")
    return {
        "definition": "Detailed minus binary on identical test respondents; positive favors detailed except Brier score.",
        "method": "Paired percentile bootstrap of common binary-feature test groups; fitted models and validation thresholds frozen.",
        "seed": seed, "requested_repetitions": repetitions, "valid_repetitions": len(samples["f1"]), "confidence": .95,
        "metrics": {key: {"difference": observed[key], "lower": float(np.quantile(samples[key], .025)), "upper": float(np.quantile(samples[key], .975))} for key in functions},
    }


def interpretation(comparisons: dict) -> str:
    supported = [key for key, result in comparisons.items() if result["metrics"]["average_precision"]["lower"] > 0]
    if len(supported) == 2:
        conclusion = "Detailed inputs improve average precision for both algorithms in this matched test sample, with paired intervals above zero."
    elif supported:
        conclusion = "Evidence of improved average precision is algorithm-dependent; it is not a consistent benefit across both models."
    else:
        conclusion = "The paired intervals do not establish an average-precision improvement for either algorithm."
    return conclusion + " Practical value must be weighed against questionnaire burden and activity-definition differences; no clinical benefit is established."


def run(data: pd.DataFrame, reconstruction: dict, bootstraps=BOOTSTRAPS) -> dict:
    validate_cohort(data)
    partitions = partition_indices(data[BINARY], data[TARGET].to_numpy(dtype=int), SEED)
    groups = pd.MultiIndex.from_frame(data[BINARY]).factorize(sort=False)[0]
    target = data[TARGET].to_numpy(dtype=int)
    model_results, predictions = {}, {}
    for algorithm in ["logistic_regression", "random_forest"]:
        for configuration, columns in CONFIGURATIONS.items():
            key = f"{algorithm}_{configuration}"
            print(f"Fitting {key}: {len(partitions['train'])} training respondents", flush=True)
            pipeline = research_pipeline(algorithm, configuration)
            pipeline.fit(data.iloc[partitions["train"]][columns], target[partitions["train"]])
            scores = {name: pipeline.predict_proba(data.iloc[indices][columns])[:, 1] for name, indices in partitions.items()}
            threshold = select_threshold(target[partitions["validation"]], scores["validation"])
            test_score = scores["test"]
            predictions[key] = test_score
            fpr, tpr, _ = roc_curve(target[partitions["test"]], test_score)
            precision, recall, _ = precision_recall_curve(target[partitions["test"]], test_score)
            model_results[key] = {
                "algorithm": algorithm, "representation": configuration, "features": columns, "feature_count": 10,
                "parameters": pipeline.named_steps["model"].get_params(), "threshold": float(threshold),
                "threshold_selection": "Validation-only positive-class F1; ties prefer sensitivity, then the higher threshold.",
                "preprocessing": "Original training-only median imputer; LR training-only StandardScaler. Detailed lifestyle columns receive fixed log1p before either algorithm; seven shared predictors unchanged. No learned transform uses validation/test.",
                "metrics": {name: metrics(target[indices], scores[name], threshold) for name, indices in partitions.items()},
                "chart_data": {"roc_curve": _sample_curve(fpr, tpr), "precision_recall_curve": _sample_curve(recall, precision), "calibration": _calibration_data(target[partitions["test"]], test_score)},
                "subgroups": evaluate_subgroups(data.iloc[partitions["test"]], target[partitions["test"]], (test_score >= threshold).astype(int), test_score),
            }
            print(f"Evaluated {key}: AP={model_results[key]['metrics']['test']['average_precision']:.6f}", flush=True)
    comparisons = {}
    for algorithm in ["logistic_regression", "random_forest"]:
        print(f"Paired bootstrap: {algorithm}", flush=True)
        binary, detailed = f"{algorithm}_binary", f"{algorithm}_detailed"
        comparisons[algorithm] = paired_differences(target[partitions["test"]], predictions[binary], predictions[detailed], model_results[binary]["threshold"], model_results[detailed]["threshold"], groups[partitions["test"]], repetitions=bootstraps)
    manifest = data[["respondent_id"]].copy()
    manifest["binary_feature_group"] = groups
    manifest["partition"] = ""
    for name, indices in partitions.items():
        manifest.loc[indices, "partition"] = name
    manifest_path = PROCESSED / f"split-manifest-{VERSION}.csv"
    manifest.to_csv(manifest_path, index=False, mode="x")
    heldout = data.iloc[partitions["test"]][["respondent_id", TARGET]].copy()
    for key, scores in predictions.items():
        heldout[key] = scores
    heldout_path = PROCESSED / f"heldout-predictions-{VERSION}.csv"
    heldout.to_csv(heldout_path, index=False, mode="x")
    return {
        "schema_version": 1, "experiment_id": "cdc_lifestyle_comparison", "version": VERSION,
        "title": "Comparative Evaluation of Binary and Detailed Lifestyle Features for Diabetes-Related Status Prediction",
        "created_at_utc": datetime.now(timezone.utc).isoformat(), "dataset": reconstruction["dataset"],
        "eligible_records": len(data), "class_counts": distribution(data[TARGET]), "target_definition": TARGET_DEFINITION,
        "cohort_sha256": reconstruction["cohort_sha256"], "reconstruction_audit_sha256": sha256(RESULTS / "reconstruction_audit.json"),
        "split_manifest_sha256": sha256(manifest_path), "heldout_predictions_sha256": sha256(heldout_path),
        "shared_features": SHARED, "representations": CONFIGURATIONS,
        "partitions": {name: {"rows": len(indices), "class_counts": distribution(data.iloc[indices][TARGET]), "respondent_ids_sha256": __import__('hashlib').sha256('\n'.join(data.iloc[indices].respondent_id).encode()).hexdigest(), "groups": int(np.unique(groups[indices]).size)} for name, indices in partitions.items()},
        "split_method": "Seed 42; original greedy grouped class-count stratification, target 70/15/15. Binary 10-feature groups stay together for all four models; respondent IDs and target labels are identical across representations.",
        "software": {"python": platform.python_version(), "numpy": np.__version__, "pandas": pd.__version__, "scikit_learn": sklearn.__version__},
        "models": model_results, "paired_comparisons": comparisons, "interpretation": interpretation(comparisons),
        "calibration_findings": "Inspect reliability diagrams and bin counts with Brier/log loss. Class-weighted scores were not post-hoc calibrated; lower Brier loss alone does not prove better calibration.",
        "limitations": LIMITATIONS,
    }


def main() -> None:
    destination = RESULTS / "lifestyle_evaluation.json"
    if destination.exists():
        raise FileExistsError("Versioned results already exist. Do not overwrite; use a new experiment version.")
    cohort_path = PROCESSED / f"cohort-{VERSION}.csv"
    reconstruction = json.loads((RESULTS / "reconstruction_audit.json").read_text())
    if sha256(cohort_path) != reconstruction["cohort_sha256"] or not reconstruction["target_verification"]["verified"]:
        raise ValueError("Reconstruction provenance/target verification failed; refusing to train.")
    results = run(pd.read_csv(cohort_path), reconstruction)
    save_json(destination, results)
    print(results["interpretation"], flush=True)


if __name__ == "__main__":
    main()
