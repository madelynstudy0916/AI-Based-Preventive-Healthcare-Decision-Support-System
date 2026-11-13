"""Explicit source acquisition; never imported by a web request."""
from __future__ import annotations

import hashlib
import json
import shutil
import urllib.error
import urllib.request
import zipfile
from datetime import datetime, timezone
from pathlib import Path

BASE = Path(__file__).resolve().parent
ROOT = BASE.parents[1]
RAW = BASE / "data" / "raw"
PROCESSED = BASE / "data" / "processed"
VERSION = "brfss2015-lifestyle-v1.0.0"
RESULTS = BASE / "results" / VERSION
URLS = {
    "LLCP2015XPT.zip": "https://www.cdc.gov/brfss/annual_data/2015/files/LLCP2015XPT.zip",
    "diabetes_012_health_indicators_BRFSS2015.csv": "https://huggingface.co/datasets/jason1966/alexteboul_diabetes-health-indicators-dataset/resolve/4a3870447f360a84c4b56f681c6d9db0693f8407/diabetes_012_health_indicators_BRFSS2015.csv",
    "author_notebook_response.json": "https://www.kaggle.com/api/v1/kernels/pull/alexteboul/diabetes-health-indicators-dataset-notebook",
}
FALLBACKS = {"LLCP2015XPT.zip": "https://stillhere.ai-ministries.com/data/brfss/LLCP2015XPT.zip"}
EXPECTED = {
    "LLCP2015XPT.zip": "38bfd48c64b99328c67feac36cedfff6f2991d49e89c4ffd549083cb626764f0",
    "diabetes_012_health_indicators_BRFSS2015.csv": "a971809d0786d2d7d7f6070f83dfe8af9d860ea33a79e0e2701c8a49f78f9861",
}


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def save_json(path: Path, value: dict) -> None:
    """Preserve existing research results; a new run needs a new version directory."""
    path.parent.mkdir(parents=True, exist_ok=True)
    encoded = json.dumps(value, indent=2, allow_nan=False, ensure_ascii=False) + "\n"
    with path.open("x", encoding="utf-8") as stream:
        stream.write(encoded)


def acquire() -> None:
    RAW.mkdir(parents=True, exist_ok=True)
    manifest_path = RAW / "sources.json"
    existing = json.loads(manifest_path.read_text()) if manifest_path.exists() else {}
    manifest = {}
    for filename, url in URLS.items():
        target = RAW / filename
        transport = "pre-existing local source; acquisition resumed"
        if not target.exists():
            transport = url
            temporary = target.with_suffix(target.suffix + ".part")
            print(f"Downloading {filename}", flush=True)
            request = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0 CarePulse-FYP"})
            try:
                response = urllib.request.urlopen(request, timeout=120)
            except urllib.error.HTTPError:
                if filename not in FALLBACKS:
                    raise
                transport = FALLBACKS[filename]
                print(f"Direct source unavailable; using recorded archive: {transport}", flush=True)
                response = urllib.request.urlopen(transport, timeout=120)
            with response, temporary.open("wb") as output:
                shutil.copyfileobj(response, output, length=1024 * 1024)
            if filename in EXPECTED and sha256(temporary) != EXPECTED[filename]:
                raise ValueError(f"Source checksum differs from pinned archival manifest: {filename}")
            if filename.endswith(".zip"):
                with zipfile.ZipFile(temporary) as archive:
                    if archive.testzip() is not None:
                        raise ValueError(f"Corrupt source archive: {filename}")
            temporary.rename(target)
        fingerprint = sha256(target)
        if filename in EXPECTED and fingerprint != EXPECTED[filename]:
            raise ValueError(f"Source checksum differs from pinned manifest: {filename}")
        if filename in existing and existing[filename]["sha256"] != fingerprint:
            raise ValueError(f"Previously acquired source changed: {filename}")
        manifest[filename] = existing.get(filename, {
            "url": url, "transport_url": transport, "sha256": fingerprint, "bytes": target.stat().st_size,
            "acquired_at_utc": datetime.now(timezone.utc).isoformat(),
        })
        print(f"Verified {filename}: {fingerprint}", flush=True)
    if not manifest_path.exists():
        save_json(manifest_path, manifest)
    xpt = RAW / "LLCP2015.XPT"
    if not xpt.exists():
        with zipfile.ZipFile(RAW / "LLCP2015XPT.zip") as archive:
            matches = [name for name in archive.namelist() if name.strip().upper().endswith(".XPT")]
            if len(matches) != 1:
                raise ValueError("Expected one original CDC XPT member.")
            with archive.open(matches[0]) as source, xpt.open("xb") as output:
                shutil.copyfileobj(source, output, length=1024 * 1024)
    print(f"Official XPT ready: {xpt.stat().st_size} bytes", flush=True)


if __name__ == "__main__":
    acquire()
