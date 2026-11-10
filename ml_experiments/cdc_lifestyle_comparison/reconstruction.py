"""Matched 2015 survey reconstruction. No production model dependencies or writes."""
from __future__ import annotations

import json
from pathlib import Path

import numpy as np
import pandas as pd

from ml_experiments.cdc.experiment import FEATURES as ORIGINAL_FEATURES
from ml_experiments.cdc_lifestyle_comparison.sources import RAW, ROOT, PROCESSED, RESULTS, VERSION, sha256, save_json

TARGET = "Diabetes_binary"
SHARED = ["HighBP", "HighChol", "BMI", "Smoker", "GenHlth", "Sex", "Age"]
BINARY = ["HighBP", "HighChol", "BMI", "Smoker", "PhysActivity", "Fruits", "Veggies", "GenHlth", "Sex", "Age"]
DETAILED = ["HighBP", "HighChol", "BMI", "Smoker", "ActivityMinutes", "FruitFrequency", "VegetableFrequency", "GenHlth", "Sex", "Age"]
FOOD = ["FRUITJU1", "FRUIT1", "FVBEANS", "FVGREEN", "FVORANG", "VEGETAB1"]
COMPONENTS = ["FTJUDA1_", "FRUTDA1_", "BEANDAY_", "GRENDAY_", "ORNGDAY_", "VEGEDA1_"]
ZERO_FIELDS = ["PA1MIN_", "PAMISS1_", "_FRUTSUM", "_VEGESUM", "_FRUITEX", "_VEGETEX", *COMPONENTS]
XPORT_ZERO_ARTIFACT = 2.0 ** -260
NEEDED = ["_STATE", "SEQNO", "_PSU", "_STSTR", "_LLCPWT", "DIABETE3", "_RFHYPE5", "TOLDHI2", "_BMI5", "SMOKE100", "GENHLTH", "SEX", "_AGEG5YR", "EXERANY2", "_TOTINDA", "_FRTLT1", "_VEGLT1", "PA1MIN_", "PAMISS1_", "_FRUTSUM", "_VEGESUM", "_FRUITEX", "_VEGETEX", *FOOD, *COMPONENTS]
TARGET_DEFINITION = "1 = self-reported diabetes (DIABETE3=1); 0 = no diabetes, prediabetes/borderline, or pregnancy-only diabetes (DIABETE3=2,3,4). Unknown/refused/missing excluded."


def target_from_raw(values: pd.Series) -> pd.Series:
    return values.map({1: 1, 2: 0, 3: 0, 4: 0})


def daily_frequency(values: pd.Series) -> pd.Series:
    """2015 dietary codes to times/day, reproducing component rounding to hundredths."""
    output = pd.Series(np.nan, index=values.index, dtype=float)
    for low, high, offset, denominator in [(101, 199, 100, 1), (201, 299, 200, 7), (301, 399, 300, 30)]:
        selected = values.between(low, high) & values.eq(np.floor(values))
        output.loc[selected] = np.floor(((values.loc[selected] - offset) / denominator) * 100 + .5 + 1e-10) / 100
    output.loc[values.eq(300)] = .02
    output.loc[values.eq(555)] = 0
    return output


def weekly_frequency(values: pd.Series) -> pd.Series:
    output = pd.Series(np.nan, index=values.index, dtype=float)
    weekly = values.between(101, 199) & values.eq(np.floor(values))
    monthly = values.between(201, 299) & values.eq(np.floor(values))
    output.loc[weekly] = values.loc[weekly] - 100
    output.loc[monthly] = (values.loc[monthly] - 200) * 7 / 30
    return output


def duration_minutes(values: pd.Series) -> pd.Series:
    valid = values.between(0, 959) & ~values.isin([777, 999]) & values.eq(np.floor(values))
    return (np.floor(values / 100) * 60 + values % 100).where(valid)


def verify_target(three: pd.DataFrame, binary: pd.DataFrame) -> dict:
    """Direct row-wise feature and target comparison; fail closed on any mismatch."""
    if list(three.columns) != ["Diabetes_012", *ORIGINAL_FEATURES] or list(binary.columns) != [TARGET, *ORIGINAL_FEATURES]:
        raise ValueError("Unexpected original three-class/binary comparison schema.")
    if len(three) != len(binary) or three.empty or not three.Diabetes_012.isin([0, 1, 2]).all():
        raise ValueError("Invalid original three-class comparison data.")
    feature_mismatches = int((three[ORIGINAL_FEATURES].to_numpy() != binary[ORIGINAL_FEATURES].to_numpy()).any(axis=1).sum())
    expected = three.Diabetes_012.eq(2).astype(int)
    label_mismatches = int((expected.to_numpy() != binary[TARGET].to_numpy()).sum())
    if feature_mismatches or label_mismatches:
        raise ValueError(f"Original target verification failed: {feature_mismatches} feature rows, {label_mismatches} labels.")
    return {
        "verified": True, "rows_compared": len(binary), "feature_row_mismatches": feature_mismatches,
        "label_mismatches": label_mismatches, "three_class_counts": {str(int(k)): int(v) for k, v in three.Diabetes_012.value_counts().sort_index().items()},
        "cross_tabulation": pd.crosstab(three.Diabetes_012, binary[TARGET]).to_dict(),
        "definition": TARGET_DEFINITION,
    }


def verify_author_code(notebook_response: Path) -> dict:
    response = json.loads(notebook_response.read_text(encoding="utf-8"))
    notebook = json.loads(response["blob"]["source"])
    sources = ["".join(cell["source"]) for cell in notebook["cells"] if cell["cell_type"] == "code"]
    conversion = next((source for source in sources if "brfss_binary['Diabetes_012']" in source and "replace({1:0})" in source and "replace({2:1})" in source), None)
    raw_conversion = next((source for source in sources if "replace({2:0, 3:0, 1:2, 4:1})" in source), None)
    if conversion is None or raw_conversion is None:
        raise ValueError("The downloaded author's code no longer matches the verified recoding; inspect before proceeding.")
    return {"author": response["metadata"]["author"], "notebook_id": response["metadata"]["id"], "source_sha256": sha256(notebook_response), "raw_to_three_class": {"1": 2, "2": 0, "3": 0, "4": 1}, "three_class_to_binary": {"0": 0, "1": 0, "2": 1}, "verified": True}


def distribution(values: pd.Series) -> dict:
    return {str(int(key)): int(count) for key, count in values.dropna().value_counts().sort_index().items()}


def profile(frame: pd.DataFrame, columns: list[str]) -> dict:
    output = {}
    for column in columns:
        values = frame[column].dropna().astype(float)
        output[column] = {
            "missing": int(frame[column].isna().sum()), "unique": int(values.nunique()),
            "mean": float(values.mean()) if len(values) else None,
            "std": float(values.std()) if len(values) > 1 else None,
            "quantiles": {str(q): float(values.quantile(q)) for q in [0, .01, .25, .5, .75, .99, 1]} if len(values) else {},
        }
    return output


def reconstruct_frame(raw: pd.DataFrame) -> tuple[pd.DataFrame, dict]:
    missing = set(NEEDED) - set(raw.columns)
    if missing or raw.empty:
        raise ValueError(f"Missing required CDC columns or empty data: {sorted(missing)}")
    zero_counts = {name: int(raw[name].eq(XPORT_ZERO_ARTIFACT).sum()) for name in ZERO_FIELDS}
    raw = raw.copy()
    for name in ZERO_FIELDS:
        raw[name] = raw[name].mask(raw[name].eq(XPORT_ZERO_ARTIFACT), 0.)
    if raw[["_STATE", "SEQNO"]].isna().any().any() or raw.duplicated(["_STATE", "SEQNO"]).any():
        raise ValueError("Missing or duplicate respondent identifiers.")
    for column in NEEDED:
        if not pd.api.types.is_numeric_dtype(raw[column]):
            raise ValueError(f"Expected numeric CDC data: {column}")
        if np.isinf(raw[column].to_numpy(dtype=float)).any():
            raise ValueError(f"Non-finite CDC value: {column}")
    data = pd.DataFrame(index=raw.index)
    data[TARGET] = target_from_raw(raw.DIABETE3)
    data["HighBP"] = raw._RFHYPE5.map({1: 0, 2: 1})
    data["HighChol"] = raw.TOLDHI2.map({1: 1, 2: 0})
    data["BMI"] = (raw._BMI5 / 100).where(raw._BMI5.between(1200, 9999)).round(0)
    data["Smoker"] = raw.SMOKE100.map({1: 1, 2: 0})
    data["GenHlth"] = raw.GENHLTH.where(raw.GENHLTH.isin([1, 2, 3, 4, 5]))
    data["Sex"] = raw.SEX.map({1: 1, 2: 0})
    data["Age"] = raw._AGEG5YR.where(raw._AGEG5YR.isin(range(1, 14)))
    for name, source in [("PhysActivity", "_TOTINDA"), ("Fruits", "_FRTLT1"), ("Veggies", "_VEGLT1")]:
        data[name] = raw[source].map({1: 1, 2: 0})
    data["ActivityMinutes"] = raw.PA1MIN_.where(raw.PA1MIN_.between(0, 99999))
    data.loc[raw.EXERANY2.eq(2), "ActivityMinutes"] = 0
    data["FruitFrequency"] = raw._FRUTSUM / 100
    data["VegetableFrequency"] = raw._VEGESUM / 100
    rules = {
        "known_diabetes_status": data[TARGET].notna(),
        "seven_shared_features_available": data[SHARED].notna().all(axis=1),
        "binary_lifestyle_available": data[["PhysActivity", "Fruits", "Veggies"]].notna().all(axis=1),
        "complete_acceptable_diet": raw._FRUITEX.eq(0) & raw._VEGETEX.eq(0) & data.FruitFrequency.between(0, 16) & data.VegetableFrequency.between(0, 23),
        "complete_activity_or_documented_inactivity": raw.EXERANY2.eq(2) | (raw.EXERANY2.eq(1) & raw.PAMISS1_.eq(0) & data.ActivityMinutes.notna()),
    }
    eligible = pd.Series(True, index=raw.index)
    flow = []
    for reason, valid in rules.items():
        before = int(eligible.sum())
        eligible &= valid
        flow.append({"rule": reason, "excluded_at_step": before - int(eligible.sum()), "remaining": int(eligible.sum()), "fails_rule_total": int((~valid).sum())})
    cohort = data.loc[eligible].copy()
    if cohort.empty or set(cohort[TARGET].unique()) != {0, 1}:
        raise ValueError("No suitable two-class matched cohort after reconstruction.")
    for name in [TARGET, *BINARY]:
        if not cohort[name].eq(np.floor(cohort[name])).all():
            raise ValueError(f"Fractional categorical input: {name}")
    checks = {
        "activity_binary_vs_raw": int((cohort.PhysActivity != raw.loc[eligible, "EXERANY2"].map({1: 1, 2: 0})).sum()),
        "fruit_binary_vs_frequency": int((cohort.Fruits != cohort.FruitFrequency.ge(1).astype(int)).sum()),
        "vegetable_binary_vs_frequency": int((cohort.Veggies != cohort.VegetableFrequency.ge(1).astype(int)).sum()),
    }
    for source, component in zip(FOOD, COMPONENTS):
        decoded = daily_frequency(raw.loc[eligible, source])
        calculated = raw.loc[eligible, component] / 100
        checks[f"{source}_vs_{component}"] = int((decoded.isna() | calculated.isna() | (decoded - calculated).abs().gt(.00001)).sum())
    for frequency, components in [("FruitFrequency", COMPONENTS[:2]), ("VegetableFrequency", COMPONENTS[2:])]:
        computed = raw.loc[eligible, components].sum(axis=1, min_count=len(components)) / 100
        checks[f"{frequency}_vs_components"] = int((computed.isna() | (computed - cohort[frequency]).abs().gt(.00001)).sum())
    if any(checks.values()):
        raise ValueError(f"CDC derivation consistency failed: {checks}")
    cohort.insert(0, "respondent_id", "2015:" + raw.loc[eligible, "_STATE"].astype("int64").astype(str) + ":" + raw.loc[eligible, "SEQNO"].astype("int64").astype(str))
    for column in ["_STATE", "_PSU", "_STSTR", "_LLCPWT", "DIABETE3"]:
        cohort[column] = raw.loc[eligible, column]
    cohort = cohort.reset_index(drop=True)
    audit = {
        "xport_zero_canonicalization": {"reader_artifact": XPORT_ZERO_ARTIFACT, "counts": zero_counts, "rule": "Only the exact IBM-zero decoding artifact in documented zero-capable fields is restored to zero; NaN and missing codes are unchanged. Original XPT and extracted reader-output cache remain unmodified."},
        "raw_records": len(raw), "eligible_records": len(cohort), "excluded_records": len(raw) - len(cohort),
        "exclusion_flow": flow, "raw_missing_counts": raw[NEEDED].isna().sum().astype(int).to_dict(),
        "raw_special_code_counts": {column: distribution(raw[column]) for column in ["DIABETE3", "_FRUITEX", "_VEGETEX", "PAMISS1_", "EXERANY2"]},
        "class_counts": distribution(cohort[TARGET]), "checks": checks,
        "included_profiles": profile(data.loc[eligible], [TARGET, *BINARY, "ActivityMinutes", "FruitFrequency", "VegetableFrequency"]),
        "excluded_profiles": profile(data.loc[~eligible], [TARGET, *SHARED]),
        "included_state_counts": distribution(raw.loc[eligible, "_STATE"]), "excluded_state_counts": distribution(raw.loc[~eligible, "_STATE"]),
        "structural_zero_activity_count": int(raw.loc[eligible, "EXERANY2"].eq(2).sum()),
        "any_activity_but_zero_equivalent_minutes": int((cohort.PhysActivity.eq(1) & cohort.ActivityMinutes.eq(0)).sum()),
        "activity_above_20160_minutes": int(cohort.ActivityMinutes.gt(20160).sum()),
        "repeated_binary_vectors_after_first": int(cohort.duplicated(BINARY).sum()),
        "survey_weight_missing": int(cohort._LLCPWT.isna().sum()),
    }
    return cohort, audit


def extract_raw() -> pd.DataFrame:
    cache = PROCESSED / "cdc_selected_raw.csv"
    cache_metadata = PROCESSED / "cdc_selected_raw_manifest.json"
    if cache.exists():
        metadata = json.loads(cache_metadata.read_text())
        if metadata["sha256"] != sha256(cache) or metadata["xpt_sha256"] != sha256(RAW / "LLCP2015.XPT"):
            raise ValueError("Selected raw cache no longer matches its original CDC source.")
        return pd.read_csv(cache)
    chunks = []
    with pd.read_sas(RAW / "LLCP2015.XPT", format="xport", encoding="latin-1", chunksize=10000) as reader:
        for chunk in reader:
            if set(NEEDED) - set(chunk):
                raise ValueError("Official release lacks required 2015 variables.")
            chunks.append(chunk[NEEDED].copy())
    raw = pd.concat(chunks, ignore_index=True)
    if len(raw) != 441456:
        raise ValueError(f"Unexpected official 2015 record count: {len(raw)}")
    PROCESSED.mkdir(parents=True, exist_ok=True)
    raw.to_csv(cache, index=False, mode="x")
    save_json(cache_metadata, {"sha256": sha256(cache), "xpt_sha256": sha256(RAW / "LLCP2015.XPT"), "rows": len(raw), "columns": NEEDED})
    return raw


def main() -> None:
    if (RESULTS / "reconstruction_audit.json").exists():
        raise FileExistsError("This reconstruction version already exists; preserve it and use a new version.")
    three_path = RAW / "diabetes_012_health_indicators_BRFSS2015.csv"
    existing_path = ROOT / "ml_experiments/cdc/data/raw/diabetes_binary_health_indicators_BRFSS2015.csv"
    comparison = verify_target(pd.read_csv(three_path), pd.read_csv(existing_path))
    comparison.update({"three_class_sha256": sha256(three_path), "existing_binary_sha256": sha256(existing_path), "author_code": verify_author_code(RAW / "author_notebook_response.json")})
    print(f"Direct target verification: {comparison['rows_compared']} rows, zero mismatches", flush=True)
    raw = extract_raw()
    cohort, audit = reconstruct_frame(raw)
    cohort_path = PROCESSED / f"cohort-{VERSION}.csv"
    cohort.to_csv(cohort_path, index=False, mode="x")
    audit.update({"schema_version": 1, "experiment_version": VERSION, "dataset": "CDC BRFSS 2015 matched lifestyle cohort", "target_definition": TARGET_DEFINITION,
                  "target_verification": comparison, "cohort_sha256": sha256(cohort_path), "selected_raw_sha256": sha256(PROCESSED / "cdc_selected_raw.csv"),
                  "original_xpt_sha256": sha256(RAW / "LLCP2015.XPT"), "sources": json.loads((RAW / "sources.json").read_text()),
                  "binary_features": BINARY, "detailed_features": DETAILED, "shared_features": SHARED})
    save_json(RESULTS / "reconstruction_audit.json", audit)
    print(json.dumps({key: audit[key] for key in ["raw_records", "eligible_records", "excluded_records", "class_counts", "exclusion_flow"]}), flush=True)


if __name__ == "__main__":
    main()
