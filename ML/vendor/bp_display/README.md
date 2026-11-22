# Local display reader provenance

Vendored from [Chakib Belgaid's BP Log](https://github.com/chakib-belgaid/bp-tracker),
MIT licensed. The exact upstream revision and original/local SHA-256 hashes
are recorded in `provenance.json`. The original copyright and licence are in
`LICENSE`. `ocr.js`, `digitnet.js` and `digitnet-weights.js` stay together.

The 10,123-parameter classifier was trained upstream on 150,000 synthetic
seven-segment crops, not these real test photos. Upstream used the real dev
split for checkpoint selection and generator development; its real test split
was evaluated after training. CarePulse does not retrain or fit on either real
split. This is not an independent dataset from the model author's research,
nor evidence of accuracy on an untested Omron monitor.

## CarePulse changes

- Two analysis resolutions (500 and 560 pixels) must independently agree.
- Every accepted digit must agree with the classifier's top class. A known
  segment pattern must agree too. Minimum model score is 0.70 with a complete
  corroborating pattern, or 0.90 without one. These are OCR gates, not clinical
  confidence estimates. Values are never selected using expected test labels.
- Rejected or conflicting digits/rows are retained as unreadable. Partial
  Pulse does not prevent otherwise valid SYS/DIA being returned.
- Multi-digit groups beginning with zero are rejected; leading digits are
  not silently discarded. A group longer than three digits is rejected.
- Cross-row right-edge trimming is removed: slightly staggered rows must not
  lose a real final 1 merely because it extends past the other row's digits.
- A leading icon can be dropped only with an explicit high-scoring non-digit
  prediction and a visible separating gap. An ambiguous digit is not dropped.
- The original first-plausible-value threshold retries are disabled. Clinical
  ranges and SYS/DIA ordering in the upstream retry policy do not influence
  inference. CarePulse retains its existing 0..400 response contract.
- Scores are retained at full precision rather than rounded before gating.

`run.cjs` uses only Node built-ins. Python passes decoded pixels on stdin;
there are no image filenames, temporary photographs, network calls or uploads
to an OCR provider. Failure or a 15-second timeout leaves the existing reader
available. Node is the same local runtime already required for the Laravel
frontend build; no npm packages are added.
