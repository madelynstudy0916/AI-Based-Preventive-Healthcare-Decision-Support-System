import io
import os
from pathlib import Path
import unittest
from unittest.mock import MagicMock, patch

from PIL import Image, ImageDraw

from ML.blood_pressure_ocr import (
    MAX_IMAGE_BYTES,
    UnreadableMonitorImage,
    _debug,
    _consensus,
    _decode_image,
    _recognize_seven_segment_number_details,
    _recover_optional_pulse,
    map_detected_values,
    read_blood_pressure_image,
    recognize_seven_segment_digit,
    recognize_seven_segment_number,
)


def box(x, y, width=28, height=18):
    return [[x, y], [x + width, y], [x + width, y + height], [x, y + height]]


SEGMENT_MAP = {
    0: "ABCDEF",
    1: "BC",
    2: "ABDEG",
    3: "ABCDG",
    4: "BCFG",
    5: "ACDFG",
    6: "ACDEFG",
    7: "ABC",
    8: "ABCDEFG",
    9: "ABCDFG",
}


def render_number(value, *, noisy=False, missing_segment=None):
    digit_width, digit_height, gap = 48, 80, 16
    digits = [int(character) for character in str(value)]
    mask = [[0] * (len(digits) * digit_width + (len(digits) - 1) * gap) for _ in range(digit_height)]
    segment_rectangles = {
        "A": (9, 0, 39, 8),
        "B": (40, 5, 48, 37),
        "C": (40, 43, 48, 75),
        "D": (9, 72, 39, 80),
        "E": (1, 43, 8, 75),
        "F": (1, 5, 8, 37),
        "G": (9, 36, 39, 44),
    }
    for index, digit in enumerate(digits):
        active = set(SEGMENT_MAP[digit])
        if missing_segment is not None and index == 0:
            active.discard(missing_segment)
        offset = index * (digit_width + gap)
        for segment in active:
            x0, y0, x1, y1 = segment_rectangles[segment]
            for y in range(y0, y1):
                for x in range(x0, x1):
                    mask[y][offset + x] = 1
    if noisy:
        for x, y in ((0, 2), (3, 18), (52, 4), (101, 9), (mask[0].__len__() - 2, 70)):
            if 0 <= x < len(mask[0]):
                mask[y][x] = 1
    return mask


def render_display_image(values, *, omron_seven=True):
    """Create a grayscale LCD fixture that exercises decode through parsing."""
    image = Image.new("L", (720, 500), color=195)
    draw = ImageDraw.Draw(image)
    rectangles = {
        "A": (10, 0, 50, 9),
        "B": (50, 6, 59, 54),
        "C": (50, 66, 59, 114),
        "D": (10, 111, 50, 120),
        "E": (1, 66, 10, 114),
        "F": (1, 6, 10, 54),
        "G": (10, 55, 50, 65),
    }
    rows = {"systolic": (45, 122), "diastolic": (210, 122), "pulse": (355, 122)}
    number_x = {"systolic": 300, "diastolic": 350, "pulse": 300}
    patterns = {digit: set(segments) for digit, segments in SEGMENT_MAP.items()}
    for field, value in values.items():
        y, _height = rows[field]
        for position, character in enumerate(str(value)):
            active = set(patterns[int(character)])
            if int(character) == 7 and omron_seven:
                active.add("F")
            x = number_x[field] + position * 72
            for segment in active:
                x0, y0, x1, y1 = rectangles[segment]
                draw.rectangle((x + x0, y + y0, x + x1, y + y1), fill=35)
    output = io.BytesIO()
    image.save(output, format="PNG")
    return output.getvalue()


class BloodPressureOcrMappingTest(unittest.TestCase):
    def test_labelled_display_maps_sys_dia_and_pulse_by_nearby_labels(self):
        detections = [
            (box(10, 10), "SYS", 0.9),
            (box(80, 10), "121", 0.95),
            (box(10, 50), "DIA", 0.92),
            (box(80, 50), "78", 0.94),
            (box(10, 90), "PULSE", 0.89),
            (box(80, 90), "74", 0.93),
        ]

        self.assertEqual(
            {"systolic": 121, "diastolic": 78, "pulse": 74},
            map_detected_values(detections),
        )

    def test_two_labelled_pressure_values_are_valid_when_pulse_is_not_visible(self):
        detections = [
            (box(10, 10), "SYS", 0.9),
            (box(80, 10), "132", 0.9),
            (box(10, 50), "DIA", 0.9),
            (box(80, 50), "82", 0.9),
        ]

        self.assertEqual(
            {"systolic": 132, "diastolic": 82, "pulse": None},
            map_detected_values(detections),
        )

    def test_unlabelled_fallback_requires_three_separate_vertical_rows(self):
        detections = [
            (box(100, 10, 50, 28), "121", 0.9),
            (box(102, 60, 42, 28), "78", 0.9),
            (box(105, 110, 42, 28), "74", 0.9),
        ]

        self.assertEqual(
            {"systolic": 121, "diastolic": 78, "pulse": 74},
            map_detected_values(detections),
        )

    def test_ambiguous_or_malformed_number_layout_is_unreadable(self):
        same_row = [
            (box(10, 10), "121", 0.9),
            (box(80, 11), "78", 0.9),
            (box(140, 12), "74", 0.9),
        ]
        malformed = [
            (box(10, 10), "SYS", 0.9),
            (box(80, 10), "12A", 0.9),
            (box(10, 50), "DIA", 0.9),
            (box(80, 50), "78", 0.9),
        ]
        missing_systolic_value = [
            (box(10, 10), "SYS", 0.9),
            (box(10, 50), "DIA", 0.9),
            (box(80, 50), "78", 0.9),
            (box(10, 90), "PULSE", 0.9),
            (box(80, 90), "74", 0.9),
        ]

        self.assertIsNone(map_detected_values(same_row))
        self.assertIsNone(map_detected_values(malformed))
        self.assertIsNone(map_detected_values(missing_systolic_value))

    def test_conflicting_duplicate_label_values_are_unreadable(self):
        detections = [
            (box(10, 10), "SYS121", 0.9),
            (box(10, 50), "SYS122", 0.9),
            (box(10, 90), "DIA78", 0.9),
        ]

        self.assertIsNone(map_detected_values(detections))

    def test_reader_returns_review_candidates_for_a_successful_fixture(self):
        detections = [
            (box(10, 10), "SYS", 0.9),
            (box(80, 10), "121", 0.95),
            (box(10, 50), "DIA", 0.92),
            (box(80, 50), "78", 0.94),
            (box(10, 90), "PULSE", 0.89),
            (box(80, 90), "74", 0.93),
        ]

        class FakeReader:
            def readtext(self, *_args, **_kwargs):
                return detections

        with patch("ML.blood_pressure_ocr._decode_image", return_value=(None, None, None, object(), object())):
            with patch("ML.blood_pressure_ocr._get_reader", return_value=FakeReader()):
                with patch("ML.blood_pressure_ocr._select_measurement_rois", return_value={}):
                    self.assertEqual(
                        {"systolic": 121, "diastolic": 78, "pulse": 74},
                        read_blood_pressure_image(b"synthetic fixture bytes"),
                    )

    def test_reader_rejects_empty_oversized_and_unreadable_inputs(self):
        with self.assertRaises(UnreadableMonitorImage):
            read_blood_pressure_image(b"")
        with self.assertRaises(UnreadableMonitorImage):
            read_blood_pressure_image(b"x" * (MAX_IMAGE_BYTES + 1))

        malformed = [(box(10, 10), "SYS", 0.9), (box(80, 10), "12A", 0.9)]

        class FakeReader:
            def readtext(self, *_args, **_kwargs):
                return malformed

        with patch("ML.blood_pressure_ocr._decode_image", return_value=(None, None, None, object(), object())):
            with patch("ML.blood_pressure_ocr._get_reader", return_value=FakeReader()):
                with patch("ML.blood_pressure_ocr._select_measurement_rois", return_value={}):
                    with self.assertRaises(UnreadableMonitorImage):
                        read_blood_pressure_image(b"synthetic fixture bytes")

    def test_uncertain_pulse_is_returned_as_null_without_inventing_a_value(self):
        class FakeReader:
            def readtext(self, *_args, **_kwargs):
                return []

        fake_cv2 = MagicMock()
        fake_cv2.adaptiveThreshold.return_value = object()
        fake_gray = object()
        fake_roi = MagicMock()
        fake_roi.shape = (60, 100)
        seven_segment_votes = [122, 122, 122, 97, 97, 97, None, None, None]

        with patch(
            "ML.blood_pressure_ocr._decode_image",
            return_value=(fake_cv2, None, None, fake_gray, fake_gray),
        ), patch("ML.blood_pressure_ocr._get_reader", return_value=FakeReader()), patch(
            "ML.blood_pressure_ocr._select_measurement_rois",
            return_value={"systolic": fake_roi, "diastolic": fake_roi, "pulse": fake_roi},
        ), patch(
            "ML.blood_pressure_ocr._threshold_variants",
            return_value=[fake_roi, fake_roi, fake_roi],
        ), patch(
            "ML.blood_pressure_ocr._recognize_seven_segment_number_details",
            side_effect=[(vote, ["BC"]) for vote in seven_segment_votes],
        ):
            self.assertEqual(
                {"systolic": 122, "diastolic": 97, "pulse": None},
                read_blood_pressure_image(b"synthetic fixture bytes"),
            )


class SevenSegmentRecognizerTest(unittest.TestCase):
    def test_conflicting_threshold_votes_are_rejected_even_with_a_majority(self):
        self.assertIsNone(_consensus([120, 120, 128]))
        self.assertEqual(120, _consensus([120, None, 120]))

    def test_invalid_optional_pulse_does_not_discard_a_complete_pressure_reading(self):
        with patch('ML.blood_pressure_ocr._decode_image', return_value=(None, None, None, object(), object())), patch(
            'ML.blood_pressure_ocr._select_measurement_rois', return_value={},
        ), patch('ML.blood_pressure_ocr._recognize_display_rois_with_opencv', return_value=(
            {'systolic': 122, 'diastolic': 97, 'pulse': 700}, {},
        )), patch.dict(os.environ, {'BP_OCR_DEBUG': '0'}):
            self.assertEqual({'systolic': 122, 'diastolic': 97, 'pulse': None}, read_blood_pressure_image(b'fixture'))

    def test_three_digit_diastolic_is_not_truncated_to_two_digits(self):
        mask = render_number(197)
        self.assertEqual(197, recognize_seven_segment_number(mask))
        self.assertIsNone(_recognize_seven_segment_number_details(mask, expected_digit_count=2)[0])

    def test_exif_orientation_is_applied_before_field_mapping(self):
        image = Image.new('RGB', (100, 200), 'white')
        exif = image.getexif()
        exif[274] = 6
        encoded = io.BytesIO()
        image.save(encoded, format='JPEG', exif=exif)
        self.assertEqual((100, 200), _decode_image(encoded.getvalue())[2].shape[:2])

    def test_corrupt_and_unsupported_image_bytes_are_rejected(self):
        with self.assertRaises(UnreadableMonitorImage):
            read_blood_pressure_image(b'not an image')
        image = io.BytesIO()
        Image.new('RGB', (50, 50)).save(image, format='GIF')
        with self.assertRaises(UnreadableMonitorImage):
            read_blood_pressure_image(image.getvalue())

    def test_blank_missing_and_horizontal_readings_are_rejected(self):
        with patch('ML.blood_pressure_ocr._get_reader', return_value=None):
            fixtures = [render_display_image({'systolic': 122})]
            blank = io.BytesIO()
            Image.new('RGB', (500, 500), 'white').save(blank, format='PNG')
            fixtures.append(blank.getvalue())
            rotated = Image.open(io.BytesIO(render_display_image({'systolic': 122, 'diastolic': 97, 'pulse': 70}))).rotate(90, expand=True)
            encoded = io.BytesIO()
            rotated.save(encoded, format='PNG')
            fixtures.append(encoded.getvalue())
            for image_bytes in fixtures:
                with self.subTest(size=len(image_bytes)), self.assertRaises(UnreadableMonitorImage):
                    read_blood_pressure_image(image_bytes)

    def test_available_real_development_photos_are_read_without_easyocr_or_mocked_values(self):
        directory = Path(__file__).parent / 'data/bp-monitor-seven-segment/readings/dev'
        if not directory.is_dir():
            self.skipTest('Optional downloaded photos are not versioned.')
        verified = {'reading_002.jpg': (129, 75), 'reading_007.jpg': (120, 73), 'reading_023.jpg': (137, 74)}
        with patch('ML.blood_pressure_ocr._get_reader', return_value=None):
            for filename, expected in verified.items():
                with self.subTest(photo=filename):
                    actual = read_blood_pressure_image((directory / filename).read_bytes())
                    self.assertEqual(expected, (actual['systolic'], actual['diastolic']))

    def test_debug_output_is_opt_in_for_local_development_only(self):
        with patch.dict(os.environ, {"APP_ENV": "production", "BP_OCR_DEBUG": "1"}), self.assertNoLogs(
            "blood_pressure_ocr", level="DEBUG",
        ):
            _debug("private raw OCR value=%s", "122")

        with patch.dict(os.environ, {"APP_ENV": "local", "BP_OCR_DEBUG": "1"}), self.assertLogs(
            "blood_pressure_ocr", level="DEBUG",
        ) as captured:
            _debug("raw OCR value=%s", "122")
        self.assertIn("122", captured.output[0])

    def test_basic_digits_and_multiple_ones(self):
        for digit in (1, 7, 0, 8):
            with self.subTest(digit=digit):
                self.assertEqual(digit, recognize_seven_segment_number(render_number(digit)))
        self.assertEqual(111, recognize_seven_segment_number(render_number(111)))

    def test_canonical_and_omron_seven_are_explicit_supported_patterns(self):
        canonical = {segment: (0.9 if segment in "ABC" else 0.05) for segment in "ABCDEFG"}
        omron_style = {segment: (0.9 if segment in "ABCF" else 0.05) for segment in "ABCDEFG"}
        unsupported = {segment: (0.9 if segment in "ABF" else 0.05) for segment in "ABCDEFG"}
        self.assertEqual(7, recognize_seven_segment_digit(canonical))
        self.assertEqual(7, recognize_seven_segment_digit(omron_style))
        self.assertIsNone(recognize_seven_segment_digit(unsupported))

    def test_required_digit_templates_are_read_from_segments(self):
        for digit in (1, 2, 3, 5, 9):
            with self.subTest(digit=digit):
                self.assertEqual(digit, recognize_seven_segment_number(render_number(digit)))

    def test_synthetic_omron_layout_values(self):
        for values in ((122, 97, 135), (145, 97, 70)):
            with self.subTest(values=values):
                recognized = tuple(recognize_seven_segment_number(render_number(value)) for value in values)
                self.assertEqual(values, recognized)

    def test_full_image_recognition_reads_both_regression_fixtures_without_mocking_values(self):
        fixtures = (
            ((122, 97, 135), {"systolic": 122, "diastolic": 97, "pulse": 135}),
            ((145, 97, 70), {"systolic": 145, "diastolic": 97, "pulse": 70}),
        )
        with patch("ML.blood_pressure_ocr._get_reader", return_value=None):
            for values, expected in fixtures:
                with self.subTest(values=values):
                    image_bytes = render_display_image(dict(zip(("systolic", "diastolic", "pulse"), values)))
                    self.assertEqual(expected, read_blood_pressure_image(image_bytes))

    def test_three_digit_pulse_and_noisy_threshold(self):
        self.assertEqual(135, recognize_seven_segment_number(render_number(135)))
        self.assertEqual(708, recognize_seven_segment_number(render_number(708, noisy=True)))

    def test_incomplete_or_ambiguous_digit_is_not_guessed(self):
        self.assertIsNone(recognize_seven_segment_number(render_number(8, missing_segment="A")))
        self.assertIsNone(recognize_seven_segment_digit({segment: 0.30 for segment in "ABCDEFG"}))


class OptionalPulseFallbackTest(unittest.TestCase):
    def setUp(self):
        # Small crops exercise both native and enlarged reader variants.
        image = Image.new('RGB', (160, 160), 'white')
        encoded = io.BytesIO()
        image.save(encoded, format='PNG')
        self.cv, _np, self.rgb, self.enhanced, _threshold = _decode_image(encoded.getvalue())

    def recover(self, votes, *, segments=(), confidence=0.95, multiple=False):
        reader = MagicMock()
        iterator = iter(votes)

        def readtext(roi, **_kwargs):
            value = next(iterator)
            if value is None:
                return []
            height, width = roi.shape[:2]
            detections = [(box(width * 0.65, height * 0.10, width * 0.3, height * 0.75), str(value), confidence)]
            return detections * 2 if multiple else detections

        reader.readtext.side_effect = readtext
        with patch('ML.blood_pressure_ocr._get_reader', return_value=reader):
            return _recover_optional_pulse(self.cv, self.rgb, self.enhanced, list(segments))

    def test_two_or_more_consistent_confident_results_recover_optional_pulse(self):
        self.assertEqual(96, self.recover([None, 96, 96, 96]))

    def test_conflicting_scales_are_rejected_without_majority_voting(self):
        self.assertIsNone(self.recover([94, 94, 4, 4]))
        self.assertIsNone(self.recover([96, 96, 96, 98]))

    def test_segment_disagreement_is_not_overridden_by_the_fallback(self):
        self.assertIsNone(self.recover([96] * 4, segments=[96, 98]))
        self.assertIsNone(self.recover([96] * 4, segments=[98]))
        self.assertEqual(96, self.recover([96] * 4, segments=[96]))

    def test_weak_single_missing_or_malformed_pulse_stays_null(self):
        for votes in ([None] * 4, [96, None, None, None], ['96x'] * 4, [0] * 4, [999] * 4):
            with self.subTest(votes=votes):
                self.assertIsNone(self.recover(votes))
        self.assertIsNone(self.recover([96] * 4, confidence=0.49))

    def test_multiple_numeric_groups_are_not_joined_or_guessed(self):
        self.assertIsNone(self.recover([96] * 4, multiple=True))

    def test_reader_failure_keeps_optional_pulse_null(self):
        with patch('ML.blood_pressure_ocr._get_reader', side_effect=RuntimeError('reader failed')):
            self.assertIsNone(_recover_optional_pulse(self.cv, self.rgb, self.enhanced, []))

    def test_recovery_preserves_the_already_accepted_pressure_values(self):
        accepted = {'systolic': 118, 'diastolic': 78, 'pulse': None}
        with patch('ML.blood_pressure_ocr.read_specialized_display', return_value=None), patch(
            'ML.blood_pressure_ocr._read_stacked_display', return_value=dict(accepted)), patch(
            'ML.blood_pressure_ocr._recover_optional_pulse', return_value=70,
        ):
            self.assertEqual({'systolic': 118, 'diastolic': 78, 'pulse': 70}, read_blood_pressure_image(
                render_display_image({'systolic': 118, 'diastolic': 78, 'pulse': 70}),
            ))


if __name__ == "__main__":
    unittest.main()
