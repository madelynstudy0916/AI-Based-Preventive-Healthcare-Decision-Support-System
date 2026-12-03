"""Evaluate consented real photographs against independently verified CSV labels.

The manifest has image,pulse_rate,oxygen_saturation columns. Image paths are
relative to the manifest. Labels are used only for scoring, never inference.
"""

import argparse
import csv
import json
from pathlib import Path

try:
    from .oximeter_ocr import (
        OcrUnavailable,
        UnreadableMonitorImage,
        read_oximeter_image,
    )
except ImportError:
    from oximeter_ocr import OcrUnavailable, UnreadableMonitorImage, read_oximeter_image


def evaluate(manifest: Path):
    rows = []
    with manifest.open(newline="", encoding="utf-8-sig") as source:
        for item in csv.DictReader(source):
            expected = {
                key: int(item[key]) for key in ("pulse_rate", "oxygen_saturation")
            }
            if (
                not 1 <= expected["pulse_rate"] <= 400
                or not 1 <= expected["oxygen_saturation"] <= 100
            ):
                raise ValueError(
                    "Manifest labels must be verified integer device readings within supported bounds."
                )
            image = (manifest.parent / item["image"]).resolve()
            try:
                actual = read_oximeter_image(image.read_bytes())
                status = "accepted"
            except UnreadableMonitorImage:
                actual, status = {
                    "pulse_rate": None,
                    "oxygen_saturation": None,
                }, "rejected"
            except OcrUnavailable:
                actual, status = {
                    "pulse_rate": None,
                    "oxygen_saturation": None,
                }, "unavailable"
            rows.append(
                {
                    "image": item["image"],
                    "expected": expected,
                    "actual": actual,
                    "status": status,
                }
            )
    return {
        "images": len(rows),
        "complete_correct": sum(row["actual"] == row["expected"] for row in rows),
        "rejected": sum(row["status"] == "rejected" for row in rows),
        "unavailable": sum(row["status"] == "unavailable" for row in rows),
        "fields": {
            field: {
                "correct": sum(
                    row["actual"][field] == row["expected"][field] for row in rows
                ),
                "incorrect_accepted": sum(
                    row["actual"][field] is not None
                    and row["actual"][field] != row["expected"][field]
                    for row in rows
                ),
                "missing": sum(row["actual"][field] is None for row in rows),
            }
            for field in ("pulse_rate", "oxygen_saturation")
        },
        "results": rows,
    }


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("manifest", type=Path)
    args = parser.parse_args()
    print(json.dumps(evaluate(args.manifest), indent=2))
