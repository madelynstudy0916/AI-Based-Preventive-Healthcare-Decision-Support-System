# CarePulse oximeter OCR correction

Implementation and verification report - 30 November 2026.

## Final scope

My Health -> Add Health Update -> Heart Rate offers photo upload, preview,
Scan, editable Heart Rate and an editable optional SpO2 review field. Only
Heart Rate is submitted and saved. The SpO2 input has no `name` attribute.
The separate-save checkbox and paired transaction were removed. Obsolete
SpO2/checkbox fields in a forged or stale submission are ignored rather than
creating another record. The existing Heart Rate save, date/time, context,
notes, history, trends and reports retain their original behaviour.

`HealthMeasurement::TYPES` again contains the original four recordable types.
There is no standalone SpO2 creation workflow, latest-summary card, trend or
new report feature. Historical oxygen labels/units, history filtering and edit
validation remain compatible with any already-existing records. No records,
tables or columns were deleted. No feature migration was created or rolled
back. A read-only live database check found zero existing oxygen records on
this workstation; an isolated test proves historical records are preserved.

## Confirmed failures before the correction

The exact four source files were found in the user's Downloads directory,
visually checked against the supplied images, and copied without modification
into `ML/tests/oximeter/local/`. Photos and diagnostic crops are ignored by Git;
only the development manifest and textual test results are shareable artifacts.

Each original was posted to the then-current `/ocr/oximeter` Flask endpoint
before recognition changes. All four uploads reached Flask, decoded, and
returned HTTP 422 with this actual JSON:

```json
{"success":false,"message":"Could not read the labelled display. Try a sharp, tightly cropped photo with both labels visible, or enter the values manually."}
```

The old screen locator returned the full working image for every reference;
it did not find the required unique dark quadrilateral. Quarter turns were
tried, but the arbitrary diagonal tilt was not corrected. Raw OCR tracing
confirmed these further failures:

| Source file | Raw first-pass observations | Confirmed rejection/failure |
| --- | --- | --- |
| `1_61wjDvbIGDL_desktop.webp` | `SpOz%`, `PR`, `bpm`, correct `96`, `73`, plus `PI%` and `10.5` | Exact label parser rejected `SpOz`; mapper expected numbers beside labels rather than below them. |
| `s-l1600.webp` | `%SpOz`, `PRbpm`, correct `97`, `77`, plus `3.0` | Same label and label-to-number geometry mismatch. |
| `images (3).jpg` | `SpOz`, `PR`, `bpm`, correct `98`, `86` | Same mismatch; the full-frame `98` score also fell below the old filter. The yellow graph bar complicated an unmasked crop. |
| `2685477353_max.jpg` | `#SpOz`, `PRbpm`, incorrect merged `618`, no reliable PR | Side-by-side layout was rejected. Labels and digits have different orientations; straightening the labels still leaves the digits sideways. A graphical bar also merged with digit recognition. |

Thus the failure was not missing upload bytes or evidence that a new model was
needed. The previous assumptions about labels, localisation and geometry were
incompatible with the supplied photographs. Before-change live-browser network
tracing was not captured; the recorded endpoint returned no successful values
for the browser to populate. After-change real browser uploads were verified.

## Recognition method selected

The isolated reader remains `ML/oximeter_ocr.py`. Canonical endpoint:
`POST /ocr/pulse-oximeter`; `/ocr/oximeter` remains a compatibility alias.
Laravel forwards through its existing protected `/my-health/oximeter-ocr` route.
No Blood Pressure route or response contract was changed.

1. Decode JPEG, PNG or WEBP, validate the existing 2 MiB/24-million-pixel limits,
   apply EXIF orientation, and bound the working image to 1200 pixels.
2. Run the existing generic pretrained English text recognizer to find both
   measurement labels. Accept narrow observed OCR label aliases such as
   `SpOz` for `SpO2`; numeric characters are never rewritten that way.
3. Derive diagonal tilt from label quadrilaterals, rotate without clipping,
   and derive relative value regions beneath each identified label. Support
   stacked and side-by-side layouts; PR need not be the lower number.
4. Use local foreground components, relative size/alignment and colour
   coherence to separate digit groups from label tails and graphical bars.
   Colour assists segmentation, but never decides which measurement a value is.
   PI labels bound excluded regions; decimal perfusion-index text is not mapped
   to PR. Preserve native glyph edges while masking identified distractors.
5. Recognize isolated numeric regions on native and contrast-enhanced pixels.
   Both readings must agree with sufficient text scores. A strong label-aligned
   PR is retained when oxygen is missing. Independent numeric quarter turns
   require consistent field orientation and reject competing candidates.
6. Correct a whole-image half turn together with its labels. Do not retry a
   half turn on digits alone: upside-down glyphs can confidently form different
   numbers. Component count and shape also guard against a multi-digit region
   collapsing to a single recognized glyph.
7. Apply integer formatting bounds only after assigning fields/orientation.
   PR is 1-400; SpO2 is 1-100. These are input-format guards, not clinical rules
   or proof of accuracy. Missing/ambiguous fields stay missing.

The generic OCR runtime and existing libraries were sufficient for these
references after localisation and segmentation fixes. No BP-trained digit
model was called, no weights were replaced, no new runtime dependency was
added, and no model was trained. Four product images are not adequate data for
meaningful supervised training or held-out performance claims.

## Actual before-and-after development acceptance results

| Source file | Before | After Flask JSON fields | Laravel forwarding | Browser editable autofill | Saved indicator |
| --- | --- | --- | --- | --- | --- |
| `1_61wjDvbIGDL_desktop.webp` | 422, rejected | 200: SpO2 96, PR 73 | Passed | 96 / 73, passed | Heart Rate only |
| `s-l1600.webp` | 422, rejected | 200: SpO2 97, PR 77 | Passed | 97 / 77, passed | Heart Rate only |
| `images (3).jpg` | 422, rejected | 200: SpO2 98, PR 86 | Passed | 98 / 86, passed | Heart Rate only |
| `2685477353_max.jpg` | 422, rejected | 200: SpO2 98, PR 75 | Passed | 98 / 75, passed | Heart Rate only |

Every successful response also contains `success: true` and `needs_review: true`.
The recorded responses and image/source provenance are in
`ML/results/oximeter_development_acceptance.json`.

All four original references and a 90-degree-rotated copy of each passed through
the actual Flask reader. The Laravel acceptance test separately forwarded all
four originals over real HTTP, verified that scanning changed no database
records, manually corrected PR, saved through the existing controller and
asserted exactly four Heart Rate records and no oxygen record. Browser tests
used actual rendered Blade with a local HTTP proxy to the running Flask reader:
all four originals populated both fields, both remained editable, scan did not
submit Save, and submitted form data contained neither SpO2 nor the obsolete
checkbox. Browser and Laravel forwarding were tested separately, not presented
as one authenticated production browser session. All database writes were to
isolated SQLite memory databases, not the user's live database.

This is **4/4 development acceptance**, not a held-out accuracy estimate.
No additional independently labelled, unseen oximeter photographs were
available. Product photographs and transformed copies do not establish
real-world or clinical reliability.

## Tests and regression protection

- Oximeter Python tests: **15 passed**, including real original/reference
  rotation checks, labels, geometry, partial results, contradictory orientation,
  malformed uploads, unavailable runtime, blank input and evaluator accounting.
- Oximeter Laravel test class: **11 passed**, run against real Flask, including the
  four-photo forwarding/save test. It verifies ownership/time, unchanged Heart
  Rate save, forged obsolete flags, disabled standalone creation and retained
  historical records. No automatic saving occurred.
- Chrome interaction test: **passed**, with actual HTTP OCR for all four photos,
  manual edits and SpO2 submission exclusion. Stubbed failure/race cases also
  passed, including unavailable service, changed entries while scanning,
  partial reads and invalid files. Responsive checks passed at
  320/390/768/1024/1440 pixels, dark theme and 200% zoom.
- Wider Laravel regression selection: **232 tests: 228 passed, 1 failed,
  3 skipped**, 2076 assertions. Covers health records/calendar/trends, reports,
  My Health, dashboard/home, CDC prediction, recommendations, education and
  measurement guides. The failure is the already-known dashboard assertion in
  `HealthIndicatorTrendTest` expecting "Latest health measurements" after
  pre-existing dashboard work removed it. Skips were optional live OCR/CDC
  tests; the oximeter live-forwarding test was run separately and passed.
- Blood Pressure Python regressions **before**: 43 tests, 41 passed, 2 optional
  photo tests skipped. **After**: 43 tests, 42 passed, 1 skipped, with the
  existing real `reading_018.jpg` regression enabled and passing (126/78/96).
- Blood Pressure Laravel regressions **before and after**: 13 tests, 12 passed,
  1 optional live-photo test skipped. Blood Pressure JS rules: **4 passed**
  both before and after.
- Existing BP browser suite **before and after**: identical five wording
  assertion failures plus the parent test failure; 20 passing test entries.
  No new failure appeared. These pre-existing failures were not hidden by
  modifying BP tests or review wording.
- All **12 protected BP file hashes match** their pre-work hashes, including
  reader implementations, vendor assets, JS, forwarding service and browser
  test. The BP sections of the shared Blade form and existing route/method
  were left intact. There is no detected new Blood Pressure regression.
- Production frontend build and targeted Pint: **passed**. No runtime dependency
  manifest, notification, CDC model, recommendation/education module, report
  generator/PDF layout, authentication/admin or dashboard source was edited by
  this correction. Existing unrelated work in those files was preserved.

The complete repository test suite was not run. The remaining existing test
failures are reported above; this is not a claim that every repository test is
green.

## Files involved in the isolated feature/correction

- `.gitignore`: ignore local reference photos and diagnostic crops.
- `ML/oximeter_ocr.py`: label-derived crops, tilt correction, isolated digit
  segmentation/recognition, orientation/partial-result guards and optional
  in-process diagnostic trace.
- `ML/oximeter_api.py`: isolated canonical endpoint and compatibility alias.
- `ML/app.py`: retains only isolated oximeter blueprint registration.
- `ML/evaluate_oximeter_ocr.py`: existing labelled-photo evaluation helper;
  no training or model selection.
- `ML/test_oximeter_ocr.py`, `ML/tests/oximeter/manifest.csv` and
  `ML/results/oximeter_development_acceptance.json`: regression/development
  acceptance inputs and factual receipts; photographs are not redistributed.
- `web/app/Services/OximeterOcrService.php`: canonical endpoint forwarding.
- `web/app/Http/Controllers/HealthMeasurementController.php`: remove paired
  persistence; retain the isolated scan method and compatible historical edits.
- `web/app/Models/HealthMeasurement.php`: original four active types; legacy
  oxygen labels/units retained only for historical compatibility.
- `web/app/Http/Controllers/HealthRecordController.php`: consistent historical
  type filtering without enabling new oxygen creation.
- `web/resources/views/components/health-update-form.blade.php` and
  `oximeter-scanner.blade.php`: review-only oxygen input, no save checkbox,
  original Heart Rate controls and explanatory text.
- `web/resources/js/oximeter-ocr.js`: independent temporary autofill and async
  protection without persistence/confirmation controls.
- `web/resources/js/app.js` and `web/routes/web.php`: retain the isolated module
  import and protected oximeter route, preserving other existing changes.
- `web/tests/Feature/OximeterTest.php` and
  `web/tests/Frontend/oximeter-ocr.browser.test.mjs`: corrected scope and actual
  photo forwarding/autofill coverage.
- `docs/oximeter-ocr.md`: this report replaces the earlier persistence/trend scope.

Earlier oxygen-specific changes to measurement guidance and calendar/type tests
were restored to the original four-type expectations. Unrelated edits in those
files were preserved.

## Shared setup and reproduction

No migration or new application dependencies are required. Both developers use
existing `ML/requirements.txt` and the existing Laravel/Vite setup. Restart the
existing Flask process so the new reader and endpoint are loaded:

```powershell
# Repository root; use the existing virtual environment.
.\.venv\Scripts\python.exe ML/app.py
# Another terminal:
cd web
npm run build
```

The normal `ML_API_URL` remains the existing loopback Flask URL (default
`http://127.0.0.1:5001`). Tests used a separate local Flask instance on port 5017;
no `.env` settings were changed. Existing model weights must be available to
EasyOCR; its usual first-run weight download behaviour is unchanged.

For development acceptance, place the four exact source files in
`ML/tests/oximeter/local/` with the manifest's filenames. From the repository
root:

```powershell
$env:PYTHONDONTWRITEBYTECODE = '1'
$env:OXIMETER_PHOTO_TESTS = '1'
.\.venv\Scripts\python.exe -m unittest ML.test_oximeter_ocr
.\.venv\Scripts\python.exe ML/evaluate_oximeter_ocr.py ML/tests/oximeter/manifest.csv
```

For real forwarding/browser checks, run a separate test server:

```powershell
cd ML
..\.venv\Scripts\python.exe -m flask --app app run --host 127.0.0.1 --port 5017 --no-reload
```

Then in another terminal at `web/`:

```powershell
$env:OXIMETER_PHOTO_DIR = [IO.Path]::GetFullPath('../ML/tests/oximeter/local')
$env:OXIMETER_FLASK_URL = 'http://127.0.0.1:5017'
$env:OXIMETER_BROWSER_FIXTURES = Join-Path ([IO.Path]::GetTempPath()) 'carepulse-oximeter-fixtures'
php vendor/bin/phpunit --bootstrap tests/bootstrap-notifications.php tests/Feature/OximeterTest.php
# Use your existing Playwright installation; do not add it to runtime dependencies.
# Set PLAYWRIGHT_MODULE to its index.mjs when it is outside normal module resolution.
node --test tests/Frontend/oximeter-ocr.browser.test.mjs
```

## Remaining limits and Git state

Both labels must be legible. Monochrome/unfamiliar layouts, missing labels,
severe perspective, glare, blur, occlusion and incomplete glyphs can fail or
return a partial reading. Both text variants use the same pretrained recognizer;
agreement does not establish statistical independence or clinical confidence.
Users must verify values against their physical device. No diagnosis, health
status, medication recommendation or risk score is generated.

Future recognition evaluation needs independently checked photographs of actual
devices, varied values and capture conditions, with development and final test
photos separated. No unseen-photo accuracy, certification or model-training
result is claimed here.

Work is on `feature/fix-oximeter-ocr-review-only`, branched from the existing
uncommitted worktree to preserve it. Nothing was committed, pushed, merged,
deployed or sent to another person. Test servers were isolated from the user's
normal Flask process and are stopped after verification.
