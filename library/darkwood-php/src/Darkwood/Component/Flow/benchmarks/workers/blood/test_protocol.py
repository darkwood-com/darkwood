"""Integration checks for the compiled Flow worker. Run with Python 3."""
import json
from pathlib import Path
import subprocess
import unittest

WORKER = Path(__file__).resolve().parents[1] / "blood-worker"


def request(**changes):
    values = dict(v=1, id=1, op="cpu", data=1)
    values.update(changes)
    return json.dumps(values).encode() + b"\n"


class Protocol(unittest.TestCase):
    def test_batch(self):
        data = request(data=0) + request(id=23) + request(id=33, data=500000)
        raw = subprocess.check_output([WORKER], input=data, timeout=5)
        self.assertEqual([json.loads(line) for line in raw.splitlines()], [
            dict(v=1, id=i, result=n, error=None)
            for i, n in [(1, 1), (23, 48288), (33, 886924435)]
        ])

    def test_reject(self):
        for data in [request(v=2), request(op="other"), request(data=-1),
                     request(data=100000001), b"bad\n", request()[:-1],
                     b" " * 4097 + request()]:
            with self.subTest(data=data[:50]):
                result = subprocess.run([WORKER], input=data, capture_output=True, timeout=5)
                self.assertEqual(result.stdout, b"")


if __name__ == "__main__":
    unittest.main()
