"""Final bounded RF validation: explicit fit -> select/freeze -> held-out evaluation.

Never imports a web handler, reconstructs survey data, or fits Logistic Regression.
Existing study outputs, frozen models and validation/test partitions are immutable.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import platform
from datetime import datetime, timezone
from fractions import Fraction
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import sklearn

from ML.cdc_model import CdcModel
from ml_experiments.cdc.experiment import FEATURES as OLD_FEATURES, partition_indices, _calibration_data
from ml_experiments.cdc_lifestyle_comparison.bounded_artifacts import (
    FEATURES, feature_schema, load_artifact, log_detailed_features, save_artifact, validate_inputs, write_json,
)
from ml_experiments.cdc_lifestyle_comparison.evaluation import metrics, paired_differences, research_pipeline, validate_cohort
from ml_experiments.cdc_lifestyle_comparison.reconstruction import BINARY, TARGET, TARGET_DEFINITION
from ml_experiments.cdc_lifestyle_comparison.sources import BASE, PROCESSED, RESULTS, ROOT, VERSION as PARENT_VERSION, sha256

VERSION = "brfss2015-rf-bounded-v1.0.0"
OUTPUT = BASE / "results" / VERSION
ARTIFACTS = BASE / "data" / "artifacts" / VERSION
PREDICTIONS = BASE / "data" / "processed" / VERSION
POLICY = {
    "reference": "Actual frozen deployed LR, threshold 0.5435921636671758, on identical clean validation respondents.",
    "constraints": ["Detailed RF recall >= deployed LR recall", "Detailed RF precision >= deployed LR precision"],
    "objective": "Highest eligible positive-class F1", "ties": ["Higher recall", "Higher threshold"],
    "arithmetic": "Exact integer-count cross-products and rational F1 ranking; prediction is score >= threshold.",
    "candidate_thresholds": "Distinct detailed RF validation scores only; no test thresholds or relaxed constraints.",
    "binary_rf": "Reference only; original research threshold is unchanged.",
    "recommendation_safety_check": "After freezing, require no reversal of the LR precision/recall advantage on the historical held-out subset for A; otherwise B with no retuning. This is not part of threshold optimization.",
    "test_role": "Previously inspected historical held-out subset; post-hoc operating-point assessment, not untouched independent confirmation.",
    "no_further_cycle": True,
}


def now() -> str:
    return datetime.now(timezone.utc).isoformat()


def id_hash(values: pd.Series) -> str:
    return hashlib.sha256("\n".join(values.astype(str)).encode()).hexdigest()


def score_hash(values: np.ndarray) -> str:
    return hashlib.sha256(np.asarray(values, dtype="<f8").tobytes()).hexdigest()


def original_results() -> dict:
    return json.loads((RESULTS / "lifestyle_evaluation.json").read_text(encoding="utf-8"))


def prepare() -> tuple[pd.DataFrame, pd.DataFrame, dict, CdcModel, dict]:
    """Verify unchanged data, original train split and common clean evaluation masks."""
    reference = original_results()
    cohort_path = PROCESSED / f"cohort-{PARENT_VERSION}.csv"
    manifest_path = PROCESSED / f"split-manifest-{PARENT_VERSION}.csv"
    for path, field in [(cohort_path, "cohort_sha256"), (manifest_path, "split_manifest_sha256")]:
        if sha256(path) != reference[field]:
            raise ValueError("Saved source fingerprint changed; no reconstruction or refit permitted.")
    data, manifest = pd.read_csv(cohort_path), pd.read_csv(manifest_path)
    validate_cohort(data)
    if not data.respondent_id.equals(manifest.respondent_id) or manifest.respondent_id.duplicated().any():
        raise ValueError("Respondent manifest mismatch.")
    groups = pd.MultiIndex.from_frame(data[BINARY]).factorize(sort=False)[0]
    if not np.array_equal(groups, manifest.binary_feature_group) or not manifest.groupby("binary_feature_group").partition.nunique().eq(1).all():
        raise ValueError("Input groups cross partitions.")
    partitions = {name: np.flatnonzero(manifest.partition.eq(name)) for name in ["train", "validation", "test"]}
    if sum(map(len, partitions.values())) != len(data):
        raise ValueError("Unknown partition.")
    for name, indices in partitions.items():
        if (len(indices) != reference["partitions"][name]["rows"]
                or id_hash(data.iloc[indices].respondent_id) != reference["partitions"][name]["respondent_ids_sha256"]):
            raise ValueError("Original research partition differs.")
    deployed = CdcModel()
    if deployed.pipeline is None:
        raise ValueError(deployed.error)
    old_path = ROOT / "ml_experiments/cdc/data/raw/diabetes_binary_health_indicators_BRFSS2015.csv"
    if "sha256:" + sha256(old_path) != deployed.metadata["dataset_identifier"]:
        raise ValueError("Deployed LR source dataset changed.")
    old = pd.read_csv(old_path)
    old_parts = partition_indices(old[OLD_FEATURES], old[TARGET].to_numpy(dtype=int), 42)
    for name, indices in old_parts.items():
        if hashlib.sha256(indices.astype("<i8").tobytes()).hexdigest() != deployed.metadata["partitions"][name]["index_sha256"]:
            raise ValueError("Deployed LR partition hash mismatch.")
    seen = pd.MultiIndex.from_frame(old.iloc[np.concatenate([old_parts["train"], old_parts["validation"]])][BINARY])
    eligible = ~pd.MultiIndex.from_frame(data[BINARY]).isin(seen) & data.BMI.between(12, 98).to_numpy()
    common = {name: indices[eligible[indices]] for name, indices in partitions.items() if name != "train"}
    if len(common["validation"]) != 19996 or len(common["test"]) != 21655:
        raise ValueError("Reviewed common cohorts have changed.")
    if (set(groups[common["validation"]]) & set(groups[partitions["train"]])
            or set(groups[common["test"]]) & set(groups[partitions["train"]])
            or set(groups[common["validation"]]) & set(groups[common["test"]])):
        raise ValueError("Clean evaluation groups overlap model training or one another.")
    audit = {
        "rows": len(data), "cohort_sha256": reference["cohort_sha256"],
        "split_manifest_sha256": reference["split_manifest_sha256"], "lr_original_partition_hashes_verified": True,
        "rf_partitions": {name: {"rows": len(ix), "respondent_ids_sha256": id_hash(data.iloc[ix].respondent_id)} for name, ix in partitions.items()},
        "common": {name: {"rows": len(ix), "respondent_ids_sha256": id_hash(data.iloc[ix].respondent_id),
                           "groups": int(manifest.iloc[ix].binary_feature_group.nunique())} for name, ix in common.items()},
        "selection_excludes": "Any binary input vector in original deployed LR training OR threshold-selection validation, and inputs outside deployed BMI domain.",
        "rf_train_common_validation_group_overlap": 0, "rf_train_common_test_group_overlap": 0,
        "common_validation_test_group_overlap": 0, "deployed_lr_seen_group_overlap": 0,
    }
    return data, manifest, {**partitions, "common_validation": common["validation"], "common_test": common["test"]}, deployed, audit


def threshold_candidates(actual: np.ndarray, scores: np.ndarray, baseline_matrix: list) -> tuple[pd.DataFrame, dict | None]:
    """Pure validation-only selector. Test labels/scores are not arguments."""
    actual, scores = np.asarray(actual), np.asarray(scores)
    if (actual.ndim != 1 or scores.shape != actual.shape or set(np.unique(actual)) != {0, 1}
            or not np.isfinite(scores).all() or not ((scores >= 0) & (scores <= 1)).all()):
        raise ValueError("Invalid validation labels/scores.")
    order = np.argsort(-scores, kind="stable")
    sorted_scores, labels = scores[order], actual[order].astype(int)
    ends = np.flatnonzero(np.r_[sorted_scores[1:] != sorted_scores[:-1], True])
    tp = labels.cumsum()[ends].astype(np.int64)
    fp = (ends + 1 - tp).astype(np.int64)
    positives, negatives = int(actual.sum()), int((actual == 0).sum())
    lr_tp, lr_fp = int(baseline_matrix[1][1]), int(baseline_matrix[0][1])
    if lr_tp < 1 or sum(map(sum, baseline_matrix)) != len(actual) or sum(baseline_matrix[1]) != positives:
        raise ValueError("Reference confusion matrix does not describe this validation cohort.")
    eligible = (tp >= lr_tp) & (tp * (lr_tp + lr_fp) >= lr_tp * (tp + fp))
    table = pd.DataFrame({"threshold": sorted_scores[ends], "tn": negatives-fp, "fp": fp,
                          "fn": positives-tp, "tp": tp, "precision": tp/(tp+fp), "recall": tp/positives,
                          "f1": 2*tp/(positives+tp+fp), "eligible": eligible})
    candidates = table.index[table.eligible]
    if len(candidates) == 0:
        return table, None
    index = max(candidates, key=lambda i: (Fraction(2*int(tp[i]), positives+int(tp[i])+int(fp[i])), int(tp[i]), float(table.at[i, "threshold"])))
    row = table.loc[index]
    return table, {"threshold": float(row.threshold), "precision": float(row.precision), "recall": float(row.recall),
                   "f1": float(row.f1), "confusion_matrix": [[int(row.tn), int(row.fp)], [int(row.fn), int(row.tp)]]}


def calibration(actual: np.ndarray, scores: np.ndarray) -> dict:
    bins = _calibration_data(actual, scores)
    gap = sum(abs(p-o)*n for p, o, n in zip(bins["mean_predicted_probability"], bins["observed_positive_fraction"], bins["count"])) / len(actual)
    return {"observed_positive_fraction": float(np.mean(actual)), "mean_score": float(np.mean(scores)),
            "ten_bin_absolute_gap": float(gap), "bins": bins,
            "interpretation": "Descriptive reliability only; no calibrator fitted. Brier/log loss do not isolate calibration; scores are not clinical probabilities."}


def fit() -> None:
    if OUTPUT.exists() or ARTIFACTS.exists() or PREDICTIONS.exists():
        raise FileExistsError("Version already started; never repeat fits or overwrite. Use select/evaluate for saved artifacts.")
    data, manifest, partitions, deployed, audit = prepare()
    reference = original_results()
    software = {"python": platform.python_version(), "numpy": np.__version__, "pandas": pd.__version__, "scikit_learn": sklearn.__version__}
    if software != reference["software"]:
        raise ValueError("Original runtime must match before RF reproduction.")
    recovery = sorted(str(p.relative_to(ROOT)) for p in (ROOT / "ML/models").rglob("*.joblib"))
    if any(BASE.rglob("*.joblib")):
        raise ValueError("A study artifact exists: inspect/recover it instead of automatically reproducing.")
    write_json(OUTPUT / "protocol.json", {
        "version": VERSION, "parent_version": PARENT_VERSION, "locked_at_utc": now(), "policy": POLICY,
        "target_definition": TARGET_DEFINITION, "cohort_audit": audit, "software": software,
        "recovery": {"scope": "Project model directories and all lifestyle-study subdirectories", "existing_other_bundles": recovery,
                     "lifestyle_rf_recovered": False, "action": "Reproduce only binary/detailed RF once on original training respondents."},
        "fit_code_sha256": sha256(Path(__file__)), "artifact_code_sha256": sha256(Path(__file__).with_name("bounded_artifacts.py")),
        "parent_results_sha256": sha256(RESULTS / "lifestyle_evaluation.json"),
        "original_research_source_sha256": sha256(BASE / "evaluation.py"),
        "deployed_metadata_sha256": sha256(ROOT / "ML/models/cdc-10/metadata.json"),
        "deployed_bundle_sha256": sha256(ROOT / "ML/models/cdc-10/pipeline.joblib"),
    })
    PREDICTIONS.mkdir(parents=True, exist_ok=False)
    for representation, columns in FEATURES.items():
        pipeline = research_pipeline("random_forest", representation)
        if pipeline.named_steps["model"].get_params() != reference["models"][f"random_forest_{representation}"]["parameters"]:
            raise ValueError("Original RF hyperparameters changed.")
        if representation == "detailed":
            pipeline.named_steps["lifestyle_log1p"].func = log_detailed_features
        training = data.iloc[partitions["train"]]
        validate_inputs(training[columns], feature_schema(representation))
        print(f"Fitting only RF {representation}: {len(training)} original training rows", flush=True)
        pipeline.fit(training[columns], training[TARGET].to_numpy(dtype=int))
        metadata = {
            "schema_version": 1, "experiment_version": VERSION, "model_family": "cdc_random_forest",
            "model_version": f"cdc-rf-{representation}-research-v1.0.0", "created_at_utc": now(), "software": software, "joblib_version": joblib.__version__,
            "model_parameters": pipeline.named_steps["model"].get_params(), "cohort_sha256": audit["cohort_sha256"],
            "training_partition": audit["rf_partitions"]["train"], "split_manifest_sha256": audit["split_manifest_sha256"],
            "threshold": reference["models"][f"random_forest_{representation}"]["threshold"],
            "threshold_status": "Original research validation-F1 threshold; bounded selection is separate.",
            "protocol_sha256": sha256(OUTPUT / "protocol.json"), "transform_code_sha256": sha256(Path(__file__).with_name("bounded_artifacts.py")),
        }
        save_artifact(ARTIFACTS / "reproduced" / representation, pipeline, representation, metadata)
        loaded, _, schema = load_artifact(ARTIFACTS / "reproduced" / representation)
        validation = data.iloc[partitions["validation"]]
        validate_inputs(validation[columns], schema)
        score = loaded.predict_proba(validation[columns])[:, 1]
        np.testing.assert_allclose(score, pipeline.predict_proba(validation[columns])[:, 1], rtol=0, atol=1e-12)
        pd.DataFrame({"respondent_id": validation.respondent_id.to_numpy(), "score": score}).to_csv(
            PREDICTIONS / f"validation-{representation}.csv", index=False, mode="x")
        print(f"Saved/reloaded RF {representation}; validation predictions retained, no test scoring yet", flush=True)
    write_json(OUTPUT / "fit_complete.json", {"completed_at_utc": now(), "models_fit": ["random_forest_binary", "random_forest_detailed"],
                                              "lr_fits": 0, "training_rows_each": len(partitions["train"]),
                                              "validation_files": {r: sha256(PREDICTIONS / f"validation-{r}.csv") for r in FEATURES}})


def select() -> None:
    if (OUTPUT / "threshold_freeze.json").exists():
        raise FileExistsError("Threshold already frozen: no repeated selection.")
    complete = json.loads((OUTPUT / "fit_complete.json").read_text())
    protocol = json.loads((OUTPUT / "protocol.json").read_text())
    if protocol["policy"] != POLICY:
        raise ValueError("Locked operating-point policy changed.")
    data, manifest, partitions, deployed, audit = prepare()
    if audit != protocol["cohort_audit"]:
        raise ValueError("Cohort protocol mismatch.")
    indices = partitions["common_validation"]
    actual = data.iloc[indices][TARGET].to_numpy(dtype=int)
    scores = {"deployed_lr": deployed.pipeline.predict_proba(data.iloc[indices][BINARY])[:, 1]}
    original = original_results()
    thresholds = {"deployed_lr": deployed.metadata["threshold"], **{f"rf_{r}": original["models"][f"random_forest_{r}"]["threshold"] for r in FEATURES}}
    for representation in FEATURES:
        path = PREDICTIONS / f"validation-{representation}.csv"
        if sha256(path) != complete["validation_files"][representation]:
            raise ValueError("Validation prediction checksum mismatch.")
        frame = pd.read_csv(path, float_precision="round_trip")
        expected = data.iloc[partitions["validation"]].respondent_id.reset_index(drop=True)
        if not frame.respondent_id.equals(expected):
            raise ValueError("Validation respondent alignment mismatch.")
        scores[f"rf_{representation}"] = frame.set_index("respondent_id").loc[data.iloc[indices].respondent_id, "score"].to_numpy()
    baseline = metrics(actual, scores["deployed_lr"], thresholds["deployed_lr"])
    table, chosen = threshold_candidates(actual, scores["rf_detailed"], baseline["confusion_matrix"])
    table.to_csv(PREDICTIONS / "validation-threshold-candidates.csv", index=False, mode="x")
    out = {"respondent_id": data.iloc[indices].respondent_id.to_numpy(), TARGET: actual, **scores}
    pd.DataFrame(out).to_csv(PREDICTIONS / "common-validation-predictions.csv", index=False, mode="x")
    frozen = {
        "version": VERSION, "frozen_at_utc": now(), "policy": POLICY, "validation_rows": len(indices),
        "validation_class_counts": {str(i): int((actual == i).sum()) for i in [0, 1]},
        "respondent_ids_sha256": id_hash(data.iloc[indices].respondent_id),
        "validation_only_score_sha256": {name: score_hash(score) for name, score in scores.items()},
        "baseline_thresholds": thresholds, "baseline_metrics": {name: metrics(actual, score, thresholds[name]) for name, score in scores.items()},
        "calibration": {name: calibration(actual, score) for name, score in scores.items()},
        "candidates_evaluated": len(table), "eligible_candidates": int(table.eligible.sum()), "selected": chosen,
        "validation_acceptance_met": chosen is not None, "test_data_used_for_selection": False,
        "threshold_table_sha256": sha256(PREDICTIONS / "validation-threshold-candidates.csv"),
        "validation_predictions_sha256": sha256(PREDICTIONS / "common-validation-predictions.csv"),
        "protocol_sha256": sha256(OUTPUT / "protocol.json"), "selection_code_sha256": sha256(Path(__file__)),
    }
    if chosen is not None:
        frozen["selected_metrics"] = metrics(actual, scores["rf_detailed"], chosen["threshold"])
    write_json(OUTPUT / "threshold_freeze.json", frozen)
    if chosen is not None:
        pipeline, parent, schema = load_artifact(ARTIFACTS / "reproduced" / "detailed")
        candidate_metadata = {key: value for key, value in parent.items() if key not in ["artifact_id", "artifact_sha256", "feature_schema_sha256"]}
        candidate_metadata.update({"model_version": "cdc-rf-lifestyle-candidate-v1.0.0", "threshold": chosen["threshold"],
                                   "threshold_status": "Bounded validation LR-recall/precision constraints; highest F1; not activated.",
                                   "threshold_freeze_sha256": sha256(OUTPUT / "threshold_freeze.json"), "parent_artifact_id": parent["artifact_id"]})
        save_artifact(ARTIFACTS / "candidate" / "detailed", pipeline, "detailed", candidate_metadata)
    print(json.dumps({"validation_rows": len(indices), "lr": baseline, "selected": chosen, "eligible_candidates": int(table.eligible.sum()), "threshold_frozen": True}), flush=True)


def evaluate() -> None:
    if (OUTPUT / "final_evaluation.json").exists():
        raise FileExistsError("Final evaluation exists. No repeated threshold/model-selection cycle.")
    freeze_path = OUTPUT / "threshold_freeze.json"
    frozen = json.loads(freeze_path.read_text())
    if frozen["policy"] != POLICY or frozen["test_data_used_for_selection"]:
        raise ValueError("Invalid frozen selection policy.")
    data, manifest, partitions, deployed, audit = prepare()
    indices = partitions["common_test"]
    actual = data.iloc[indices][TARGET].to_numpy(dtype=int)
    original = original_results()
    heldout_path = PROCESSED / f"heldout-predictions-{PARENT_VERSION}.csv"
    if sha256(heldout_path) != original["heldout_predictions_sha256"]:
        raise ValueError("Original held-out prediction checksum mismatch.")
    saved = pd.read_csv(heldout_path, float_precision="round_trip")
    if not saved.respondent_id.equals(data.iloc[partitions["test"]].respondent_id.reset_index(drop=True)):
        raise ValueError("Original held-out respondents differ.")
    scores = {"deployed_lr": deployed.pipeline.predict_proba(data.iloc[indices][BINARY])[:, 1]}
    reproduction = {}
    thresholds = frozen["baseline_thresholds"].copy()
    for representation, columns in FEATURES.items():
        pipeline, metadata, schema = load_artifact(ARTIFACTS / "reproduced" / representation)
        full_test = data.iloc[partitions["test"]]
        validate_inputs(full_test[columns], schema)
        current = pipeline.predict_proba(full_test[columns])[:, 1]
        previous = saved[f"random_forest_{representation}"].to_numpy()
        error = float(np.max(np.abs(current - previous)))
        if error > 1e-12:
            raise ValueError(f"RF {representation} did not reproduce old fixed test scores: {error}; stop without retuning.")
        reproduction[representation] = {"rows": len(full_test), "max_absolute_score_error": error, "tolerance": 1e-12,
                                        "original_threshold_label_mismatches": int(((current >= metadata["threshold"]) != (previous >= metadata["threshold"])).sum())}
        lookup = pd.Series(current, index=full_test.respondent_id)
        scores[f"rf_{representation}"] = lookup.loc[data.iloc[indices].respondent_id].to_numpy()
        pd.DataFrame({"respondent_id": full_test.respondent_id.to_numpy(), "score": current}).to_csv(PREDICTIONS / f"test-{representation}.csv", index=False, mode="x")
    if frozen["selected"] is not None:
        thresholds["rf_detailed"] = frozen["selected"]["threshold"]
        candidate, candidate_meta, schema = load_artifact(ARTIFACTS / "candidate" / "detailed")
        if candidate_meta["threshold_freeze_sha256"] != sha256(freeze_path) or candidate_meta["threshold"] != thresholds["rf_detailed"]:
            raise ValueError("Candidate artifact threshold identity mismatch.")
        np.testing.assert_allclose(candidate.predict_proba(data.iloc[indices][FEATURES["detailed"]])[:, 1], scores["rf_detailed"], rtol=0, atol=1e-12)
    test_metrics = {name: metrics(actual, score, thresholds[name]) for name, score in scores.items()}
    reference = test_metrics["deployed_lr"]
    detailed = test_metrics["rf_detailed"]
    # This is a post-freeze descriptive generalization check, never a threshold search.
    test_pareto = (detailed["recall_sensitivity"] >= reference["recall_sensitivity"]
                   and detailed["precision"] >= reference["precision"])
    decision = "A" if frozen["validation_acceptance_met"] and test_pareto else "B"
    uncertainty = {}
    for key in ["rf_binary", "rf_detailed"]:
        print(f"Paired fixed-threshold bootstrap: {key} minus deployed LR", flush=True)
        uncertainty[key] = paired_differences(actual, scores["deployed_lr"], scores[key], thresholds["deployed_lr"], thresholds[key], manifest.iloc[indices].binary_feature_group.to_numpy())
    pd.DataFrame({"respondent_id": data.iloc[indices].respondent_id.to_numpy(), TARGET: actual, **scores}).to_csv(
        PREDICTIONS / "common-test-predictions.csv", index=False, mode="x")
    report = {
        "version": VERSION, "evaluated_at_utc": now(), "target_definition": TARGET_DEFINITION,
        "threshold_freeze_sha256": sha256(freeze_path), "cohort_audit": audit,
        "test_rows": len(indices), "test_class_counts": {str(i): int((actual == i).sum()) for i in [0, 1]},
        "test_status": POLICY["test_role"], "genuinely_untouched_confirmation_available": False,
        "thresholds": thresholds, "metrics": test_metrics, "calibration": {name: calibration(actual, score) for name, score in scores.items()},
        "original_detailed_threshold_metrics": metrics(actual, scores["rf_detailed"], frozen["baseline_thresholds"]["rf_detailed"]),
        "reproduction": reproduction, "paired_comparisons": uncertainty,
        "validation_acceptance_met": frozen["validation_acceptance_met"], "heldout_recall_and_precision_match_lr": test_pareto,
        "recommendation": decision,
        "recommendation_basis": "A requires validation eligibility, successful artifact/reproduction checks and no reversal of the LR precision/recall advantage on the frozen historical hold-out. Otherwise B; no threshold revision or additional cycle.",
        "operating_point_deltas_vs_lr": {name: {metric: float(value[metric]-reference[metric]) for metric in ["precision", "recall_sensitivity", "f1", "roc_auc", "average_precision", "brier_score"]} for name, value in test_metrics.items() if name != "deployed_lr"},
        "test_predictions_sha256": sha256(PREDICTIONS / "common-test-predictions.csv"),
        "deployment_activated": False, "lr_retrained": False, "questionnaire_changed": False,
        "limitations": ["Historical test already inspected; not independent confirmation or clinical validation.",
                        "Unweighted selected US survey cohort; not validated for Malaysian users or prospective disease onset.",
                        "Class-weighted scores remain uncalibrated; no new calibrator was fitted.",
                        "Activity/diet questionnaire derivation parity and comprehension remain implementation gates, not established by this numerical validation."],
    }
    write_json(OUTPUT / "final_evaluation.json", report)
    print(json.dumps({"recommendation": decision, "validation_acceptance_met": frozen["validation_acceptance_met"], "test_metrics": test_metrics, "reproduction": reproduction}), flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("phase", choices=["fit", "select", "evaluate"])
    globals()[parser.parse_args().phase]()
