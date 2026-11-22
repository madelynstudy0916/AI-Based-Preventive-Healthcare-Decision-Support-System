# Blood pressure OCR evaluation set

See [setup, verified results and limitations](../../../docs/blood-pressure-ocr.md)
before acceptance testing. Keep additional local photos/manifests in the ignored
`local/` subdirectory and pass `--manifest` to the evaluator.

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

The specialised local reader now locates backlit LCDs and uses a pinned,
synthetic-trained digit model with agreement checks. The original template
regions and EasyOCR remain fallbacks. Gray non-backlit screens and genuine
Omron M3 Comfort accuracy still require target photographs. See the linked
report for held-out complete-reading results, separate digit results and the
Node runtime requirement. It does not claim support for all monitor models.

For local-only debugging, start Flask with `APP_ENV=local` and
`BP_OCR_DEBUG=1`. The service logs raw OCR text, confidence, bounding boxes,
parsed candidates, final candidates, and rejection reasons. It writes
overwritable intermediate images to `ML/debug/`, which is ignored by Git.
Keep debug mode disabled for normal use because logs contain displayed health
readings.

Recognizer tests use generated masks and, when the optional dataset is present,
three real dev photos. Those regression tests are not an accuracy benchmark;
run the separate evaluator against a verified, held-out manifest.
