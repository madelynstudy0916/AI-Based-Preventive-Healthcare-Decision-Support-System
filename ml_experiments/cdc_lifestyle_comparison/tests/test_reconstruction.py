"""Synthetic fixtures test coding only; never used for research results."""
import unittest

import numpy as np
import pandas as pd

from ml_experiments.cdc.experiment import FEATURES
from ml_experiments.cdc_lifestyle_comparison.reconstruction import (
    NEEDED, FOOD, COMPONENTS, BINARY, SHARED, daily_frequency, weekly_frequency,
    duration_minutes, target_from_raw, verify_target, reconstruct_frame, ZERO_FIELDS, XPORT_ZERO_ARTIFACT,
)


def raw_fixture(rows=300):
    rng = np.random.default_rng(17)
    frame = pd.DataFrame(0., index=range(rows), columns=NEEDED)
    frame["_STATE"] = 1
    frame["SEQNO"] = np.arange(1, rows + 1)
    frame["_PSU"] = frame.SEQNO
    frame["_STSTR"] = 1001
    frame["_LLCPWT"] = 100
    frame["DIABETE3"] = np.arange(rows) % 4 + 1
    for column in ["_RFHYPE5", "TOLDHI2", "SMOKE100", "SEX", "EXERANY2"]:
        frame[column] = rng.integers(1, 3, rows)
    frame["_BMI5"] = rng.integers(1800, 4000, rows)
    frame["GENHLTH"] = rng.integers(1, 6, rows)
    frame["_AGEG5YR"] = rng.integers(1, 14, rows)
    frame["_TOTINDA"] = frame.EXERANY2
    frame["PA1MIN_"] = rng.integers(0, 900, rows)
    frame.loc[frame.EXERANY2.eq(2), "PA1MIN_"] = np.nan
    for source, calculated in zip(FOOD, COMPONENTS):
        frame[source] = rng.choice([101, 102, 201, 203, 300, 555], rows)
        frame[calculated] = (daily_frequency(frame[source]) * 100).round()
    frame["_FRUTSUM"] = frame[COMPONENTS[:2]].sum(axis=1)
    frame["_VEGESUM"] = frame[COMPONENTS[2:]].sum(axis=1)
    frame["_FRTLT1"] = np.where(frame._FRUTSUM.ge(100), 1, 2)
    frame["_VEGLT1"] = np.where(frame._VEGESUM.ge(100), 1, 2)
    return frame


class ReconstructionTest(unittest.TestCase):
    def test_xport_zero_artifact_is_restored_without_imputing_unknown_values(self):
        raw = raw_fixture()
        expected, _ = reconstruct_frame(raw)
        for name in ZERO_FIELDS:
            raw[name] = raw[name].mask(raw[name].eq(0), XPORT_ZERO_ARTIFACT)
        actual, audit = reconstruct_frame(raw)
        pd.testing.assert_frame_equal(expected, actual)
        self.assertGreater(audit["xport_zero_canonicalization"]["counts"]["_FRUITEX"], 0)
        raw.loc[0, "_FRUITEX"] = np.nan
        actual, _ = reconstruct_frame(raw)
        self.assertEqual(len(actual), len(raw) - 1)

    def test_frequency_codes_units_and_missing_are_not_zero_filled(self):
        result = daily_frequency(pd.Series([101, 207, 330, 300, 555, 777, 999, np.nan, 100, 101.5]))
        np.testing.assert_array_equal(result.iloc[:5], [1, 1, 1, .02, 0])
        self.assertTrue(result.iloc[5:].isna().all())
        np.testing.assert_allclose(weekly_frequency(pd.Series([107, 230])).to_numpy(), [7, 7])
        self.assertEqual(duration_minutes(pd.Series([130])).iloc[0], 90)
        self.assertTrue(duration_minutes(pd.Series([777, 999])).isna().all())

    def test_diabetes_positive_excludes_prediabetes_and_pregnancy_only(self):
        labels = target_from_raw(pd.Series([1, 2, 3, 4, 7, 9, np.nan]))
        np.testing.assert_array_equal(labels.iloc[:4], [1, 0, 0, 0])
        self.assertTrue(labels.iloc[4:].isna().all())

    def test_direct_three_class_comparison_catches_label_and_feature_misalignment(self):
        three = pd.DataFrame(0, index=range(3), columns=["Diabetes_012", *FEATURES])
        three["Diabetes_012"] = [0, 1, 2]
        binary = three.rename(columns={"Diabetes_012": "Diabetes_binary"}).copy()
        binary["Diabetes_binary"] = [0, 0, 1]
        self.assertEqual(verify_target(three, binary)["label_mismatches"], 0)
        binary.loc[1, "Diabetes_binary"] = 1
        with self.assertRaisesRegex(ValueError, "verification failed"):
            verify_target(three, binary)
        binary.loc[1, "Diabetes_binary"] = 0
        binary.loc[0, "BMI"] = 25
        with self.assertRaisesRegex(ValueError, "feature rows"):
            verify_target(three, binary)

    def test_same_cohort_preserves_shared_features_and_documented_inactive_zeros(self):
        raw = raw_fixture()
        cohort, audit = reconstruct_frame(raw)
        self.assertEqual(len(cohort), len(raw))
        self.assertEqual(audit["excluded_records"], 0)
        self.assertFalse(cohort[[*BINARY, "ActivityMinutes", "FruitFrequency", "VegetableFrequency"]].isna().any().any())
        self.assertTrue(cohort.loc[cohort.PhysActivity.eq(0), "ActivityMinutes"].eq(0).all())
        self.assertEqual(cohort.loc[0, "HighBP"], {1: 0, 2: 1}[raw.loc[0, "_RFHYPE5"]])
        self.assertEqual(cohort.loc[0, "BMI"], round(raw.loc[0, "_BMI5"] / 100))
        self.assertEqual(cohort.loc[0, "Sex"], {1: 1, 2: 0}[raw.loc[0, "SEX"]])
        self.assertEqual(cohort.loc[3, "Diabetes_binary"], 0)
        self.assertEqual(len(SHARED), 7)

    def test_common_eligibility_excludes_missing_and_partial_records_once(self):
        raw = raw_fixture()
        raw.loc[0, "DIABETE3"] = 7
        raw.loc[1, "TOLDHI2"] = 9
        raw.loc[2, "_FRUITEX"] = 1
        raw.loc[3, ["EXERANY2", "_TOTINDA", "PAMISS1_"]] = [1, 1, 1]
        cohort, audit = reconstruct_frame(raw)
        self.assertEqual(len(cohort), 296)
        self.assertEqual(sum(step["excluded_at_step"] for step in audit["exclusion_flow"]), 4)

    def test_source_inconsistencies_identifiers_and_nonfinite_values_fail_closed(self):
        for mutation, message in [
            (lambda frame: frame.__setitem__("_FRTLT1", 1), "consistency"),
            (lambda frame: frame.__setitem__("SEQNO", 1), "identifiers"),
            (lambda frame: frame.__setitem__("_FRUTSUM", np.inf), "Non-finite"),
        ]:
            raw = raw_fixture()
            mutation(raw)
            with self.assertRaisesRegex(ValueError, message):
                reconstruct_frame(raw)


if __name__ == "__main__":
    unittest.main()
