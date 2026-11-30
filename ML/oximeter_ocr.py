"""Label-anchored OLED oximeter OCR, isolated from BP field/digit recognition."""

from __future__ import annotations
import io
import math
import re
import statistics

try:
    from .blood_pressure_ocr import (
        MAX_IMAGE_BYTES,
        MAX_IMAGE_PIXELS,
        SUPPORTED_IMAGE_FORMATS,
        OcrUnavailable,
        UnreadableMonitorImage,
        _get_reader,
    )
except ImportError:
    from blood_pressure_ocr import (
        MAX_IMAGE_BYTES,
        MAX_IMAGE_PIXELS,
        SUPPORTED_IMAGE_FORMATS,
        OcrUnavailable,
        UnreadableMonitorImage,
        _get_reader,
    )
FIELDS = ("oxygen_saturation", "pulse_rate")


def _label(text):
    text = re.sub(r"[^A-Z0-9]", "", str(text).upper().replace("\u2082", "2"))
    # Only label aliases; never substitute characters in a numeric reading.
    if re.fullmatch(r"SP[O0][2Z]", text):
        return "oxygen_saturation"
    if text in {"PR", "PRBPM"}:
        return "pulse_rate"
    if text in {"PI", "PL", "P1"}:
        return "perfusion_index"
    return None


def _anchors(detections):
    labels = {field: [] for field in FIELDS}
    excluded = []
    for box, text, score in detections:
        field = _label(text)
        if field == "perfusion_index" and float(score) >= 0.35:
            excluded.append(box)
        elif field in labels and float(score) >= 0.55:
            labels[field].append(box)
    if any(len(boxes) != 1 for boxes in labels.values()):
        return None
    return {field: boxes[0] for field, boxes in labels.items()}, excluded


def _rotate(cv2, np, rgb, labels, excluded):
    angles = [
        math.degrees(math.atan2(b[1][1] - b[0][1], b[1][0] - b[0][0]))
        for b in labels.values()
    ]
    # Some EasyOCR boxes are axis-aligned approximations of tilted text.
    tilted = [a for a in angles if abs(a) > 2]
    angle = statistics.median(tilted or angles)
    if abs(angle) > 65:
        raise UnreadableMonitorImage("Inconsistent label orientation.")
    h, w = rgb.shape[:2]
    matrix = cv2.getRotationMatrix2D((w / 2, h / 2), angle, 1)
    c, s = abs(matrix[0, 0]), abs(matrix[0, 1])
    nw, nh = round(h * s + w * c), round(h * c + w * s)
    matrix[0, 2] += (nw - w) / 2
    matrix[1, 2] += (nh - h) / 2
    fixed = cv2.warpAffine(rgb, matrix, (nw, nh), borderValue=(255, 255, 255))

    def rectangle(box):
        p = cv2.transform(np.float32(box)[None], matrix)[0]
        return tuple(
            float(v)
            for v in (p[:, 0].min(), p[:, 1].min(), p[:, 0].max(), p[:, 1].max())
        )

    return (
        fixed,
        {f: rectangle(b) for f, b in labels.items()},
        [rectangle(b) for b in excluded],
        angle,
    )


def _regions(rgb, labels, excluded):
    regions = {}
    for field, (x0, y0, x1, y1) in labels.items():
        lh = y1 - y0
        cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
        left, right = x0 - 2 * lh, x1 + 2 * lh
        top = cy + 0.1 * lh
        bottom = top + 5 * lh
        for other, (a, b, c, d) in labels.items():
            if other == field:
                continue
            ocx, ocy = (a + c) / 2, (b + d) / 2
            if abs(ocy - cy) < 1.5 * min(lh, d - b):
                # Overlap retains slanted glyphs crossing a label midpoint.
                if ocx > cx:
                    right = min(right, (cx + ocx) / 2 + 0.75 * lh)
                else:
                    left = max(left, (cx + ocx) / 2 - 0.75 * lh)
            elif ocy > cy:
                bottom = min(bottom, ocy)
        for a, b, c, d in excluded:
            if (b + d) / 2 > cy and abs((a + c) / 2 - cx) < 4 * lh:
                bottom = min(bottom, (b + d) / 2)
        box = (
            max(0, int(left)),
            max(0, int(top)),
            min(rgb.shape[1], int(right)),
            min(rgb.shape[0], int(bottom)),
        )
        if box[2] - box[0] >= 12 and box[3] - box[1] >= 12:
            regions[field] = (rgb[box[1] : box[3], box[0] : box[2]], box)
    return regions


def _segment(cv2, np, region):
    hsv = cv2.cvtColor(region, cv2.COLOR_RGB2HSV)
    # Saturation locates foreground across LED colours; it never assigns a field.
    mask = ((hsv[:, :, 1] > 60) & (hsv[:, :, 2] > 80)).astype("uint8") * 255
    original_mask = mask.copy()
    # Separate a label tail from the value at the first low-ink inter-line gap.
    # Do not close adjacent glyphs: their count also guards against quarter-turn
    # OCR collapsing a two-digit number into a single, confident "8".
    projection = mask.sum(axis=1)
    search = projection[: max(2, int(mask.shape[0] * 0.2))]
    cut = int(search.argmin())
    if projection[0] and search[cut] < 0.2 * max(search):
        mask[: cut + 1] = 0
    _, ids, stats, _ = cv2.connectedComponentsWithStats(mask)
    h, w = mask.shape
    parts = [
        (i, tuple(map(int, s)))
        for i, s in enumerate(stats[1:], 1)
        if s[4] > 15 and s[0] > 0 and s[1] > 0 and s[0] + s[2] < w and s[1] + s[3] < h
    ]
    if not parts:
        return None
    largest = max(s[4] for _, s in parts)
    parts = [(i, s) for i, s in parts if s[4] >= 0.25 * largest]
    hues = {i: float(np.median(hsv[:, :, 0][ids == i])) for i, s in parts}

    def adjacent(first, second):
        x, y, w, h, _ = first
        a, b, c, d, _ = second
        return (
            min(h, d) / max(h, d) > 0.65
            and abs(y + h / 2 - b - d / 2) < 0.3 * max(h, d)
            and abs(x + w / 2 - a - c / 2) < 1.6 * max(h, d)
        ) or (
            min(w, c) / max(w, c) > 0.65
            and abs(x + w / 2 - a - c / 2) < 0.3 * max(w, c)
            and abs(y + h / 2 - b - d / 2) < 1.6 * max(w, c)
        )

    groups = []
    while parts:
        group = [parts.pop(0)]
        changed = True
        while changed:
            changed = False
            for part in parts[:]:
                if any(
                    adjacent(part[1], existing[1])
                    and min(
                        abs(hues[part[0]] - hues[existing[0]]),
                        180 - abs(hues[part[0]] - hues[existing[0]]),
                    )
                    < 15
                    for existing in group
                ):
                    group.append(part)
                    parts.remove(part)
                    changed = True
        groups.append(group)
    groups.sort(key=lambda g: sum(s[4] for _, s in g), reverse=True)
    if len(groups) > 1 and sum(s[4] for _, s in groups[1]) > 0.75 * sum(
        s[4] for _, s in groups[0]
    ):
        return None
    group = groups[0]
    selected = np.isin(ids, [i for i, _ in group]).astype("uint8") * 255
    ys, xs = np.nonzero(selected)
    x0, y0, x1, y1 = int(xs.min()), int(ys.min()), int(xs.max()) + 1, int(ys.max()) + 1
    margin = max(2, round(0.04 * max(x1 - x0, y1 - y0)))
    x0, y0 = max(0, x0 - margin), max(0, y0 - margin)
    x1, y1 = min(w, x1 + margin), min(h, y1 + margin)
    gray = cv2.cvtColor(region[y0:y1, x0:x1], cv2.COLOR_RGB2GRAY)
    unwanted = ((original_mask > 0) & (selected == 0)).astype("uint8") * 255
    unwanted = cv2.dilate(unwanted, np.ones((3, 3), np.uint8))[y0:y1, x0:x1]
    # Remove identified distractors while preserving the original glyph edges
    # and background, rather than binarising a small, textured OLED font.
    gray = np.where(unwanted > 0, int(np.percentile(gray, 5)), gray).astype("uint8")
    return gray, selected[y0:y1, x0:x1], len(group), (x0, y0, x1, y1)


def _number_candidates(cv2, np, reader, segmented):
    if segmented is None:
        return {}, []
    gray, ink, components, _ = segmented
    candidates, attempts = {}, []
    # A full-image half turn is corrected with the labels. Do not flip only
    # the digits upside down: e.g. 73 can confidently become 82 that way.
    for turns in (0, 1, 3):
        guesses = []
        enhanced = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(4, 4)).apply(gray)
        for source in (gray, enhanced):
            background = int(np.percentile(source, 5))
            rotated = np.ascontiguousarray(np.rot90(source, turns))
            scale = 96 / rotated.shape[0]
            rotated = cv2.resize(
                rotated, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC
            )
            rotated = cv2.copyMakeBorder(
                rotated, 12, 12, 12, 12, cv2.BORDER_CONSTANT, value=background
            )
            detected = reader.recognize(
                rotated, allowlist="0123456789", detail=1, paragraph=False
            )
            text, score = (
                (str(detected[0][1]), float(detected[0][2]))
                if len(detected) == 1
                else ("", 0.0)
            )
            guesses.append((text, score))
        attempts.append({"turns": turns, "guesses": guesses})
        if (
            guesses[0][0] == guesses[1][0]
            and re.fullmatch(r"[1-9][0-9]{0,2}", guesses[0][0])
            and min(s for _, s in guesses) >= 0.8
            and len(guesses[0][0]) >= components
            and (
                gray.shape[0] / gray.shape[1]
                if turns % 2
                else gray.shape[1] / gray.shape[0]
            )
            <= 1.2 * len(guesses[0][0])
        ):
            candidates[turns] = (int(guesses[0][0]), min(s for _, s in guesses))
    return candidates, attempts


def _select(candidates):
    candidates = {
        field: {
            turn: value
            for turn, value in candidates.get(field, {}).items()
            if turn in (0, 1, 3)
        }
        for field in FIELDS
    }
    result = {field: None for field in FIELDS}
    pulse = candidates["pulse_rate"]
    oxygen = candidates["oxygen_saturation"]
    if 0 in pulse:
        # A readable label-aligned PR is never displaced by a quarter-turn guess.
        result["pulse_rate"] = pulse[0][0]
        result["oxygen_saturation"] = oxygen[0][0] if 0 in oxygen else None
    elif 0 in oxygen:
        # Conflicting orientations are ambiguous. Oxygen alone remains reviewable
        # only when there is no competing PR orientation.
        if not pulse:
            result["oxygen_saturation"] = oxygen[0][0]
    else:
        common = set(oxygen) & set(pulse)
        if common:
            ranked = sorted(
                common,
                key=lambda turn: sum(candidates[f][turn][1] for f in FIELDS),
                reverse=True,
            )
            best = ranked[0]
            competing = [
                turn
                for turn in ranked[1:]
                if sum(candidates[f][best][1] - candidates[f][turn][1] for f in FIELDS)
                < 0.2
            ]
            for field in FIELDS:
                values = {candidates[field][turn][0] for turn in [best, *competing]}
                if len(values) == 1:
                    result[field] = values.pop()
        elif not oxygen or not pulse:
            for field in FIELDS:
                values = {value for value, score in candidates[field].values()}
                if len(values) == 1:
                    result[field] = values.pop()
    # Bounds reject malformed output after identity/orientation, never select it.
    for field, maximum in (("oxygen_saturation", 100), ("pulse_rate", 400)):
        if result[field] is not None and not 1 <= result[field] <= maximum:
            result[field] = None
    return result


def _decode_oximeter_image(image_bytes):
    try:
        import cv2
        import numpy as np
        from PIL import Image, ImageOps, UnidentifiedImageError
    except ImportError as error:
        raise OcrUnavailable("OCR dependencies unavailable.") from error
    try:
        with Image.open(io.BytesIO(image_bytes)) as image:
            if (
                image.format not in SUPPORTED_IMAGE_FORMATS
                or image.width * image.height > MAX_IMAGE_PIXELS
            ):
                raise UnreadableMonitorImage("Unsupported format or dimensions.")
            image.load()
            rgb = np.asarray(ImageOps.exif_transpose(image).convert("RGB"))
    except (OSError, UnidentifiedImageError, Image.DecompressionBombError) as error:
        raise UnreadableMonitorImage("Invalid image.") from error
    if max(rgb.shape[:2]) > 1200:
        scale = 1200 / max(rgb.shape[:2])
        rgb = cv2.resize(rgb, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    return cv2, np, rgb


def read_oximeter_image(image_bytes: bytes, *, trace=None):
    if not image_bytes or len(image_bytes) > MAX_IMAGE_BYTES:
        raise UnreadableMonitorImage("Image must be nonempty and at most 2 MB.")
    cv2, np, rgb = _decode_oximeter_image(image_bytes)
    details = trace if trace is not None else {}
    details["decoded"] = True
    reader = (
        _get_reader()
    )  # Generic English text reader only, never the BP digit model.
    try:
        for turns in range(4):
            oriented = np.ascontiguousarray(np.rot90(rgb, turns))
            anchors = _anchors(reader.readtext(oriented, detail=1, paragraph=False))
            if anchors is None:
                continue
            fixed, labels, excluded, angle = _rotate(cv2, np, oriented, *anchors)
            details.update(quarter_turns=turns, deskew_degrees=angle, labels=labels)
            candidates = {}
            details["regions"] = {}
            for field, (region, box) in _regions(fixed, labels, excluded).items():
                segmented = _segment(cv2, np, region)
                candidates[field], attempts = _number_candidates(
                    cv2, np, reader, segmented
                )
                details["regions"][field] = {
                    "box": box,
                    "segmented": segmented is not None,
                    "digit_box": segmented[3] if segmented else None,
                    "attempts": attempts,
                }
            result = _select(candidates)
            details["result"] = result
            if any(v is not None for v in result.values()):
                return result
            break  # Never try alternate label orientation based on plausible values.
    except UnreadableMonitorImage:
        raise
    except Exception as error:
        raise OcrUnavailable("Oximeter OCR failed.") from error
    raise UnreadableMonitorImage("No unambiguous labelled oximeter readings.")
