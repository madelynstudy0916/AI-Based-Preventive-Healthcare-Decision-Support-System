# Blood pressure scanning: setup and verified limits

Choose a photo in the existing Blood Pressure form, inspect the preview, then
click Scan. SYS and DIA fill `value_primary` and `value_secondary` directly.
Review/edit both fields and use the existing Save measurement button. Scanning
does not submit the form or save a record. Failed scans preserve entered values.

## Blood-pressure entry policy and high-reading guidance

All new or updated blood-pressure records require systolic 60–260 mmHg and
diastolic 40–215 mmHg, inclusive, with no more than two decimal places and
systolic strictly greater than diastolic. These are device-derived CarePulse
entry limits based on the OMRON HEM-7360-E specification, not universal
physiological limits, clinical normal ranges or evidence that a reading is
healthy. The backend enforces the policy independently of JavaScript. Existing
historical readings are not changed unless an update is submitted.

For values above 180 systolic or above 120 diastolic, the form shows separate
guidance even when an entry-range error is also present. The reading can be
saved if it meets the entry rules, and the same guidance remains visible after
saving. Users with concerning symptoms are told to seek emergency help now;
otherwise the guidance recommends waiting at least one minute, measuring
again, and promptly contacting a healthcare professional if it remains very
high. This is informational guidance, not a diagnosis.
The symptom and remeasurement guidance follows the
[American Heart Association emergency guidance (2025)](https://www.heart.org/en/health-topics/high-blood-pressure/understanding-blood-pressure-readings/when-to-call-911-for-high-blood-pressure).

The revision points are `App\Support\BloodPressureEntryPolicy` and
`resources/js/blood-pressure-policy.js`. Device source:
[OMRON HEM-7360-E instruction manual (2022)](https://www.omron-healthcare.com/storage/im-hem-7360-e-en-06-01-2022.pdf).

## Pulse extraction and general recognition update — 22 November 2026

The missing-pulse issue was reproduced on real `reading_018.jpg` (126/78/96).
The old segment reader rejected the faint pulse glyphs and returned 126/78/null
as soon as SYS/DIA were available, before the existing EasyOCR reader could
recover Pulse. Laravel and JavaScript already forwarded and displayed valid
integer pulse values correctly. Neither production frontend nor Laravel
service/controller needed changes for this repair.

Development testing also showed that fixed crops, rigid segment probes, pulse
icons, tilt and clipped small digits caused low complete-reading acceptance.
The pipeline now uses the MIT-licensed
[BP Log display parser and synthetic-trained digit model](https://github.com/chakib-belgaid/bp-tracker/tree/ba4701e3e72767d096b48fb1b3277664a58b0138),
with conservative CarePulse guards. It locates backlit displays, normalises
local illumination, deskews, identifies numeric rows and classifies their digit
cells. See `ML/vendor/bp_display/README.md`, `LICENSE` and `provenance.json` for
the pinned source, asset hashes and local changes.

Two analysis resolutions must agree. Every accepted classifier digit must
match any complete segment pattern. Low-score digits, conflicting primary
readings, ambiguous icons, missing digits and multi-digit leading-zero groups
are rejected. A real final 1 is no longer deleted merely because its row ends
slightly beyond the other row. Existing strong OpenCV primary readings are
checked for disagreement. Threshold retries based on finding a medically
plausible number are disabled. Inference receives pixels, never filenames,
expected readings or dataset labels. No model was retrained.

The existing strict reader remains available if Node is missing or times out.
When that reader accepts SYS/DIA but cannot read Pulse, a Pulse-only EasyOCR
fallback checks native/enhanced/enlarged crops with consistent high-score
results. Contradictory candidates keep Pulse null. SYS/DIA are preserved.
The normal Flask JSON contract and all persistence remain unchanged.

### Frozen-policy evaluation

Only the original dev split was used to develop the wrapper and gates. The
original test split was then evaluated with the frozen implementation. The
upstream model was trained on synthetic digits; its author used the real dev
split for checkpoint selection and generator development. These results are
from one monitor and are not an independent multi-monitor validation.

| Reading split | Images | All three correct | BP-only, Pulse null | Rejected | Incorrect accepted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Development | 29 | 19 (65.5%) | 5 | 5 (17.2%) | 0 |
| Held-out test | 26 | 17 (65.4%) | 5 | 4 (15.4%) | 0 |

Correct SYS/DIA were returned for 22/26 test images (84.6%). Complete three-value
extraction was unavailable for 9/26 (34.6%), including the five BP-only results.
A saved pre-change module was evaluated against the same 26 files: two complete
correct readings (7.7%), one BP-only reading, 23 rejected, zero incorrect
accepted readings. Its source hash is recorded in the test report.

On isolated original test digit crops, classifier top-1 was 186/187 (99.5%):
1 was correct in 46/47 cases (one rejected as non-digit), 2 in 19/19, 7 in 22/22,
and 8 in 21/21. The stricter classifier-only score gate accepted 161/187 crops,
with zero incorrect accepted digits. These isolated-crop figures do not measure
screen location, row segmentation or complete-reading accuracy. The old digit
rule on Otsu-binarised published ink crops was correct on 120/187 (64.2%).

Aggregate metrics, per-image extraction results and the digit confusion matrix
are in `ML/results/bp_ocr_test_evaluation.json`; development aggregates are in
`ML/results/bp_ocr_dev_evaluation.json`. Dataset files and splits are unchanged.
No expected measurement combinations influence inference.

### End-to-end pulse checks

These real development photos were sent as image bytes directly to current
Flask on an isolated local test port, through the real Laravel forwarding
service using an in-memory test database, and through browser upload/autofill:

| Photo | Actual SYS | Actual DIA | Actual Pulse | Flask / Laravel / fields |
| --- | ---: | ---: | ---: | --- |
| reading_002.jpg | 129 | 75 | 82 | All three matched |
| reading_018.jpg | 126 | 78 | 96 | All three matched |
| reading_014.jpg | 152 | 83 | 102 | All three matched |

For `reading_018.jpg`, actual Flask HTTP 200 returned:

```json
{"success":true,"systolic":126,"diastolic":78,"pulse":96,"needs_review":true}
```

The browser checked current Pulse values, allowed manual edits, preserved
asynchronous edit protection and submitted neither Pulse nor review data.
Check Reading also handled the real three-digit Pulse 102 with its existing
reference rules. No measurement was saved during any OCR request. Existing Save
tests continued storing only the existing BP data and metadata.

### Shared runtime and reproduction

Use the existing Node installation used for the frontend build (`node --version`;
tested here with Node 24.21.0). It must be on the Flask process's PATH. No npm or
Python package changes are needed for this update. The small reader and model
are shipped locally under `ML/vendor/bp_display/`. Uploaded pixels travel to a
bounded local child process on stdin; no photos are written or sent externally.
Restart Flask on port 5001 after updating source so it loads the new pipeline.

```powershell
node --version
$env:OMP_NUM_THREADS='2'
$env:MKL_NUM_THREADS='2'
$env:BP_OCR_REAL_PHOTO_TESTS='1'
.venv/Scripts/python.exe -B -m unittest ML.test_blood_pressure_ocr ML.test_blood_pressure_ocr_http ML.test_bp_display_reader ML.test_evaluate_bp_ocr -v
.venv/Scripts/python.exe -B ML/evaluate_bp_ocr.py --dataset-dir ML/data/bp-monitor-seven-segment --split test --digits --report ML/results/bp_ocr_test_evaluation.json
```

The evaluator also accepts `--baseline-module <saved-before.py>` for a
like-for-like pre-change comparison. In `web`, the existing real-image Laravel
and browser checks below can use another photo with explicit test ground truth:

```powershell
$env:BP_REAL_IMAGE=(Resolve-Path '../ML/data/bp-monitor-seven-segment/readings/dev/reading_018.jpg').Path
$env:BP_REAL_EXPECTED_JSON='{"systolic":126,"diastolic":78,"pulse":96}'
```

`BP_REAL_CASES_JSON` optionally contains a list of `{image, expected}` test cases
for exercising multiple genuine photos in the same Laravel/browser run. These
variables are test assertions and are not read by production OCR inference.

### Remaining verification boundary

The earlier 118/78/70 photo and the 128/78 screenshot cannot be matched to a
common source image. Their descriptions establish no transcription error.
Generated 118/78/70 and other combinations protect logic regressions only.

**A reliable Omron-specific demonstration remains unverified.** The available
real dataset is from one backlit monitor and does not identify it as Omron M3
Comfort. The automatic display locator has been tested on that dataset; gray,
non-backlit screens, strong glare and large perspective changes need separate
verification. Tight, upright full-LCD framing remains the recommended input.
For target verification, use genuine Omron photos with several distinct
readings, 1/2/7/8 glyphs, two- and three-digit pulse, and varied lighting/framing,
with each displayed value independently checked. Avoid using those verification
photos for tuning. The observed zero incorrect accepted readings in 26 test
photos is not a guarantee for new devices or photographs.

The live forwarding/browser checks were also repeated on the configured port
5001 after restarting the verified project Flask process with its existing
environment. `/health` remained HTTP 200 with `cdc_ready: true`.

Files changed in this recognition update:

- `ML/blood_pressure_ocr.py`, `ML/bp_display_reader.py`.
- `ML/vendor/bp_display/`: parser, classifier, weights, local adapter, licence,
  provenance and integration notes.
- `ML/evaluate_bp_ocr.py`, `ML/results/bp_ocr_dev_evaluation.json`,
  `ML/results/bp_ocr_test_evaluation.json`.
- `ML/test_blood_pressure_ocr.py`, `ML/test_blood_pressure_ocr_http.py`,
  `ML/test_bp_display_reader.py`, `ML/test_evaluate_bp_ocr.py`.
- `web/tests/Feature/BloodPressureOcrTest.php`,
  `web/tests/Frontend/blood-pressure-ocr.browser.test.mjs`.
- This document and `ML/tests/blood_pressure_ocr/README.md`.

Production `ML/app.py`, Laravel controller/model/service, JS, Blade, requirements,
Save validation and Check Reading rules are unchanged from this update's
baseline; earlier uncommitted work is preserved. No commit or push was made.

## Temporary pulse and reading review — 22 November 2026

The Blood Pressure form now also shows the OCR pulse, when available, in an
editable optional `bp_ocr_pulse` input. A successful scan without pulse leaves
that input blank; failed scans preserve manually entered values. It has no
`name` attribute and is never submitted, saved or used to create a Heart Rate
record. Its text input allows even an invalid optional entry to remain without
blocking the existing Save operation.

Check Reading runs entirely in the browser. It checks SYS/DIA against the
existing form's numeric limits and compares a valid optional pulse with the
American Heart Association's adult resting reference: below 60, 60–100
inclusive, or above 100 bpm. Missing pulse has no comparison; invalid or
incomplete entries are not classified. This is an informational comparison,
not a blood pressure classification, diagnosis or measurement-quality test.

The compact review includes reminders about resting and positioning, and
distinguishes correcting an OCR digit from taking a new physical measurement.
Editing SYS, DIA or pulse, or applying new OCR values, hides the old review
until Check Reading is clicked again. Checking is optional and does not change
Save, validation, history, trends or reports. No API, storage, dependencies,
Python changes or recognition-model changes are needed for this enhancement.

The guidance is based on the AHA's
[adult pulse reference](https://www.heart.org/en/health-topics/high-blood-pressure/the-facts-about-high-blood-pressure/all-about-heart-rate-pulse)
and [home monitoring instructions](https://www.heart.org/en/health-topics/high-blood-pressure/understanding-blood-pressure-readings/monitoring-your-blood-pressure-at-home),
checked on 22 November 2026. Browser tests below include pulse boundaries,
invalid/empty entries, review invalidation, pulse edit races and checking that
the submitted FormData contains neither pulse nor review data.

## Setup for both developers

Run from the repository root in PowerShell. Tested with Python 3.14.5 and PHP
8.4.26. OCR runtime versions are pinned in `ML/requirements.txt`; existing
prediction dependency versions are unchanged. Reuse the existing environment.

```powershell
if (!(Test-Path .venv/Scripts/python.exe)) { py -3.14 -m venv .venv }
.venv/Scripts/python.exe -m pip install -r ML/requirements.txt
.venv/Scripts/python.exe -m pip check
.venv/Scripts/python.exe -c "import sys; sys.path.insert(0, 'ML'); from blood_pressure_ocr import _get_reader; _get_reader()"
.venv/Scripts/python.exe ML/app.py
```

Reader initialisation downloads the existing EasyOCR pretrained English weights
to its normal local cache. This can take several minutes on first use. Images
are processed locally and are never sent to the download service. Subsequent
scans use cached weights. No custom model is trained. OpenCV can read supported
clear displays even if EasyOCR is unavailable.

Keep `ML_API_URL=http://127.0.0.1:5001` in `web/.env`. In a second terminal:

```powershell
Set-Location web
composer install
npm ci
npm run build
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Restart the existing Flask process after updating source/packages. `/health`
alone does not check OCR dependencies or pretrained weights. Both developers
need the packages and their own local weight cache. This fix needs no schema
changes or application database migrations.

## Confirmed defects and changes

- The old frontend required a separate Use these readings step. Results now
  fill the actual editable fields and dispatch input/change events.
- This checkout's environment lacked Pillow, OpenCV and EasyOCR despite Flask
  starting successfully.
- Fixed image-relative bands could include the clock or clip digits. Local
  background masks now locate three stacked numeric rows on tightly framed
  displays before trying the existing fallback readers.
- Padding every digit shifted narrow LCD segment probes. Only a narrow 1 now
  receives a right-aligned analysis cell. Supported forms of 7 are accepted
  only when every uncertain pattern means the same digit.
- Expected digit counts no longer discard leading digits (197 must not become
  97). Conflicting threshold votes are rejected. Incomplete parser outputs are
  no longer combined into an invented complete reading.
- Pulse is optional; missing/malformed pulse cannot block valid SYS/DIA.
- In-flight responses cannot overwrite readings edited during scanning or
  apply after another photo is selected. Errors/timeouts preserve entries.

The supported assumption is an upright, tightly framed LCD with SYS above DIA
and pulse below, with the numeric group on the right. Full-device LCD detection,
large perspective distortion, obscured digits and other monitor layouts are
not reliably supported. A missing whole digit or broken segment resembling a
different valid digit cannot always be identified from pixels alone. Users
must compare the autofilled readings with their photo.

## Actual results — 21 November 2026

The optional local dataset is
[chakibmed/bp-monitor-seven-segment](https://huggingface.co/datasets/chakibmed/bp-monitor-seven-segment).
Files and original dev/test separation are unchanged and ignored by Git. Only
dev images were used for tuning. No digit recogniser was trained. The original
OpenCV-only reader rejected 29/29 dev images; the updated OpenCV-only reader
accepted six, all with correct SYS/DIA.

The final pipeline, including installed/cached EasyOCR, produced:

| Split | Images | Correct SYS/DIA returned | Rejected | Incorrect SYS/DIA returned |
| --- | ---: | ---: | ---: | ---: |
| Development | 29 | 6 | 23 | 0 |
| Held-out test | 26 | 3 (11.5%) | 23 (88.5%) | 0 |

Only two accepted readings in each split had all three fields correct/present;
pulse is optional. Visual inspection confirmed SYS/DIA 129/75, 120/73 and
137/74 in dev photos `reading_002.jpg`, `reading_007.jpg`, `reading_023.jpg`.
A browser uploaded `reading_002.jpg` to real local Flask and received 129/75 in
the existing editable fields. A separate Laravel test forwarded that same real
photo and confirmed no measurement was saved. Browser tests use rendered Blade
fixtures; persistence is verified separately with in-memory SQLite, not through
a logged-in production browser session.

**Coverage is low; general monitor OCR reliability has not been demonstrated.**
The dataset contains one monitor and does not identify it as Omron M3 Comfort.
No verified real Omron M3 Comfort photos are available here, so target-model
accuracy remains unverified. Real target-monitor acceptance testing is still
required; generated Omron-style fixtures passing does not establish accuracy.

## Reproduce verification

From the repository root:

```powershell
.venv/Scripts/python.exe -B -m unittest ML.test_blood_pressure_ocr ML.test_blood_pressure_ocr_http -v
$env:OMP_NUM_THREADS='2'
$env:MKL_NUM_THREADS='2'
.venv/Scripts/python.exe -B ML/evaluate_bp_ocr.py --dataset-dir ML/data/bp-monitor-seven-segment --split test
Set-Location web
php artisan test --compact --filter=BloodPressureOcrTest
php artisan test --compact --filter=HealthMeasurementTest
php artisan test --compact --filter=MyHealthConsolidationTest
npm run build
```

The Python suite covers real decoding, corrupt/unsupported files, EXIF rotation,
missing digits, wrong layouts, conflicting readings, synthetic regressions,
optional real dev photos and Flask runtime errors. Laravel tests cover access,
multipart forwarding, validation, service errors, optional pulse, no scan
persistence and the existing Save behavior. PHPUnit uses in-memory SQLite.

For real-photo Laravel and Chrome checks, start Flask, then run from `web`:

```powershell
$env:BP_REAL_IMAGE=(Resolve-Path '../ML/data/bp-monitor-seven-segment/readings/dev/reading_002.jpg').Path
$env:BP_FLASK_URL='http://127.0.0.1:5001'
$env:BP_BROWSER_FIXTURES=Join-Path $env:TEMP 'carepulse-bp-fixtures'
php artisan test --compact --filter=BloodPressureOcrTest
$bpTools=Join-Path $env:TEMP 'carepulse-bp-browser-tools'
npm install --prefix $bpTools playwright --no-audit --no-fund
$env:PLAYWRIGHT_MODULE=Join-Path $bpTools 'node_modules/playwright/index.mjs'
node --test tests/Frontend/blood-pressure-ocr.browser.test.mjs
```

Chrome must be installed. The real-photo assertion expects `reading_002.jpg`
(129/75). Browser checks cover preview, autofill/events, editable inputs, invalid
and oversized files, failed responses, edits during scanning, photo replacement,
unrelated forms and submission only through Save. Without the real-image/service
variables they use mock OCR responses for UI behavior. The test runner stays
outside application dependencies.

Additional consented, non-identifiable target photos and their manifest belong
in ignored `ML/tests/blood_pressure_ocr/local/`. See the evaluation folder's
README for CSV format. Do not commit sensitive photos, local caches, environments
or downloaded datasets. Debugging (`APP_ENV=local`, `BP_OCR_DEBUG=1`) can log
readings and write ignored `ML/debug/` images; keep it disabled normally. The
stacked-row fast path returns before the legacy debug stages.
