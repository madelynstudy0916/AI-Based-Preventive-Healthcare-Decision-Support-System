"""OCR support for a limited Omron M3 Comfort-style upper-arm monitor layout.

A local specialised LCD/digit reader is corroborated by the existing strict
segment readers. EasyOCR remains a fallback; uncertain Pulse stays optional.
"""

from __future__ import annotations

import io
import json
import logging
import os
import re
import threading
from collections import Counter
from itertools import product
from pathlib import Path
from typing import Any

try:
    from .bp_display_reader import read_specialized_display
except ImportError:
    from bp_display_reader import read_specialized_display

MAX_IMAGE_BYTES = 2 * 1024 * 1024
MAX_IMAGE_PIXELS = 24_000_000
SUPPORTED_IMAGE_FORMATS = {"JPEG", "PNG", "WEBP"}
MIN_OCR_CONFIDENCE = 0.20
UNREADABLE_MESSAGE = "We couldn't clearly read the monitor display. Try another photo or enter the values manually."


class UnreadableMonitorImage(ValueError):
    """The image or extracted display values cannot be used safely."""


class OcrUnavailable(RuntimeError):
    """The optional OCR runtime or pretrained reader is unavailable."""


_reader: Any = None
_reader_lock = threading.Lock()
_logger = logging.getLogger("blood_pressure_ocr")


def _debug_enabled() -> bool:
    return (
        os.environ.get("APP_ENV", "").lower() in {"local", "development"}
        and os.environ.get("BP_OCR_DEBUG") == "1"
    )


def _debug(message: str, *args: Any) -> None:
    if _debug_enabled():
        if not _logger.handlers:
            _logger.addHandler(logging.StreamHandler())
        _logger.setLevel(logging.DEBUG)
        _logger.debug("BP OCR DEBUG | " + message, *args)


def _write_debug_image(cv2: Any, name: str, image: Any) -> None:
    if not _debug_enabled():
        return
    try:
        output_dir = Path(__file__).resolve().parent / "debug"
        output_dir.mkdir(parents=True, exist_ok=True)
        cv2.imwrite(str(output_dir / name), image)
    except Exception as error:
        _debug("Could not write debug image %s: %s", name, error)


def _box_geometry(box: Any) -> tuple[float, float, float]:
    points = [(float(point[0]), float(point[1])) for point in box]
    x_values = [point[0] for point in points]
    y_values = [point[1] for point in points]
    return (
        (min(x_values) + max(x_values)) / 2,
        (min(y_values) + max(y_values)) / 2,
        max(1.0, max(y_values) - min(y_values)),
    )


def _label_from_text(text: str) -> str | None:
    normalized = re.sub(r"[^A-Z]", "", text.upper())
    if "SYSTOLIC" in normalized or normalized == "SYS":
        return "systolic"
    if "DIASTOLIC" in normalized or normalized == "DIA":
        return "diastolic"
    if "PULSE" in normalized or normalized in {"PUL", "PULS"}:
        return "pulse"
    return None


def _inline_labeled_value(text: str) -> tuple[str, int] | None:
    normalized = re.sub(r"[^A-Z0-9]", "", text.upper())
    for aliases, field in (
        (("SYSTOLIC", "SYS"), "systolic"),
        (("DIASTOLIC", "DIA"), "diastolic"),
        (("PULSE", "PULS", "PUL"), "pulse"),
    ):
        for alias in aliases:
            match = re.fullmatch(rf"{alias}(\d{{1,3}})", normalized)
            if match:
                return field, int(match.group(1))
    return None


def _numeric_value(text: str) -> int | None:
    normalized = text.strip().upper().replace("O", "0")
    match = re.fullmatch(r"[\s:|()[\].-]*(\d{1,3})[\s:|()[\].-]*", normalized)
    return int(match.group(1)) if match else None


def map_detected_values(
    results: list[tuple[Any, str, float]],
    *,
    allow_unlabelled_rows: bool = True,
) -> dict[str, int | None] | None:
    """Map EasyOCR detections to fields; return None for ambiguous layouts.

    Confidence is used only to filter weak OCR boxes. It is never included in
    the return value or presented as a measurement or medical confidence.
    """
    labels: list[tuple[str, float, float, float]] = []
    numbers: list[tuple[int, float, float, float]] = []
    fields: dict[str, int] = {}

    for result in results:
        if not isinstance(result, (tuple, list)) or len(result) < 3:
            continue
        box, text, confidence = result[0], str(result[1]), result[2]
        try:
            score = float(confidence)
            center_x, center_y, height = _box_geometry(box)
        except (TypeError, ValueError, IndexError, OverflowError):
            continue
        if score < MIN_OCR_CONFIDENCE:
            continue

        inline = _inline_labeled_value(text)
        if inline:
            field, value = inline
            if field in fields and fields[field] != value:
                return None
            fields[field] = value
            continue

        label = _label_from_text(text)
        if label:
            labels.append((label, center_x, center_y, height))
            continue

        value = _numeric_value(text)
        if value is not None:
            numbers.append((value, center_x, center_y, height))

    used_numbers: set[int] = set()
    if labels:
        for field, label_x, label_y, label_height in labels:
            candidates = [
                (index, number)
                for index, number in enumerate(numbers)
                if index not in used_numbers
                and abs(number[2] - label_y) <= max(30.0, label_height * 1.5, number[3] * 1.5)
            ]
            if not candidates:
                continue
            index, (value, number_x, number_y, _) = min(
                candidates,
                key=lambda item: (
                    abs(item[1][1] - label_x) + abs(item[1][2] - label_y) * 1.25
                ),
            )
            if field in fields and fields[field] != value:
                return None
            fields[field] = value
            used_numbers.add(index)
    elif allow_unlabelled_rows and not fields and len(numbers) == 3:
        ordered = sorted(numbers, key=lambda item: item[2])
        heights = sorted(item[3] for item in ordered)
        row_gap = max(12.0, heights[1] * 0.45)
        if any(ordered[index + 1][2] - ordered[index][2] < row_gap for index in range(2)):
            return None
        fields = {
            "systolic": ordered[0][0],
            "diastolic": ordered[1][0],
            "pulse": ordered[2][0],
        }

    systolic = fields.get("systolic")
    diastolic = fields.get("diastolic")
    pulse = fields.get("pulse")
    if systolic is None or diastolic is None:
        return None
    if any(value < 0 or value > 999 for value in (systolic, diastolic)):
        return None
    if pulse is not None and not 0 <= pulse <= 999:
        return None

    return {"systolic": systolic, "diastolic": diastolic, "pulse": pulse}


SEGMENTS = ("A", "B", "C", "D", "E", "F", "G")
SEGMENT_DIGITS = {
    frozenset("ABCDEF"): 0,
    frozenset("BC"): 1,
    frozenset("ABDEG"): 2,
    frozenset("ABCDG"): 3,
    frozenset("BCFG"): 4,
    frozenset("ACDFG"): 5,
    frozenset("ACDEFG"): 6,
    # Canonical and explicitly observed Omron M3 Comfort forms of 7.
    frozenset("ABC"): 7,
    frozenset("ABCF"): 7,
    frozenset("ABCDEFG"): 8,
    frozenset("ABCDFG"): 9,
}

# Relative bands for the common Omron M3 Comfort result layout. The MVP assumes
# the uploaded image is tightly framed around the display; it does not yet
# detect a screen rectangle inside a full-device photograph. These are
# proportions, not photograph-specific pixel values. The right edge excludes
# the vertical reference scale and the top band excludes the date/time line.
# Keep this layout isolated so another monitor can be added without changing
# the recognizer.
DISPLAY_LAYOUTS = {
    "omron_m3_comfort": {
        # Include the left 1s in tightly cropped LCD photos. Narrow labels are
        # excluded later by the digit geometry filters.
        "x": (0.05, 0.92),
        "row_x": {
            "systolic": (0.05, 0.82),
            "diastolic": (0.05, 0.82),
            "pulse": (0.05, 0.92),
        },
        "rows": {
            "systolic": (0.04, 0.38),
            "diastolic": (0.38, 0.69),
            "pulse": (0.68, 0.95),
        },
    },
}


def recognize_seven_segment_digit(segment_scores: dict[str, float]) -> int | None:
    """Return an exact template match; uncertain or incomplete patterns are rejected.

    Each score is foreground occupancy (0..1) in an expected segment zone. A
    small dead band around the threshold prevents noisy pixels from inventing
    an on/off segment.
    """
    if any(segment not in segment_scores for segment in SEGMENTS):
        return None

    active = set()
    uncertain = []
    for segment in SEGMENTS:
        score = segment_scores[segment]
        if 0.20 <= score <= 0.30:
            uncertain.append(segment)
        elif score > 0.30:
            active.add(segment)

    # Omron 7 has two supported forms differing only at F. An uncertain F
    # need not reject a 7 when *every* possible pattern still means 7. Never
    # choose a best-fit digit or invent a missing segment.
    possibilities = {
        SEGMENT_DIGITS.get(frozenset(active | {
            segment for segment, enabled in zip(uncertain, flags) if enabled
        }))
        for flags in product((False, True), repeat=len(uncertain))
    }
    return possibilities.pop() if len(possibilities) == 1 else None


def _segment_occupancy(mask: Any, bounds: tuple[float, float, float, float]) -> float:
    height = len(mask)
    width = len(mask[0]) if height else 0
    x0, y0, x1, y1 = bounds
    left = max(0, min(width, int(width * x0)))
    right = max(left + 1, min(width, int(width * x1 + 0.999)))
    top = max(0, min(height, int(height * y0)))
    bottom = max(top + 1, min(height, int(height * y1 + 0.999)))
    values = [1 if mask[y][x] else 0 for y in range(top, bottom) for x in range(left, right)]
    return sum(values) / len(values) if values else 0.0


def _recognize_digit_mask(mask: Any) -> int | None:
    return _recognize_digit_mask_with_pattern(mask)[0]


def _recognize_digit_mask_with_pattern(mask: Any) -> tuple[int | None, str]:
    segment_zones = {
        "A": (0.22, 0.02, 0.78, 0.22),
        "F": (0.02, 0.12, 0.32, 0.44),
        "B": (0.68, 0.12, 0.98, 0.44),
        "G": (0.22, 0.40, 0.78, 0.60),
        "E": (0.02, 0.56, 0.32, 0.88),
        "C": (0.68, 0.56, 0.98, 0.88),
        "D": (0.22, 0.78, 0.78, 0.99),
    }
    height = len(mask)
    width = len(mask[0]) if height else 0
    # Only 1 needs an inferred cell width. Padding every other glyph moves its
    # bars into the wrong probe zones on narrow photographed LCD fonts.
    target_width = round(height * 0.60) if width < height * 0.35 else width
    if target_width > width:
        # A seven-segment 1 consists of the right-hand bars only; preserve its
        # right alignment when adding horizontal analysis padding.
        right_aligned_one = width < height * 0.35
        left_pad = target_width - width if right_aligned_one else (target_width - width) // 2
        right_pad = target_width - width - left_pad
        mask = [([0] * left_pad) + list(row) + ([0] * right_pad) for row in mask]
    scores = {segment: _segment_occupancy(mask, zone) for segment, zone in segment_zones.items()}
    digit = recognize_seven_segment_digit(scores)
    active = [segment for segment in SEGMENTS if scores[segment] > 0.30]
    pattern = "".join(active) or "EMPTY"
    return digit, pattern if digit is not None else "AMBIGUOUS"


def _recognize_seven_segment_number_details(
    binary_mask: Any,
    *,
    expected_digit_count: int | None = None,
    max_component_start_ratio: float = 1.0,
) -> tuple[int | None, list[str]]:
    """Read a 1-3 digit foreground mask using horizontal projection segmentation.

    This intentionally uses only local geometry and seven-segment templates;
    it does not infer a missing digit. `binary_mask` may be a NumPy array or a
    nested sequence of zero/non-zero pixels.
    """
    try:
        height = len(binary_mask)
        width = len(binary_mask[0]) if height else 0
    except (TypeError, IndexError):
        return None, []
    if height < 8 or width < 4:
        return None, []

    column_counts = [sum(1 for y in range(height) if binary_mask[y][x]) for x in range(width)]
    active_floor = max(1, round(height * 0.012))
    active_columns = [count >= active_floor for count in column_counts]

    # Join tiny gaps caused by reflection or a broken horizontal LCD segment,
    # while keeping the much wider spaces between adjacent digits.
    # Slanted LCD 1s can render as two narrow, horizontally separated bars.
    # Bridge that within-digit gap while retaining the larger inter-digit gap.
    max_gap = max(1, round(height * 0.07))
    index = 0
    while index < width:
        if active_columns[index]:
            index += 1
            continue
        gap_start = index
        while index < width and not active_columns[index]:
            index += 1
        if gap_start > 0 and index < width and index - gap_start <= max_gap:
            active_columns[gap_start:index] = [True] * (index - gap_start)

    runs: list[tuple[int, int]] = []
    index = 0
    while index < width:
        if not active_columns[index]:
            index += 1
            continue
        start = index
        while index < width and active_columns[index]:
            index += 1
        runs.append((start, index))

    merged_runs: list[tuple[int, int]] = []
    for start, end in runs:
        if start >= width * max_component_start_ratio:
            # The right LCD frame/reference bar can resemble a final 1.
            continue
        if merged_runs and start - merged_runs[-1][1] <= max_gap:
            merged_runs[-1] = (merged_runs[-1][0], end)
        else:
            merged_runs.append((start, end))
    runs = merged_runs

    detected: list[tuple[int, int | None, str]] = []
    for start, end in runs:
        points = [
            (x, y)
            for x in range(start, end)
            for y in range(height)
            if binary_mask[y][x]
        ]
        if not points:
            continue
        top = min(point[1] for point in points)
        bottom = max(point[1] for point in points) + 1
        digit_height = bottom - top
        digit_width = end - start
        if (
            top <= height * 0.05
            and bottom >= height * 0.95
            and digit_width < height * 0.20
        ):
            # The LCD's left frame edge can cross the whole row and resemble 1.
            continue
        if digit_height < height * 0.50 or not height * 0.04 <= digit_width <= height * 0.90:
            continue
        crop = [
            [1 if binary_mask[y][x] else 0 for x in range(start, end)]
            for y in range(top, bottom)
        ]
        digit, pattern = _recognize_digit_mask_with_pattern(crop)
        detected.append((start, digit, pattern))

    if expected_digit_count is not None:
        if len(detected) != expected_digit_count:
            return None, [pattern for _start, _digit, pattern in detected]
    elif not 1 <= len(detected) <= 3:
        return None, [pattern for _start, _digit, pattern in detected]
    if any(digit is None for _start, digit, _pattern in detected):
        return None, [pattern for _start, _digit, pattern in detected]
    digits = [digit for _start, digit, _pattern in detected]
    patterns = [pattern for _start, _digit, pattern in detected]
    return int("".join(str(digit) for digit in digits)), patterns


def recognize_seven_segment_number(binary_mask: Any) -> int | None:
    """Read a 1-3 digit mask only when each component matches a known pattern."""
    return _recognize_seven_segment_number_details(binary_mask)[0]


def _get_reader() -> Any:
    global _reader
    if _reader is None:
        try:
            import easyocr
        except ImportError as error:
            _debug("EasyOCR reader unavailable: %s", error)
            raise OcrUnavailable("EasyOCR is not installed.") from error
        with _reader_lock:
            if _reader is None:
                try:
                    _reader = easyocr.Reader(["en"], gpu=False, verbose=False)
                except Exception as error:  # model download/runtime errors are service failures
                    _debug("EasyOCR reader initialization failed: %s", error)
                    raise OcrUnavailable("The pretrained OCR reader could not be started.") from error
    return _reader


def _decode_image(image_bytes: bytes) -> tuple[Any, Any, Any, Any, Any]:
    try:
        import cv2
        import numpy as np
        from PIL import Image, ImageOps, UnidentifiedImageError
    except ImportError as error:
        _debug("image decoder unavailable: %s", error)
        raise OcrUnavailable("OCR image dependencies are not installed.") from error

    try:
        with Image.open(io.BytesIO(image_bytes)) as image:
            if image.format not in SUPPORTED_IMAGE_FORMATS:
                _debug("image rejected: unsupported format=%s", image.format)
                raise UnreadableMonitorImage("Unsupported image format.")
            width, height = image.size
            if width <= 0 or height <= 0 or width * height > MAX_IMAGE_PIXELS:
                _debug("image rejected: unsupported dimensions=%sx%s", width, height)
                raise UnreadableMonitorImage("Image dimensions are not supported.")
            image.load()
            rgb = np.asarray(ImageOps.exif_transpose(image).convert("RGB"))
    except UnreadableMonitorImage:
        raise
    except (ImportError, OSError, UnidentifiedImageError, Image.DecompressionBombError) as error:
        _debug("image rejected during decode: %s", error)
        raise UnreadableMonitorImage("Image is invalid or corrupted.") from error

    longest_side = max(rgb.shape[:2])
    if longest_side > 1800:
        scale = 1800 / longest_side
        rgb = cv2.resize(rgb, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    grayscale = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY)
    enhanced = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8)).apply(grayscale)
    thresholded = cv2.adaptiveThreshold(
        enhanced,
        255,
        cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
        cv2.THRESH_BINARY,
        31,
        5,
    )
    _debug("input image size=%sx%s; resized working size=%sx%s", width, height, rgb.shape[1], rgb.shape[0])
    _write_debug_image(cv2, "lcd_roi.png", rgb)
    return cv2, np, rgb, enhanced, thresholded


def _select_measurement_rois(gray_image: Any) -> dict[str, Any]:
    height, width = gray_image.shape[:2]
    layout = DISPLAY_LAYOUTS["omron_m3_comfort"]
    regions = {}
    for field, (top, bottom) in layout["rows"].items():
        x_left, x_right = layout.get("row_x", {}).get(field, layout["x"])
        x0 = max(0, min(width - 1, round(width * x_left)))
        x1 = max(x0 + 1, min(width, round(width * x_right)))
        y0 = max(0, min(height - 1, round(height * top)))
        y1 = max(y0 + 1, min(height, round(height * bottom)))
        regions[field] = gray_image[y0:y1, x0:x1]
    _debug(
        "Omron M3 Comfort relative measurement ROIs=%s",
        {field: f"{roi.shape[1]}x{roi.shape[0]}" for field, roi in regions.items()},
    )
    return regions


def _roi_ocr_number(detections: list[tuple[Any, str, float]]) -> int | None:
    values = []
    for detection in detections:
        if not isinstance(detection, (tuple, list)) or len(detection) < 3:
            continue
        try:
            if float(detection[2]) < MIN_OCR_CONFIDENCE:
                continue
        except (TypeError, ValueError, OverflowError):
            continue
        value = _numeric_value(str(detection[1]))
        if value is not None:
            values.append(value)
    return values[0] if len(values) == 1 else None


def _consensus(values: list[int | None]) -> int | None:
    counts = Counter(value for value in values if value is not None)
    if not counts:
        return None
    winner, count = counts.most_common(1)[0]
    return winner if count >= 2 and len(counts) == 1 else None


def _read_stacked_display(
    cv2: Any, np: Any, rgb: Any, *, pulse_candidates: list[int | None] | None = None,
) -> dict[str, int | None] | None:
    """Find three numeric rows in a tightly framed upright LCD photograph.

    This is deliberately limited to a right-aligned, stacked SYS/DIA/PULSE
    layout. No values are inferred when rows, digits or preprocessing disagree.
    It does not locate the LCD in a full-device photo.
    """
    height, width = rgb.shape[:2]
    if not 0.65 <= width / height <= 1.6:
        return None
    gray = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY)
    gray = cv2.resize(gray, (round(width * 600 / height), 600))
    height, width = gray.shape
    candidates = []
    for kernel_size in (31, 41, 51):
        background = cv2.morphologyEx(
            gray, cv2.MORPH_CLOSE,
            cv2.getStructuringElement(cv2.MORPH_RECT, (kernel_size, kernel_size)),
        )
        ink = cv2.subtract(background, gray)
        _, mask = cv2.threshold(ink, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        mask[:, :round(width * 0.38)] = 0
        mask[:, round(width * 0.94):] = 0
        count, labels, stats, _ = cv2.connectedComponentsWithStats(mask)
        for component in range(1, count):
            _x, _y, _w, component_height, area = stats[component]
            if component_height > height * 0.4 or area < 10:
                mask[labels == component] = 0

        active = np.count_nonzero(mask, axis=1) > width * 0.025
        edges = np.diff(np.pad(active.astype("int8"), (1, 1)))
        bands = []
        for start, end in zip(np.flatnonzero(edges == 1), np.flatnonzero(edges == -1)):
            if bands and start - bands[-1][1] < height * 0.012:
                bands[-1] = (bands[-1][0], end)
            else:
                bands.append((start, end))
        bands = [(a, b) for a, b in bands if b - a > height * 0.10]
        if len(bands) != 3:
            continue
        centers = [(a + b) / (2 * height) for a, b in bands]
        if not (0.10 < centers[0] < 0.45 and 0.4 < centers[1] < 0.72 and 0.68 < centers[2] < 0.96):
            continue
        values = []
        for start, end in bands:
            pad = round((end - start) * 0.08)
            row = mask[max(0, start - pad):min(height, end + pad)]
            values.append(recognize_seven_segment_number(row))
        if all(value is not None and 0 <= value <= 400 for value in values[:2]):
            candidates.append(values)

    pairs = {(values[0], values[1]) for values in candidates}
    if len(candidates) < 2 or len(pairs) != 1:
        return None
    systolic, diastolic = next(iter(pairs))
    if pulse_candidates is not None:
        pulse_candidates.extend(values[2] for values in candidates)
    pulse = _consensus([values[2] for values in candidates])
    return {"systolic": systolic, "diastolic": diastolic,
            "pulse": pulse if pulse is not None and 0 <= pulse <= 400 else None}


def _recover_optional_pulse(
    cv2: Any, rgb: Any, enhanced: Any, segment_candidates: list[int | None],
) -> int | None:
    """Try the existing reader on Pulse only, preserving accepted SYS/DIA.

    Require two confident, consistent OCR results, including agreement with
    any numeric segment candidates. Conflicting scales/preprocessing are never
    resolved by majority vote. Reader failures leave Pulse optional.
    """
    if len({value for value in segment_candidates if value is not None}) > 1:
        _debug("Pulse fallback rejected: segment candidates disagree=%s", segment_candidates)
        return None
    try:
        reader = _get_reader()
        if reader is None:
            return None
        gray = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY)
        variants = [
            _select_measurement_rois(image)["pulse"] for image in (gray, enhanced)
        ]
        # Small photographed pulse digits can fall below EasyOCR's detector
        # scale. Retain native crops too, so scaling cannot hide a disagreement.
        for roi in list(variants):
            if roi.shape[0] < 120:
                scale = 120 / roi.shape[0]
                variants.append(cv2.resize(roi, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC))
        guesses = []
        for index, roi in enumerate(variants, start=1):
            detections = reader.readtext(
                roi, detail=1, paragraph=False, allowlist="0123456789",
                text_threshold=0.40, low_text=0.20,
            )
            _log_detections(f"optional pulse variant {index}", detections)
            numeric_group = []
            for detection in detections:
                if not isinstance(detection, (tuple, list)) or len(detection) < 3:
                    continue
                try:
                    center_x, _center_y, height = _box_geometry(detection[0])
                    score = float(detection[2])
                except (TypeError, ValueError, IndexError, OverflowError):
                    continue
                # Ignore small printed labels/icons, not ambiguous full-size
                # numbers. Multiple numeric groups remain a rejected variant.
                if 0.50 <= score <= 1.0 and center_x >= roi.shape[1] * 0.5 and height >= roi.shape[0] * 0.35:
                    numeric_group.append(detection)
            value = _roi_ocr_number(numeric_group)
            guesses.append(value if value is not None and 1 <= value <= 400 else None)
        pulse = _consensus(guesses)
        if pulse is not None and any(value is not None and value != pulse for value in segment_candidates):
            pulse = None
        _debug("Optional pulse OCR candidates=%s; segment candidates=%s; accepted=%s", guesses, segment_candidates, pulse)
        return pulse
    except Exception as error:
        _debug("Optional pulse reader unavailable or failed; preserving SYS/DIA: %s", error)
        return None


def _threshold_variants(cv2: Any, roi: Any) -> list[Any]:
    blurred = cv2.GaussianBlur(roi, (3, 3), 0)
    _, otsu_dark = cv2.threshold(blurred, 0, 255, cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)
    _, otsu_light = cv2.threshold(blurred, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    shortest_side = min(roi.shape[:2])
    if shortest_side < 3:
        return [otsu_dark, otsu_light]
    block = max(11, min(51, (shortest_side // 8) | 1))
    largest_odd_block = shortest_side if shortest_side % 2 else shortest_side - 1
    block = min(block, largest_odd_block)
    adaptive_dark = cv2.adaptiveThreshold(
        blurred, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C, cv2.THRESH_BINARY_INV, block, 3,
    )
    kernel = cv2.getStructuringElement(cv2.MORPH_RECT, (3, 3))
    closed_dark = cv2.morphologyEx(otsu_dark, cv2.MORPH_CLOSE, kernel)
    return [
        _keep_segment_components(cv2, mask)
        for mask in (otsu_dark, otsu_light, adaptive_dark, closed_dark)
    ]


def _keep_segment_components(cv2: Any, mask: Any) -> Any:
    """Remove isolated texture and long LCD borders before column grouping."""
    height, width = mask.shape[:2]
    count, labels, stats, _centroids = cv2.connectedComponentsWithStats(
        (mask > 0).astype("uint8"), connectivity=8,
    )
    cleaned = mask.copy()
    cleaned[:] = 0
    minimum_area = max(50, round(height * 1.5))
    for component in range(1, count):
        x, y, component_width, component_height, area = map(int, stats[component])
        aspect = component_width / max(1, component_height)
        if (
            area >= minimum_area
            and component_height < height * 0.93
            and 0.12 <= aspect <= 7.0
        ):
            cleaned[labels == component] = 255
    return cleaned


def _log_detections(stage: str, detections: list[tuple[Any, str, float]]) -> None:
    details = []
    for detection in detections:
        if not isinstance(detection, (tuple, list)) or len(detection) < 3:
            details.append(repr(detection))
            continue
        details.append({
            "text": str(detection[1]),
            "confidence": float(detection[2]),
            "bounding_box": detection[0],
        })
    _debug("%s raw EasyOCR output=%s", stage, json.dumps(details, ensure_ascii=True, default=str))
    _debug("%s recognized text=%s", stage, [item.get("text") for item in details if isinstance(item, dict)])


def _recognize_display_rois_with_opencv(
    cv2: Any,
    display_rois: dict[str, Any],
    *,
    pulse_candidates: list[int | None] | None = None,
) -> tuple[dict[str, int | None], dict[str, list[list[str]]]]:
    values: dict[str, int | None] = {"systolic": None, "diastolic": None, "pulse": None}
    patterns: dict[str, list[list[str]]] = {"systolic": [], "diastolic": [], "pulse": []}
    _debug("Seven-segment fallback attempted: YES (supported Omron M3 layout)")
    for field, roi in display_rois.items():
        try:
            masks = _threshold_variants(cv2, roi)
            if masks:
                _write_debug_image(cv2, f"threshold_{field}.png", masks[0])
            max_start_ratio = 0.92 if field == "pulse" else 1.0
            details = []
            for mask in masks:
                best = _recognize_seven_segment_number_details(
                    mask, max_component_start_ratio=max_start_ratio,
                )
                details.append(best)
            guesses = [value for value, _patterns in details]
            if field == "pulse" and pulse_candidates is not None:
                pulse_candidates.extend(guesses)
            patterns[field] = [component_patterns for _value, component_patterns in details]
            values[field] = _consensus(guesses)
            _debug(
                "%s digit component patterns by threshold variant=%s; parsed candidates=%s consensus=%s",
                field, patterns[field], guesses, values[field],
            )
        except Exception as error:
            _debug("%s seven-segment recognition rejected due to image processing error: %s", field, error)
    return values, patterns


def read_blood_pressure_image(image_bytes: bytes) -> dict[str, int | None]:
    if not image_bytes or len(image_bytes) > MAX_IMAGE_BYTES:
        _debug("rejected input: empty image or image exceeds %s bytes", MAX_IMAGE_BYTES)
        raise UnreadableMonitorImage("Image is empty or exceeds the size limit.")

    cv2, np, rgb, enhanced, thresholded = _decode_image(image_bytes)
    pulse_candidates: list[int | None] = []
    stacked = _read_stacked_display(cv2, np, rgb, pulse_candidates=pulse_candidates) if rgb is not None else None
    display_rois = _select_measurement_rois(enhanced)
    for field, roi in display_rois.items():
        _write_debug_image(cv2, f"{field}_roi.png", roi)
    fallback_pulse_candidates: list[int | None] = []
    fallback_values, fallback_patterns = _recognize_display_rois_with_opencv(
        cv2, display_rois, pulse_candidates=fallback_pulse_candidates,
    )
    specialized = read_specialized_display(rgb) if rgb is not None else None
    if specialized is not None:
        if specialized['status'] == 'ambiguous':
            raise UnreadableMonitorImage(UNREADABLE_MESSAGE)
        for candidate in (stacked, fallback_values):
            if candidate is not None and all(candidate[field] is not None and 0 <= candidate[field] <= 400 for field in ('systolic', 'diastolic')):
                if any(candidate[field] != specialized[field] for field in ('systolic', 'diastolic')):
                    raise UnreadableMonitorImage(UNREADABLE_MESSAGE)
        observed_pulse = pulse_candidates + ([stacked['pulse']] if stacked is not None else [])
        if specialized['pulse'] is not None and any(value is not None and value != specialized['pulse'] for value in observed_pulse):
            specialized['pulse'] = None
        # Pulse remains optional. A missing/conflicting specialized pulse must
        # not trigger a search for a value that merely fits an expected range.
        return {field: specialized[field] for field in ('systolic', 'diastolic', 'pulse')}
    if stacked is not None:
        if stacked["pulse"] is None:
            stacked["pulse"] = _recover_optional_pulse(cv2, rgb, enhanced, pulse_candidates)
        return stacked
    if fallback_values["systolic"] is not None and fallback_values["diastolic"] is not None:
        fallback_result = dict(fallback_values)
        if all(0 <= fallback_result[field] <= 400 for field in ("systolic", "diastolic")):
            if fallback_result["pulse"] is not None and not 0 <= fallback_result["pulse"] <= 400:
                fallback_result["pulse"] = None
            if fallback_result["pulse"] is None and rgb is not None:
                fallback_result["pulse"] = _recover_optional_pulse(cv2, rgb, enhanced, fallback_pulse_candidates)
                fallback_values["pulse"] = fallback_result["pulse"]
            # OpenCV is the primary reader for this known display. In local
            # debug mode EasyOCR still runs to expose its raw output/candidates.
            if not _debug_enabled():
                return fallback_result
    gray_variants = (enhanced, thresholded)
    try:
        reader = _get_reader()
    except OcrUnavailable as error:
        reader = None
        _debug("EasyOCR is unavailable; continuing with seven-segment fallback: %s", error)
    allowlist = "0123456789SYSDIAPULSE"
    parsed_candidates: list[dict[str, int | None]] = []
    raw_detections = []
    if reader is not None:
        try:
            for variant_index, variant in enumerate(gray_variants, start=1):
                detections = reader.readtext(
                    variant,
                    detail=1,
                    paragraph=False,
                    allowlist=allowlist,
                    text_threshold=0.45,
                    low_text=0.25,
                )
                raw_detections.append(detections)
                _log_detections(f"full-display variant {variant_index}", detections)
                mapped = map_detected_values(detections, allow_unlabelled_rows=False)
                _debug("full-display variant %s parsed numeric candidates=%s", variant_index, mapped)
                if mapped is not None:
                    parsed_candidates.append(mapped)
        except Exception as error:
            _debug("EasyOCR full-display recognition rejected due to runtime error: %s", error)

    easyocr_result = None
    distinct = {
        (candidate["systolic"], candidate["diastolic"], candidate["pulse"])
        for candidate in parsed_candidates
    }
    if len(distinct) == 1 and len(parsed_candidates) >= 2:
        systolic, diastolic, pulse = next(iter(distinct))
        easyocr_result = {"systolic": systolic, "diastolic": diastolic, "pulse": pulse}
        if any(not 0 <= easyocr_result[field] <= 400 for field in ("systolic", "diastolic")):
            _debug("EasyOCR mapped values rejected as malformed/out of range=%s", easyocr_result)
            easyocr_result = None
        else:
            _debug("EasyOCR accepted a consistent full-display candidate=%s", easyocr_result)
    elif len(distinct) > 1:
        _debug("EasyOCR full-display mapping rejected: preprocessing variants disagree=%s", sorted(distinct, key=str))
    elif not any(raw_detections):
        _debug("EasyOCR detection rejected: no OCR boxes or recognized text")
    else:
        _debug("EasyOCR parsing rejected: text was detected but no unambiguous SYS/DIA mapping was found")
    _debug("EasyOCR parsed candidates=%s", parsed_candidates)

    regional_values: dict[str, int | None] = {"systolic": None, "diastolic": None, "pulse": None}
    if reader is not None:
        try:
            for field, roi in display_rois.items():
                shortest_side = min(roi.shape[:2])
                adaptive_block = max(3, min(51, (shortest_side // 8) | 1))
                largest_odd_block = shortest_side if shortest_side % 2 else shortest_side - 1
                adaptive_block = min(adaptive_block, largest_odd_block)
                roi_variants = (roi, cv2.adaptiveThreshold(
                    roi,
                    255,
                    cv2.ADAPTIVE_THRESH_GAUSSIAN_C,
                    cv2.THRESH_BINARY_INV,
                    adaptive_block,
                    3,
                ))
                guesses = []
                for variant_index, variant in enumerate(roi_variants, start=1):
                    detections = reader.readtext(
                        variant,
                        detail=1,
                        paragraph=False,
                        allowlist="0123456789",
                        text_threshold=0.40,
                        low_text=0.20,
                    )
                    _log_detections(f"{field} ROI variant {variant_index}", detections)
                    guesses.append(_roi_ocr_number(detections))
                regional_values[field] = _consensus(guesses)
                _debug("%s ROI parsed candidates=%s consensus=%s", field, guesses, regional_values[field])
        except Exception as error:
            _debug("regional EasyOCR candidate stage failed: %s", error)

    # Require one complete reading. Combining SYS from one failed parser with
    # DIA from another can silently assign unrelated digits to the form.
    complete = [
        candidate for candidate in (fallback_values, regional_values, easyocr_result)
        if candidate is not None
        and candidate["systolic"] is not None and candidate["diastolic"] is not None
    ]
    pairs = {(candidate["systolic"], candidate["diastolic"]) for candidate in complete}
    if len(pairs) != 1:
        _debug("Final rejection reason: incomplete or conflicting SYS/DIA pairs=%s", pairs)
        raise UnreadableMonitorImage(UNREADABLE_MESSAGE)
    final = dict(complete[0])
    _debug("Parsed SYS=%s", final["systolic"])
    _debug("Parsed DIA=%s", final["diastolic"])
    _debug("Parsed PULSE=%s", final["pulse"])
    _debug("EasyOCR regional candidates=%s; seven-segment candidates=%s", regional_values, fallback_values)
    if any(not 0 <= final[field] <= 400 for field in ("systolic", "diastolic")):
        _debug("Final rejection reason: malformed/out-of-range candidates=%s", final)
        raise UnreadableMonitorImage(UNREADABLE_MESSAGE)
    if final["pulse"] is not None and not 0 <= final["pulse"] <= 400:
        final["pulse"] = None

    _debug(
        "Final rejection reason: none; accepted SYS=%s DIA=%s PULSE=%s",
        final["systolic"], final["diastolic"], final["pulse"],
    )
    return final
