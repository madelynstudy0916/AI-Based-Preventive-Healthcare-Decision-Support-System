"""OCR-only HTTP contract tests; no prediction training or database writes."""
import importlib
import io
import json
import os
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

from PIL import Image
from ML.test_blood_pressure_ocr import render_display_image


class BloodPressureOcrHttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        sys.path.insert(0, str(Path(__file__).resolve().parent))
        cls.api = importlib.import_module('app')

    def setUp(self):
        self.client = self.api.app.test_client()

    def post_image(self, content, filename='monitor.png'):
        return self.client.post('/ocr/blood-pressure', data={'image': (io.BytesIO(content), filename)})

    def test_real_image_processing_preserves_the_existing_response_contract(self):
        response = self.post_image(render_display_image({'systolic': 145, 'diastolic': 97, 'pulse': 70}))
        self.assertEqual(200, response.status_code)
        self.assertEqual({'success': True, 'systolic': 145, 'diastolic': 97, 'pulse': 70, 'needs_review': True}, response.json)

    def test_missing_corrupt_unsupported_and_oversized_uploads_are_rejected(self):
        self.assertEqual(422, self.client.post('/ocr/blood-pressure').status_code)
        self.assertEqual(422, self.post_image(b'corrupt').status_code)
        self.assertEqual(413, self.post_image(b'x' * (2 * 1024 * 1024 + 1)).status_code)
        gif = io.BytesIO()
        Image.new('RGB', (20, 20)).save(gif, format='GIF')
        self.assertEqual(422, self.post_image(gif.getvalue(), 'monitor.gif').status_code)

    def test_runtime_errors_return_manual_entry_fallback_without_private_details(self):
        with patch.object(self.api, 'read_blood_pressure_image', side_effect=RuntimeError('private runtime details')):
            response = self.post_image(b'fixture')
        self.assertEqual(503, response.status_code)
        self.assertFalse(response.json['success'])
        self.assertIn('manually', response.json['message'])
        self.assertNotIn('private', response.json['message'])

    @unittest.skipUnless(os.getenv('BP_OCR_REAL_PHOTO_TESTS') == '1', 'Opt in to local EasyOCR photo regression.')
    def test_real_photo_pulse_is_recovered_without_changing_sys_or_dia(self):
        photo = Path(__file__).parent / 'data/bp-monitor-seven-segment/readings/dev/reading_018.jpg'
        if not photo.is_file():
            self.skipTest('Optional downloaded development photo is unavailable.')
        response = self.post_image(photo.read_bytes(), 'monitor.jpg')
        self.assertEqual(200, response.status_code)
        self.assertEqual({'success': True, 'systolic': 126, 'diastolic': 78, 'pulse': 96, 'needs_review': True}, response.json)

    @unittest.skipUnless(os.getenv('BP_REAL_CASES_JSON'), 'Supply consented local photo paths and verified labels.')
    def test_local_development_photos_through_flask_without_mocking_recognition(self):
        # Reuse the Laravel/browser case format. Photos stay at their original
        # locations; labels are assertions only, never supplied to inference.
        for case in json.loads(os.environ['BP_REAL_CASES_JSON']):
            photo = Path(case['image'])
            with self.subTest(photo=photo.name):
                response = self.post_image(photo.read_bytes(), photo.name)
                self.assertEqual(200, response.status_code)
                self.assertEqual({'success': True, **case['expected'], 'needs_review': True}, response.json)


if __name__ == '__main__':
    unittest.main()
