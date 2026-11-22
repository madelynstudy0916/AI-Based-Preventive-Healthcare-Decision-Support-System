import tempfile
from pathlib import Path
import unittest

from ML.evaluate_bp_ocr import evaluate


class OcrEvaluationAccountingTest(unittest.TestCase):
    def test_complete_partial_wrong_and_rejected_readings_are_counted_separately(self):
        with tempfile.TemporaryDirectory() as temporary:
            directory = Path(temporary)
            manifest = directory / 'manifest.csv'
            manifest.write_text('filename,systolic,diastolic,pulse\na.png,120,80,70\nb.png,120,80,70\nc.png,120,80,70\nd.png,120,80,70\n')
            for name in ('a', 'b', 'c', 'd'):
                (directory / (name + '.png')).write_bytes(name.encode())

            def reader(pixels):
                if pixels == b'd':
                    raise ValueError('Unreadable')
                return {'systolic': 120, 'diastolic': 80, 'pulse': {b'a': 70, b'b': None, b'c': 71}[pixels]}

            report = {}
            metrics = evaluate(manifest, reader=reader, details=report)
            self.assertEqual((1, 4), metrics['exact_reading'])
            self.assertEqual((3, 4), metrics['exact_blood_pressure'])
            self.assertEqual((1, 2), metrics['incorrect_complete_readings'])
            self.assertEqual((2, 4), metrics['complete_rejection_rate'])
            self.assertEqual((1, 1, 1, 1), tuple(report[k] for k in ('correct_complete', 'incorrect_complete', 'bp_only', 'rejected')))
