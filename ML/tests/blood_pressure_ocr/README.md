# Blood pressure OCR evaluation set

Keep only consented, non-identifiable monitor-display photos in this local
folder. Do not include faces, names, room backgrounds, or other unnecessary
personal details. Photos are processed by the local Flask service and are not
uploaded to persistent storage by CarePulse.

For each manually verified image, add one CSV row to `manifest.csv`:

```csv
filename,systolic,diastolic,pulse
monitor-001.jpg,121,78,74
monitor-002.png,132,82,71
```

Run `python ML/evaluate_bp_ocr.py`. It reports field-level extraction accuracy,
exact full-reading accuracy, and unreadable/failure rate. A blank pulse cell is
allowed when the monitor does not display pulse. These are OCR extraction
metrics, not clinical accuracy. Keep sensitive photos and their manifest out of
version control unless each participant has consented to sharing them.

The initial mapping targets the common Omron M3 Comfort result layout. The
seven-segment fallback assumes the uploaded image is tightly framed around the
LCD and selects SYS, DIA, and PULSE areas by relative position; it does not yet
find the LCD inside a full-device photograph. EasyOCR is tried first, then a
strict seven-segment template recognizer. It does not claim support for all
monitor models. Compare actual results with a manually verified dataset before
drawing FYP conclusions.

For local-only debugging, start Flask with `APP_ENV=local` and
`BP_OCR_DEBUG=1`. The service logs raw OCR text, confidence, bounding boxes,
parsed candidates, final candidates, and rejection reasons. It writes
overwritable intermediate images to `ML/debug/`, which is ignored by Git.
Keep debug mode disabled for normal use because logs contain displayed health
readings.

Recognizer unit tests use generated seven-segment masks, not captured patient
photos. They verify the template and field-region logic but are not an OCR
accuracy benchmark.
