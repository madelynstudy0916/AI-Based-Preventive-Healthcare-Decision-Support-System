"""Local display localisation/segmentation and synthetic-trained digit reader.

The vendored MIT reader runs in the Node installation already used by CarePulse.
No network, uploaded-file storage, expected readings or dataset paths are used
at inference. Missing runtime/model or a timeout leaves the legacy OCR available.
"""
from __future__ import annotations

import json
from pathlib import Path
import shutil
import subprocess
from typing import Any

ADAPTER = Path(__file__).resolve().parent / 'vendor' / 'bp_display' / 'run.cjs'


def _localize_lcd(rgb: Any) -> Any | None:
    """Find a bounded LCD, including an unlit grey screen on a white device.

    Selection uses only edges, colour/brightness contrast and rectangular
    geometry. It never inspects recognised numbers or retries for a desired value.
    Already tightly cropped displays retain the existing backlit reader.
    """
    import cv2
    import numpy as np

    height, width = rgb.shape[:2]
    scale = min(1, 600 / max(height, width))
    small = cv2.resize(rgb, (round(width * scale), round(height * scale)))
    gray = cv2.cvtColor(small, cv2.COLOR_RGB2GRAY)
    threshold, _ = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY_INV + cv2.THRESH_OTSU)
    chroma = small.max(axis=2).astype(int) - small.min(axis=2)
    masks = (
        cv2.Canny(gray, 40, 100),
        np.uint8(chroma > 50) * 255,
        np.uint8(gray < threshold + (255 - threshold) * 0.4) * 255,
    )
    for mask in masks:
        contours, _ = cv2.findContours(mask, cv2.RETR_LIST, cv2.CHAIN_APPROX_SIMPLE)
        for contour in sorted(contours, key=cv2.contourArea, reverse=True)[:20]:
            area = cv2.contourArea(contour)
            # This correction is for a screen surrounded by device body.
            # A screen occupying most of the photo already fits the existing
            # cropped-display path and must keep its segmentation policy.
            if not 0.12 * gray.size < area < 0.6 * gray.size:
                continue
            polygon = cv2.approxPolyDP(contour, cv2.arcLength(contour, True) * 0.04, True)
            if len(polygon) != 4 or not cv2.isContourConvex(polygon):
                continue
            rectangle = cv2.minAreaRect(contour)
            if area < rectangle[1][0] * rectangle[1][1] * 0.75:
                continue
            points = polygon.reshape(4, 2).astype(np.float32)
            sums, differences = points.sum(axis=1), np.diff(points, axis=1).ravel()
            points = np.array([points[sums.argmin()], points[differences.argmin()],
                               points[sums.argmax()], points[differences.argmax()]])
            if len(np.unique(points, axis=0)) != 4:
                continue
            screen_width = max(np.linalg.norm(points[0] - points[1]), np.linalg.norm(points[2] - points[3]))
            screen_height = max(np.linalg.norm(points[0] - points[3]), np.linalg.norm(points[1] - points[2]))
            if not 0.45 < screen_width / max(screen_height, 1) < 1.5:
                continue
            inside = np.zeros_like(gray)
            cv2.fillConvexPoly(inside, polygon, 255)
            # Reach beyond a dark bezel, rather than comparing the LCD with
            # its own outline. Scale this neighbourhood with the screen size.
            ring_size = 2 * max(2, round(min(screen_width, screen_height) * 0.08)) + 1
            ring = (cv2.dilate(inside, np.ones((ring_size, ring_size), np.uint8)) > 0) & (inside == 0)
            core = cv2.erode(inside, np.ones((3, 3), np.uint8)) > 0
            if not core.any() or not ring.any() or np.median(gray[core]) > 225:
                continue
            dark_screen = np.median(gray[ring]) - np.median(gray[core]) >= 8
            coloured_screen = np.median(chroma[core]) > 50 and np.median(chroma[core]) - np.median(chroma[ring]) >= 15
            if not (dark_screen or coloured_screen):
                continue
            points /= scale
            output_width, output_height = round(screen_width / scale), round(screen_height / scale)
            output_scale = min(1, 1600 / max(output_width, output_height))
            output_width, output_height = round(output_width * output_scale), round(output_height * output_scale)
            target = np.float32([[0, 0], [output_width - 1, 0],
                                 [output_width - 1, output_height - 1], [0, output_height - 1]])
            return cv2.warpPerspective(rgb, cv2.getPerspectiveTransform(points, target), (output_width, output_height))
    return None


def _run(header: dict[str, Any], pixels: bytes, *, timeout: int = 15) -> dict[str, Any] | None:
    node = shutil.which('node')
    if node is None:
        return None
    try:
        completed = subprocess.run(
            [node, str(ADAPTER)],
            input=json.dumps(header).encode('utf-8') + b'\n' + pixels,
            stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            timeout=timeout, check=False,
            creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0),
        )
        if completed.returncode != 0:
            return None
        result = json.loads(completed.stdout)
        return result if isinstance(result, dict) else None
    except (OSError, subprocess.TimeoutExpired, ValueError):
        return None


def read_specialized_display(rgb: Any) -> dict[str, Any] | None:
    original = rgb
    screen = _localize_lcd(rgb)
    localized = screen is not None
    if localized:
        rgb = screen
    height, width = rgb.shape[:2]
    result = _run({'mode': 'display', 'width': width, 'height': height, 'localized': localized}, rgb.tobytes())
    # A failed geometric proposal must not remove a reading supported by the
    # existing backlit path. Never retry an ambiguous (disagreeing) reading.
    if localized and (result is None or result.get('status') == 'unreadable'):
        height, width = original.shape[:2]
        result = _run({'mode': 'display', 'width': width, 'height': height}, original.tobytes())
    if result is None or result.get('status') not in {'ok', 'ambiguous'}:
        return None
    if result['status'] == 'ambiguous':
        return result
    if not all(type(result.get(field)) is int and 0 <= result[field] <= 400 for field in ('systolic', 'diastolic')):
        return None
    pulse = result.get('pulse')
    if pulse is not None and (type(pulse) is not int or not 0 <= pulse <= 400):
        result['pulse'] = None
    return result


def classify_ink_digits(pixels: Any) -> list[dict[str, Any]]:
    """Evaluation-only: classify N x 32 x 24 ink maps, without their labels."""
    if len(pixels.shape) != 3 or pixels.shape[1:] != (32, 24) or str(pixels.dtype) != 'uint8':
        raise ValueError('Expected N x 32 x 24 uint8 ink maps.')
    result = _run({'mode': 'digits', 'count': pixels.shape[0]}, pixels.tobytes(), timeout=60)
    if result is None or not isinstance(result.get('digits'), list) or len(result['digits']) != pixels.shape[0]:
        raise RuntimeError('Local digit reader is unavailable. Check the Node installation and vendored files.')
    return result['digits']
