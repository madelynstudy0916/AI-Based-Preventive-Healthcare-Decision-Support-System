"""Read-only verification of genuine saved sources, cohort, splits and predictions."""
import hashlib
import json
import unittest
import zipfile

import numpy as np
import pandas as pd

from ml_experiments.cdc_lifestyle_comparison.evaluation import metrics, validate_cohort
from ml_experiments.cdc_lifestyle_comparison.reconstruction import BINARY, verify_target, verify_author_code
from ml_experiments.cdc_lifestyle_comparison.sources import RAW, PROCESSED, ROOT, RESULTS, VERSION, EXPECTED, sha256


class SavedResearchTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if not (PROCESSED / f"cohort-{VERSION}.csv").exists():
            raise unittest.SkipTest("Original survey and generated cohort are intentionally not committed.")
        cls.audit = json.loads((RESULTS / "reconstruction_audit.json").read_text())
        cls.results = json.loads((RESULTS / "lifestyle_evaluation.json").read_text())
        cls.cohort = pd.read_csv(PROCESSED / f"cohort-{VERSION}.csv")
        cls.manifest = pd.read_csv(PROCESSED / f"split-manifest-{VERSION}.csv")
        cls.predictions = pd.read_csv(PROCESSED / f"heldout-predictions-{VERSION}.csv")

    def test_original_release_is_readable_and_source_hashes_and_target_comparison_match(self):
        self.assertEqual(sha256(RAW / "LLCP2015XPT.zip"), EXPECTED["LLCP2015XPT.zip"])
        self.assertEqual(sha256(RAW / "LLCP2015.XPT"), self.audit["original_xpt_sha256"])
        with zipfile.ZipFile(RAW / "LLCP2015XPT.zip") as archive:
            members = [info for info in archive.infolist() if info.filename.strip().upper().endswith('.XPT')]
            self.assertEqual(len(members), 1)
            self.assertEqual(members[0].file_size, (RAW / "LLCP2015.XPT").stat().st_size)
        with pd.read_sas(RAW / "LLCP2015.XPT", format="xport", chunksize=3) as reader:
            self.assertEqual(reader.nobs, 441456)
            self.assertEqual(len(reader.columns), 330)
            self.assertTrue({"DIABETE3", "PA1MIN_", "_FRUTSUM", "_VEGESUM"}.issubset(reader.read().columns))
        three_path = RAW / "diabetes_012_health_indicators_BRFSS2015.csv"
        self.assertEqual(sha256(three_path), EXPECTED[three_path.name])
        comparison = verify_target(pd.read_csv(three_path), pd.read_csv(ROOT / "ml_experiments/cdc/data/raw/diabetes_binary_health_indicators_BRFSS2015.csv"))
        self.assertEqual(comparison["rows_compared"], 253680)
        self.assertEqual(comparison["label_mismatches"], 0)
        self.assertTrue(verify_author_code(RAW / "author_notebook_response.json")["verified"])

    def test_saved_matched_cohort_matches_raw_respondents_and_seven_predictors(self):
        validate_cohort(self.cohort)
        self.assertEqual(len(self.cohort), 295016)
        self.assertEqual(sha256(PROCESSED / f"cohort-{VERSION}.csv"), self.results["cohort_sha256"])
        raw = pd.read_csv(PROCESSED / "cdc_selected_raw.csv")
        raw.index = '2015:' + raw._STATE.astype('int64').astype(str) + ':' + raw.SEQNO.astype('int64').astype(str)
        source = raw.loc[self.cohort.respondent_id].reset_index(drop=True)
        np.testing.assert_array_equal(self.cohort.Diabetes_binary, source.DIABETE3.eq(1).astype(int))
        np.testing.assert_array_equal(self.cohort.HighBP, source._RFHYPE5.eq(2).astype(int))
        np.testing.assert_array_equal(self.cohort.HighChol, source.TOLDHI2.eq(1).astype(int))
        np.testing.assert_array_equal(self.cohort.Smoker, source.SMOKE100.eq(1).astype(int))
        np.testing.assert_array_equal(self.cohort.Sex, source.SEX.eq(1).astype(int))
        np.testing.assert_array_equal(self.cohort.GenHlth, source.GENHLTH)
        np.testing.assert_array_equal(self.cohort.Age, source._AGEG5YR)
        np.testing.assert_array_equal(self.cohort.BMI, (source._BMI5 / 100).round())
        self.assertEqual(self.audit["excluded_records"], 146440)
        self.assertTrue(all(count == 0 for count in self.audit["checks"].values()))

    def test_saved_partitions_keep_all_people_and_common_groups_disjoint(self):
        pd.testing.assert_series_equal(self.cohort.respondent_id, self.manifest.respondent_id)
        self.assertFalse(self.manifest.respondent_id.duplicated().any())
        self.assertEqual(set(self.manifest.partition), {"train", "validation", "test"})
        self.assertTrue(self.manifest.groupby("binary_feature_group").partition.nunique().eq(1).all())
        groups = pd.MultiIndex.from_frame(self.cohort[BINARY]).factorize(sort=False)[0]
        np.testing.assert_array_equal(groups, self.manifest.binary_feature_group)
        for name, partition in self.results["partitions"].items():
            selected = self.manifest.partition.eq(name)
            self.assertEqual(int(selected.sum()), partition["rows"])
            fingerprint = hashlib.sha256('\n'.join(self.manifest.loc[selected].respondent_id).encode()).hexdigest()
            self.assertEqual(fingerprint, partition["respondent_ids_sha256"])
        self.assertEqual(sha256(PROCESSED / f"split-manifest-{VERSION}.csv"), self.results["split_manifest_sha256"])

    def test_all_four_saved_test_metrics_recompute_from_genuine_paired_predictions(self):
        expected_keys = {f'{algorithm}_{representation}' for algorithm in ['logistic_regression', 'random_forest'] for representation in ['binary', 'detailed']}
        self.assertEqual(set(self.results["models"]), expected_keys)
        test = self.cohort.loc[self.manifest.partition.eq("test")].reset_index(drop=True)
        np.testing.assert_array_equal(test.respondent_id, self.predictions.respondent_id)
        np.testing.assert_array_equal(test.Diabetes_binary, self.predictions.Diabetes_binary)
        self.assertEqual(len(test), 45305)
        for key, model in self.results["models"].items():
            computed = metrics(test.Diabetes_binary.to_numpy(dtype=int), self.predictions[key].to_numpy(), model["threshold"])
            for metric, value in computed.items():
                if metric == "confusion_matrix":
                    self.assertEqual(value, model["metrics"]["test"][metric])
                else:
                    self.assertAlmostEqual(value, model["metrics"]["test"][metric], places=12)
            self.assertEqual(sum(model["chart_data"]["calibration"]["count"]), len(test))
        self.assertEqual(sha256(PROCESSED / f"heldout-predictions-{VERSION}.csv"), self.results["heldout_predictions_sha256"])


if __name__ == "__main__":
    unittest.main()
