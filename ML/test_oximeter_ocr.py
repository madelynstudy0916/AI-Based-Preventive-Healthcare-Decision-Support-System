"""Implementation tests; the four local product references are development cases."""

import importlib
import io
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch, Mock
import numpy as np
import cv2
from PIL import Image
from ML import oximeter_ocr as ocr
from ML import evaluate_oximeter_ocr as evaluation


def box(x, y, text, width=50, height=20, score=0.99):
    return (
        [[x, y], [x + width, y], [x + width, y + height], [x, y + height]],
        text,
        score,
    )


def image_bytes(fmt="PNG"):
    output = io.BytesIO()
    Image.new("RGB", (240, 240), "white").save(output, format=fmt)
    return output.getvalue()


class OximeterImplementationTest(unittest.TestCase):
    def test_label_aliases_do_not_rewrite_numeric_digits_or_accept_pi(self):
        for text in ["SpO2", "%SpO\u2082", "#SpOz", "Sp02%"]:
            self.assertEqual("oxygen_saturation", ocr._label(text))
        for text in ["PR", "PR bpm", "PRbpm"]:
            self.assertEqual("pulse_rate", ocr._label(text))
        self.assertEqual("perfusion_index", ocr._label("PI%"))
        self.assertIsNone(ocr._label("98"))
        self.assertIsNone(ocr._label("10.5"))
        self.assertIsNone(ocr._label("PULSE OXIMETER"))

    def test_missing_duplicate_or_low_score_labels_are_rejected(self):
        labels = [box(20, 20, "SpO2"), box(20, 130, "PR")]
        self.assertIsNotNone(ocr._anchors(labels))
        for detections in [
            labels[:1],
            labels + [labels[0]],
            [box(20, 20, "SpO2", score=0.2), labels[1]],
        ]:
            self.assertIsNone(ocr._anchors(detections))

    def test_label_geometry_supports_stacked_and_side_by_side_regions(self):
        rgb = np.zeros((400, 500, 3), dtype=np.uint8)
        stacked = {
            "pulse_rate": (20, 20, 80, 40),
            "oxygen_saturation": (20, 180, 80, 200),
        }
        regions = ocr._regions(rgb, stacked, [])
        self.assertLess(regions["pulse_rate"][1][3], regions["oxygen_saturation"][1][1])
        horizontal = {
            "oxygen_saturation": (20, 20, 80, 40),
            "pulse_rate": (250, 20, 310, 40),
        }
        regions = ocr._regions(rgb, horizontal, [])
        self.assertLess(regions["oxygen_saturation"][1][2], regions["pulse_rate"][1][2])

    def test_label_identity_not_magnitude_assigns_values_and_bounds_only_reject(self):
        self.assertEqual(
            {"oxygen_saturation": 92, "pulse_rate": 124},
            ocr._select(
                {"oxygen_saturation": {0: (92, 0.99)}, "pulse_rate": {0: (124, 0.98)}}
            ),
        )
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": 78},
            ocr._select(
                {"oxygen_saturation": {0: (101, 0.99)}, "pulse_rate": {0: (78, 0.98)}}
            ),
        )

    def test_label_baseline_prevents_180_degree_98_86_swap(self):
        self.assertEqual(
            {"oxygen_saturation": 98, "pulse_rate": 86},
            ocr._select(
                {
                    "oxygen_saturation": {0: (98, 0.99), 2: (86, 0.99)},
                    "pulse_rate": {0: (86, 0.99), 2: (98, 0.99)},
                }
            ),
        )

    def test_independent_numeric_panel_orientation_must_agree_for_both_fields(self):
        self.assertEqual(
            {"oxygen_saturation": 98, "pulse_rate": 75},
            ocr._select(
                {
                    "oxygen_saturation": {1: (86, 0.99), 3: (98, 0.99)},
                    "pulse_rate": {3: (75, 0.99)},
                }
            ),
        )
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": None},
            ocr._select(
                {"oxygen_saturation": {0: (8, 0.99)}, "pulse_rate": {3: (75, 0.99)}}
            ),
        )
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": None},
            ocr._select(
                {
                    "oxygen_saturation": {1: (86, 0.99), 3: (98, 0.99)},
                    "pulse_rate": {1: (57, 0.99), 3: (75, 0.99)},
                }
            ),
        )

    def test_partial_pr_remains_possible_without_inventing_oxygen(self):
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": 81},
            ocr._select({"pulse_rate": {0: (81, 0.99)}}),
        )

    def test_partial_aligned_pr_is_not_replaced_by_two_rotated_single_glyphs(self):
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": 81},
            ocr._select(
                {
                    "pulse_rate": {0: (81, 0.99), 3: (8, 0.99)},
                    "oxygen_saturation": {3: (8, 0.99)},
                }
            ),
        )
        self.assertEqual(
            {"oxygen_saturation": None, "pulse_rate": None},
            ocr._select({"pulse_rate": {2: (82, 0.99)}}),
        )

    def test_image_formats_are_decoded_but_empty_corrupt_gif_and_oversize_are_rejected(
        self,
    ):
        for fmt in ["JPEG", "PNG", "WEBP"]:
            self.assertEqual(
                (240, 240, 3), ocr._decode_oximeter_image(image_bytes(fmt))[2].shape
            )
        for content in [
            b"",
            b"bad",
            image_bytes("GIF"),
            b"x" * (ocr.MAX_IMAGE_BYTES + 1),
        ]:
            with self.assertRaises(ocr.UnreadableMonitorImage):
                ocr.read_oximeter_image(content)

    def test_blank_unlabelled_image_does_not_get_a_default_reading(self):
        reader = Mock()
        reader.readtext.return_value = []
        with patch.object(ocr, "_get_reader", return_value=reader), self.assertRaises(
            ocr.UnreadableMonitorImage
        ):
            ocr.read_oximeter_image(image_bytes())
        self.assertEqual(4, reader.readtext.call_count)

    def test_runtime_failure_has_no_fabricated_reading(self):
        with patch.object(
            ocr, "_get_reader", side_effect=ocr.OcrUnavailable("missing")
        ):
            with self.assertRaises(ocr.OcrUnavailable):
                ocr.read_oximeter_image(image_bytes())


class OximeterHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        sys.path.insert(0, str(Path(__file__).resolve().parent))
        cls.api = importlib.import_module("app")
        cls.endpoint = importlib.import_module("oximeter_api")

    def setUp(self):
        self.client = self.api.app.test_client()

    def post(self, content=b"fixture", path="/ocr/pulse-oximeter"):
        response = self.client.post(
            path, data={"image": (io.BytesIO(content), "upload.png")}
        )
        response.request.input_stream.close()
        return response

    def test_review_contract_for_complete_partial_and_compatibility_route(self):
        for path in ["/ocr/pulse-oximeter", "/ocr/oximeter"]:
            for result in [
                {"pulse_rate": 78, "oxygen_saturation": 97},
                {"pulse_rate": 124, "oxygen_saturation": None},
            ]:
                with patch.object(
                    self.endpoint, "read_oximeter_image", return_value=result
                ):
                    response = self.post(path=path)
                    self.assertEqual(200, response.status_code)
                    self.assertEqual(
                        {"success": True, "needs_review": True, **result}, response.json
                    )

    def test_invalid_uploads_and_runtime_failure(self):
        self.assertEqual(422, self.client.post("/ocr/pulse-oximeter").status_code)
        self.assertEqual(422, self.post(b"corrupt").status_code)
        self.assertEqual(413, self.post(b"x" * (ocr.MAX_IMAGE_BYTES + 1)).status_code)
        with patch.object(
            self.endpoint, "read_oximeter_image", side_effect=RuntimeError("private")
        ):
            response = self.post()
            self.assertEqual(503, response.status_code)
            self.assertNotIn("private", response.get_data(as_text=True))

    @unittest.skipUnless(
        os.getenv("OXIMETER_PHOTO_TESTS") == "1",
        "Opt in to supplied local product-reference acceptance tests.",
    )
    def test_actual_product_references_and_quarter_turns_through_flask(self):
        import csv

        manifest = Path(__file__).parent / "tests/oximeter/manifest.csv"
        receipts = []
        with manifest.open(newline="", encoding="utf-8") as source:
            cases = list(csv.DictReader(source))
        for case in cases:
            photo = manifest.parent / case["image"]
            self.assertTrue(photo.is_file(), str(photo))
            expected = {
                "success": True,
                "needs_review": True,
                "pulse_rate": int(case["pulse_rate"]),
                "oxygen_saturation": int(case["oxygen_saturation"]),
            }
            response = self.post(photo.read_bytes())
            receipts.append(
                {
                    "image": photo.name,
                    "status": response.status_code,
                    "response": response.json,
                    "expected": expected,
                }
            )
            with self.subTest(image=photo.name):
                self.assertEqual(200, response.status_code)
                self.assertEqual(expected, response.json)
            # These are transformed development cases, not unseen test photos.
            output = io.BytesIO()
            with Image.open(photo) as image:
                image.rotate(90, expand=True).save(output, format="PNG")
            with self.subTest(rotated=photo.name):
                self.assertEqual(expected, self.post(output.getvalue()).json)
        if os.getenv("OXIMETER_RESULTS_PATH"):
            Path(os.environ["OXIMETER_RESULTS_PATH"]).write_text(
                json.dumps(receipts, indent=2), encoding="utf-8"
            )


class OximeterEvaluationTest(unittest.TestCase):
    def test_evaluation_counts_wrong_accepted_missing_and_unavailable(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            manifest = root / "manifest.csv"
            manifest.write_text(
                "image,pulse_rate,oxygen_saturation\na.png,78,97\nb.png,124,92\nc.png,81,98\nd.png,80,96\n",
                encoding="utf-8",
            )
            for filename in ("a.png", "b.png", "c.png", "d.png"):
                (root / filename).write_bytes(b"pixels")
            with patch.object(
                evaluation,
                "read_oximeter_image",
                side_effect=[
                    {"pulse_rate": 78, "oxygen_saturation": 97},
                    {"pulse_rate": 123, "oxygen_saturation": None},
                    evaluation.UnreadableMonitorImage(),
                    evaluation.OcrUnavailable(),
                ],
            ):
                result = evaluation.evaluate(manifest)
            self.assertEqual(4, result["images"])
            self.assertEqual(1, result["complete_correct"])
            self.assertEqual(1, result["rejected"])
            self.assertEqual(1, result["unavailable"])
            self.assertEqual(
                {"correct": 1, "incorrect_accepted": 1, "missing": 2},
                result["fields"]["pulse_rate"],
            )
            self.assertEqual(
                {"correct": 1, "incorrect_accepted": 0, "missing": 3},
                result["fields"]["oxygen_saturation"],
            )


if __name__ == "__main__":
    unittest.main()
