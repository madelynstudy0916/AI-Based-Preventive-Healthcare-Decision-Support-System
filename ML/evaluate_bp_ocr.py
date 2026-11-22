"""Evaluate BP field extraction against manually verified monitor readings.

This reports OCR extraction metrics only; it does not assess clinical accuracy.
"""

from __future__ import annotations

import argparse
import csv
import json
from pathlib import Path
from typing import Any, Callable
import time

try:
    from .blood_pressure_ocr import read_blood_pressure_image
except ImportError:
    from blood_pressure_ocr import read_blood_pressure_image


def percent(correct: int, total: int) -> str:
    return "n/a" if total == 0 else f"{100 * correct / total:.1f}% ({correct}/{total})"


def evaluate(
    manifest_path: Path, *, reader: Callable = read_blood_pressure_image,
    details: dict[str, Any] | None = None,
) -> dict[str, tuple[int, int]]:
    with manifest_path.open(newline="", encoding="utf-8") as manifest_file:
        rows = list(csv.DictReader(manifest_file))
    if not rows:
        raise ValueError("The manifest has no labeled test images.")

    field_correct = {"systolic": 0, "diastolic": 0, "pulse": 0}
    field_total = {"systolic": 0, "diastolic": 0, "pulse": 0}
    exact_correct = 0
    bp_correct = 0
    bp_wrong = 0
    failed = 0
    complete_accepted = 0
    complete_wrong = 0
    incomplete = 0
    cases = []

    for row in rows:
        expected = {
            field: int(row[field]) if row.get(field, "").strip() else None
            for field in field_correct
        }
        expected_fields = [field for field, value in expected.items() if value is not None]
        for field in expected_fields:
            field_total[field] += 1

        filename = row.get("filename") or row["file_name"]
        started = time.perf_counter()
        try:
            actual = reader((manifest_path.parent / filename).read_bytes())
        except (ValueError, RuntimeError, OSError):
            failed += 1
            cases.append({'image': filename, 'status': 'rejected', 'elapsed_ms': round((time.perf_counter() - started) * 1000)})
            continue
        cases.append({'image': filename, 'expected': expected, 'actual': actual,
                      'elapsed_ms': round((time.perf_counter() - started) * 1000)})

        for field in expected_fields:
            field_correct[field] += actual[field] == expected[field]
        exact_correct += all(actual[field] == expected[field] for field in expected_fields)
        if all(actual.get(field) is not None for field in expected_fields):
            complete_accepted += 1
            complete_wrong += any(actual[field] != expected[field] for field in expected_fields)
        else:
            incomplete += 1
        if expected["systolic"] is not None and expected["diastolic"] is not None:
            matches = all(actual[field] == expected[field] for field in ("systolic", "diastolic"))
            bp_correct += matches
            bp_wrong += not matches

    total_fields = {
        field: (field_correct[field], field_total[field])
        for field in field_correct
        if field_total[field]
    }
    total_readings = len(rows)
    total_fields["exact_reading"] = (exact_correct, total_readings)
    total_fields["exact_blood_pressure"] = (bp_correct, total_readings)
    total_fields["accepted_wrong_blood_pressure"] = (bp_wrong, total_readings - failed)
    total_fields["unreadable_rate"] = (failed, total_readings)
    total_fields["complete_rejection_rate"] = (failed + incomplete, total_readings)
    total_fields["incorrect_complete_readings"] = (complete_wrong, complete_accepted)
    if details is not None:
        details.update({
            'images': total_readings, 'correct_complete': exact_correct,
            'incorrect_complete': complete_wrong, 'bp_only': incomplete,
            'rejected': failed, 'incorrect_accepted_bp': bp_wrong,
            'cases': cases,
            'metrics': {key: {'count': value[0], 'total': value[1]} for key, value in total_fields.items()},
        })
    return total_fields


def evaluate_digits(directory: Path) -> dict[str, Any]:
    import cv2
    import numpy as np
    from PIL import Image
    from bp_display_reader import classify_ink_digits
    from blood_pressure_ocr import recognize_seven_segment_number

    with (directory / 'metadata.csv').open(newline='', encoding='utf-8') as file:
        rows = list(csv.DictReader(file))
    pixels = np.stack([np.asarray(Image.open(directory / row['file_name']).convert('L')) for row in rows])
    # No labels are passed to either recognizer.
    predicted = classify_ink_digits(pixels)
    report: dict[str, Any] = {'total': len(rows), 'top1_correct': 0, 'high_score_accepted': 0,
                              'high_score_wrong': 0, 'legacy_correct': 0, 'legacy_rejected': 0,
                              'per_digit': {str(i): {'total': 0, 'correct': 0} for i in range(10)},
                              'confusion': [[0] * 11 for _ in range(10)]}
    for row, image, result in zip(rows, pixels, predicted):
        expected = int(row['label'])
        label = result['digit']
        correct = label == expected
        report['top1_correct'] += correct
        report['per_digit'][str(expected)]['total'] += 1
        report['per_digit'][str(expected)]['correct'] += correct
        report['confusion'][expected][10 if label is None else label] += 1
        # Standalone crops have no independently decoded full-row pattern;
        # report the stricter 0.90 classifier-only gate separately from top-1.
        if label is not None and result['confidence'] >= 0.90:
            report['high_score_accepted'] += 1
            report['high_score_wrong'] += not correct
        _, mask = cv2.threshold(image, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        legacy = recognize_seven_segment_number(mask)
        report['legacy_correct'] += legacy == expected
        report['legacy_rejected'] += legacy is None
    return report


def main() -> int:
    parser = argparse.ArgumentParser(description="Measure BP OCR extraction against verified labels.")
    parser.add_argument(
        "--manifest",
        type=Path,
        default=Path(__file__).parent / "tests" / "blood_pressure_ocr" / "manifest.csv",
    )
    parser.add_argument("--dataset-dir", type=Path, help="Optional downloaded bp-monitor-seven-segment directory.")
    parser.add_argument("--split", choices=("dev", "test"), default="test")
    parser.add_argument('--digits', action='store_true', help='Also evaluate the original isolated digit split.')
    parser.add_argument('--report', type=Path, help='Write aggregate evaluation JSON; never images.')
    parser.add_argument('--baseline-module', type=Path, help='Optional saved pre-change OCR module, for a like-for-like comparison.')
    args = parser.parse_args()

    try:
        manifest = args.dataset_dir / "readings" / args.split / "metadata.csv" if args.dataset_dir else args.manifest
        report: dict[str, Any] = {'split': args.split, 'readings': {}}
        metrics = evaluate(manifest, details=report['readings'])
        if args.digits:
            if not args.dataset_dir:
                raise ValueError('--digits requires --dataset-dir.')
            report['digits'] = evaluate_digits(args.dataset_dir / 'digits' / args.split)
        if args.baseline_module:
            import hashlib
            import importlib.util
            spec = importlib.util.spec_from_file_location('bp_ocr_baseline', args.baseline_module)
            baseline = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(baseline)
            report['baseline'] = {'source_sha256': hashlib.sha256(args.baseline_module.read_bytes()).hexdigest()}
            evaluate(manifest, reader=baseline.read_blood_pressure_image, details=report['baseline'])
        if args.report:
            args.report.parent.mkdir(parents=True, exist_ok=True)
            args.report.write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
    except (OSError, ValueError, KeyError) as error:
        parser.error(str(error))

    for metric, (correct, total) in metrics.items():
        label = {
            "systolic": "SYS extraction accuracy",
            "diastolic": "DIA extraction accuracy",
            "pulse": "Pulse extraction accuracy",
            "exact_reading": "Exact full-reading accuracy",
            "exact_blood_pressure": "Exact SYS/DIA accuracy (all images)",
            "accepted_wrong_blood_pressure": "Incorrect SYS/DIA among accepted scans",
            "unreadable_rate": "Unreadable/failure rate",
            "complete_rejection_rate": "Incomplete/rejected full readings",
            "incorrect_complete_readings": "Incorrect complete accepted readings",
        }[metric]
        print(f"{label}: {percent(correct, total)}")
    if 'digits' in report:
        digits = report['digits']
        print(f"Isolated digit top-1: {percent(digits['top1_correct'], digits['total'])}")
        print(f"Isolated digit high-score accepted: {digits['high_score_accepted']}/{digits['total']}; wrong: {digits['high_score_wrong']}")
        print(f"Legacy isolated-digit rule accuracy: {percent(digits['legacy_correct'], digits['total'])}")
        for digit in ('1', '2', '7', '8'):
            values = digits['per_digit'][digit]
            print(f"Digit {digit}: {percent(values['correct'], values['total'])}")
    if 'baseline' in report:
        baseline = report['baseline']
        print(f"Baseline: {baseline['correct_complete']}/{baseline['images']} complete correct; {baseline['incorrect_complete']} complete wrong; {baseline['bp_only']} BP-only; {baseline['rejected']} rejected")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
