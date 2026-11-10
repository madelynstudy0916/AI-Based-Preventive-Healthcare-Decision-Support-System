"""Package the approved bounded RF without fitting, activating or replacing anything."""
from __future__ import annotations

import json
from pathlib import Path
from unittest.mock import patch

import joblib

from ml_experiments.cdc_lifestyle_comparison.bounded_artifacts import load_artifact, save_artifact, write_json
from ml_experiments.cdc_lifestyle_comparison.bounded_validation import ARTIFACTS, OUTPUT, VERSION
from ml_experiments.cdc_lifestyle_comparison.sources import ROOT, sha256


def package() -> None:
    evaluation = json.loads((OUTPUT / "final_evaluation.json").read_text())
    frozen = json.loads((OUTPUT / "threshold_freeze.json").read_text())
    if (evaluation["recommendation"] != "A" or not evaluation["validation_acceptance_met"]
            or not evaluation["heldout_recall_and_precision_match_lr"]
            or evaluation["threshold_freeze_sha256"] != sha256(OUTPUT / "threshold_freeze.json")):
        raise ValueError("No approved bounded result; do not prepare a deployment package.")
    pipeline, candidate, schema = load_artifact(ARTIFACTS / "candidate/detailed")
    if candidate["threshold"] != frozen["selected"]["threshold"]:
        raise ValueError("Candidate threshold differs from frozen validation decision.")
    signature = joblib.hash(pipeline, hash_name="sha1")
    metadata = {key: value for key, value in candidate.items() if key not in ["artifact_id", "artifact_sha256", "feature_schema_sha256"]}
    metadata.update({
        "model_version": "cdc-rf-lifestyle-prototype-v1.0.0", "feature_configuration": "detailed_lifestyle_10",
        "dataset": "CDC BRFSS 2015 matched lifestyle cohort", "dataset_identifier": "sha256:" + evaluation["cohort_audit"]["cohort_sha256"],
        "candidate_artifact_id": candidate["artifact_id"], "final_evaluation_sha256": sha256(OUTPUT / "final_evaluation.json"),
        "fitted_pipeline_signature": signature, "signature_note": "joblib SHA1 of fitted object verifies identical estimator state, separately from SHA256 file integrity.",
        "threshold_status": "Final bounded LR-recall/precision validation rule met; historical held-out check also met. Frozen, not activated.",
        "activation_status": "Prepared for controlled non-clinical prototype only; current LR, /predict/cdc and questionnaire remain unchanged.",
        "raw_encoder_status": "Not implemented. CDC raw-answer derivation/parity and questionnaire validation are required before activation.",
        "supported_prototype_domain": {"BMI": [12, 98], "exact_age_years_for_activity": [18, 99],
                                       "complete_known_inputs_required": True,
                                       "note": "Research feature schema records the wider training BMI domain 12-100; prototype raw-input/API validation must enforce this narrower LR-compatible validated domain."},
        "inference_contract": {"version": "cdc_lifestyle_v1", "features": schema["features"],
                               "input": "Complete CDC-compatible pre-log1p feature vector, generated from confirmed raw survey answers.",
                               "score": "Experimental classifier score; not a clinical probability or future-onset estimate.",
                               "classification": "Class 1 if score >= threshold; otherwise class 0.",
                               "explanation_method": "not_available; no fabricated individual RF coefficients/log-odds contributions"},
        "packager_sha256": sha256(Path(__file__)),
    })
    destination = ARTIFACTS / "prototype/detailed"
    sidecar = save_artifact(destination, pipeline, "detailed", metadata)
    loaded, verified, _ = load_artifact(destination)
    if joblib.hash(loaded, hash_name="sha1") != signature:
        raise ValueError("Packaging changed fitted pipeline state.")
    write_json(OUTPUT / "prototype_artifact.json", {
        "version": VERSION, "model_version": verified["model_version"], "model_family": verified["model_family"],
        "artifact_directory": str(destination.relative_to(ROOT)).replace("\\", "/"),
        "artifact_id": sidecar["artifact_id"], "pipeline_sha256": sha256(destination / "pipeline.joblib"),
        "metadata_sha256": sha256(destination / "metadata.json"), "schema_sha256": sha256(destination / "feature_schema.json"),
        "manifest_sha256": sha256(destination / "manifest.json"), "fitted_pipeline_signature": signature,
        "threshold": verified["threshold"], "activation_performed": False, "model_fits_during_packaging": 0,
    })
    print(json.dumps({"model_version": verified["model_version"], "threshold": verified["threshold"],
                      "artifact_directory": str(destination), "fitted_state_unchanged": True, "activated": False}), flush=True)


if __name__ == "__main__":
    with patch("sklearn.pipeline.Pipeline.fit", side_effect=AssertionError("Packaging must never fit")):
        package()
