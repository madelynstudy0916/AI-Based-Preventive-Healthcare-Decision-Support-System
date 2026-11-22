"""Specialized reader guards and varied digit layouts; no model training."""
import json
import subprocess
import unittest
from unittest.mock import MagicMock, patch

from ML import bp_display_reader as display
from ML import blood_pressure_ocr as bp
from ML.test_blood_pressure_ocr import render_display_image


class DisplayRuntimeTest(unittest.TestCase):
    def test_missing_node_crashes_and_timeouts_leave_the_legacy_reader_available(self):
        with patch.object(display.shutil, 'which', return_value=None):
            self.assertIsNone(display._run({}, b''))
        for failure in (OSError('unavailable'), subprocess.TimeoutExpired('node', 15)):
            with patch.object(display.shutil, 'which', return_value='node'), patch.object(display.subprocess, 'run', side_effect=failure):
                self.assertIsNone(display._run({}, b''))

    def test_only_decoded_pixels_are_sent_on_stdin_without_shell_or_image_files(self):
        completed = MagicMock(returncode=0, stdout=b'{"status":"unreadable"}')
        with patch.object(display.shutil, 'which', return_value='node'), patch.object(display.subprocess, 'run', return_value=completed) as run:
            self.assertEqual({'status': 'unreadable'}, display._run({'mode': 'display'}, b'pixels'))
        self.assertEqual(['node', str(display.ADAPTER)], run.call_args.args[0])
        header, pixels = run.call_args.kwargs['input'].split(b'\n', 1)
        self.assertEqual({'mode': 'display'}, json.loads(header))
        self.assertEqual(b'pixels', pixels)
        self.assertNotIn('shell', run.call_args.kwargs)

    def test_malformed_process_results_are_not_readings(self):
        for result in (MagicMock(returncode=1, stdout=b'{}'), MagicMock(returncode=0, stdout=b'bad json')):
            with patch.object(display.shutil, 'which', return_value='node'), patch.object(display.subprocess, 'run', return_value=result):
                self.assertIsNone(display._run({}, b''))


class DisplayIntegrationTest(unittest.TestCase):
    def test_missing_node_preserves_existing_segment_ocr(self):
        expected = {'systolic': 122, 'diastolic': 97, 'pulse': 135}
        with patch.object(display.shutil, 'which', return_value=None), patch.object(bp, '_get_reader', return_value=None):
            self.assertEqual(expected, bp.read_blood_pressure_image(render_display_image(expected)))

    def test_varied_generated_combinations_distinguish_one_two_seven_and_eight(self):
        # Ground truth belongs in tests, never in inference. These generated
        # displays are logic regressions, not claims about real Omron accuracy.
        for values in ((118, 78, 70), (128, 78, 96), (172, 83, 71), (217, 112, 88), (111, 71, 127), (182, 128, 78)):
            with self.subTest(values=values), patch('ML.blood_pressure_ocr._get_reader', return_value=None):
                expected = dict(zip(('systolic', 'diastolic', 'pulse'), values))
                self.assertEqual(expected, bp.read_blood_pressure_image(render_display_image(expected)))

    def test_strong_pressure_disagreement_is_rejected(self):
        with patch.object(bp, '_read_stacked_display', return_value={'systolic': 118, 'diastolic': 78, 'pulse': 70}), patch.object(
            bp, 'read_specialized_display', return_value={'status': 'ok', 'systolic': 128, 'diastolic': 78, 'pulse': 70},
        ), self.assertRaises(bp.UnreadableMonitorImage):
            bp.read_blood_pressure_image(render_display_image({'systolic': 118, 'diastolic': 78, 'pulse': 70}))

    def test_pulse_conflict_or_missing_pulse_preserves_accepted_pressure(self):
        for pulse in (None, 96):
            with self.subTest(pulse=pulse), patch.object(bp, '_read_stacked_display', return_value={'systolic': 118, 'diastolic': 78, 'pulse': 70}), patch.object(
                bp, 'read_specialized_display', return_value={'status': 'ok', 'systolic': 118, 'diastolic': 78, 'pulse': pulse},
            ):
                self.assertEqual({'systolic': 118, 'diastolic': 78, 'pulse': None}, bp.read_blood_pressure_image(
                    render_display_image({'systolic': 118, 'diastolic': 78, 'pulse': 70}),
                ))
