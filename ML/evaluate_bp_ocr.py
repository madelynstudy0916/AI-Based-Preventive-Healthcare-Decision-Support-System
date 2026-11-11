"""Evaluate BP field extraction against manually verified monitor readings.

This reports OCR extraction metrics only; it does not assess clinical accuracy.
"""

from __future__ import annotations

import argparse
import csv
from pathlib import Path

from blood_pressure_ocr import OcrUnavailable, UnreadableMonitorImage, read_blood_pressure_image


def percent(correct: int, total: int) -> str:
    return "n/a" if total == 0 else f"{100 * correct / total:.1f}% ({correct}/{total})"


def evaluate(manifest_path: Path) -> dict[str, tuple[int, int]]:
    with manifest_path.open(newline="", encoding="utf-8") as manifest_file:
        rows = list(csv.DictReader(manifest_file))
    if not rows:
        raise ValueError("The manifest has no labeled test images.")

    field_correct = {"systolic": 0, "diastolic": 0, "pulse": 0}
    field_total = {"systolic": 0, "diastolic": 0, "pulse": 0}
    exact_correct = 0
    failed = 0

    for row in rows:
        expected = {
            field: int(row[field]) if row.get(field, "").strip() else None
            for field in field_correct
        }
        expected_fields = [field for field, value in expected.items() if value is not None]
        for field in expected_fields:
            field_total[field] += 1

        try:
            actual = read_blood_pressure_image((manifest_path.parent / row["filename"]).read_bytes())
        except (OcrUnavailable, UnreadableMonitorImage, OSError):
            failed += 1
            continue

        for field in expected_fields:
            field_correct[field] += actual[field] == expected[field]
        exact_correct += all(actual[field] == expected[field] for field in expected_fields)

    total_fields = {
        field: (field_correct[field], field_total[field])
        for field in field_correct
        if field_total[field]
    }
    total_readings = len(rows)
    total_fields["exact_reading"] = (exact_correct, total_readings)
    total_fields["unreadable_rate"] = (failed, total_readings)
    return total_fields


def main() -> int:
    parser = argparse.ArgumentParser(description="Measure BP OCR extraction against verified labels.")
    parser.add_argument(
        "--manifest",
        type=Path,
        default=Path(__file__).parent / "tests" / "blood_pressure_ocr" / "manifest.csv",
    )
    args = parser.parse_args()

    try:
        metrics = evaluate(args.manifest)
    except (OSError, ValueError, KeyError) as error:
        parser.error(str(error))

    for metric, (correct, total) in metrics.items():
        label = {
            "systolic": "SYS extraction accuracy",
            "diastolic": "DIA extraction accuracy",
            "pulse": "Pulse extraction accuracy",
            "exact_reading": "Exact full-reading accuracy",
            "unreadable_rate": "Unreadable/failure rate",
        }[metric]
        print(f"{label}: {percent(correct, total)}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
