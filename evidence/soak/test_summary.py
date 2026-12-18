import contextlib
import io
import json
from pathlib import Path
import unittest

from run import summarize


class SummaryTest(unittest.TestCase):
    def setUp(self):
        source = Path(__file__).resolve().parents[1] / 'results/kc28f/windows.jsonl'
        self.rows = [json.loads(line) for line in source.read_text().splitlines()]

    def test_recorded_windows(self):
        with contextlib.redirect_stdout(io.StringIO()) as output:
            summarize(self.rows, False)
        result = json.loads(output.getvalue())
        self.assertEqual(35546550, result['requests'])
        self.assertEqual([58, 65, 88], result['p99_us'])

    def test_reject_incomplete_and_regressed_runs(self):
        with self.assertRaisesRegex(RuntimeError, 'Incomplete'):
            summarize(self.rows[:-1], False)
        for key, value in [('rps', 1), ('p99_us', 500), ('rss_kib', 50000), ('heap_bytes', 3000000)]:
            with self.subTest(key=key), contextlib.redirect_stdout(io.StringIO()):
                rows = [row.copy() for row in self.rows]
                for row in rows[-3:]:
                    row[key] = value
                with self.assertRaises(RuntimeError):
                    summarize(rows, False)


if __name__ == '__main__':
    unittest.main()
