"""Reproduce the Flow POP regression and the stale-fixture experiment."""
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = subprocess.check_output(['git', '-C', HERE, 'rev-parse', '--show-toplevel'], text=True).strip()
FIX = '588f3cc1c673e04d3e32c690badbeb50f868d177'
PREFIX = 'library/darkwood-php/src/Darkwood/Component/Flow/src'


def checkout(revision, src):
    # Extract the selected PHP files without touching the working tree.
    args = ['git', '-C', ROOT, 'archive', revision + ':' + PREFIX]
    subprocess.run(['tar', '-xf', '-', '-C', src],
                   input=subprocess.check_output(args), check=True)


def observe(src, cap, fault, seventh=False):
    args = ['php', '-d', 'display_errors=stderr', HERE / 'observe.php', src, str(cap), str(fault)]
    if seventh:
        args.append('seventh')
    try:
        raw = subprocess.check_output(args, timeout=2 if seventh else .7)
        timeout = False
    except subprocess.TimeoutExpired as exc:
        raw = exc.output
        timeout = True
    if not raw:
        raise RuntimeError('No observation before deadline')
    return json.loads(raw.splitlines()[-1]), timeout


def matrix(src):
    rows = {}
    counts = [0, 0, 0]
    for cap in (1, 2, 3):
        for fault in range(7):
            row, timeout = observe(src, cap, fault)
            ids, errors, used = row
            if errors != int(bool(fault)) or (not timeout and sorted(ids) != list(range(1, 7))):
                raise RuntimeError((cap, fault, row))
            counts[2 if timeout else int(used != 0)] += 1
            rows[cap, fault] = row
            print(cap, fault, row, 'timeout' if timeout else 'returned')
    print('clean / occupied / timeout', counts)
    return rows


def generate(package, rows):
    code = (HERE / 'checks.txt').read_text()
    for (cap, fault), (ids, errors, used) in rows.items():
        code += f'''
test "cap {cap} fault {fault}" {{
    assert complete({ids})
    assert {errors}u64 == {int(bool(fault))}
    assert all_slots_released({used})
}}
'''
    (package / 'replay_tests.blood').write_text(code)


def test(package, label, failures, bypass=False):
    subprocess.run(['blood', 'check'], cwd=package, check=True)
    env = os.environ.copy()
    if bypass:
        env['BLOOD_NO_VERDICT_CACHE'] = '1'
    run = subprocess.run(['blood', 'test'], cwd=package, capture_output=True, text=True, env=env)
    log = run.stdout + run.stderr
    lines = [line for line in log.splitlines() if 'executed=' in line]
    if not lines:
        raise RuntimeError(log)
    print(label, lines[-1])
    counts = dict(re.findall(r'(\w+)=(\d+)', lines[-1]))
    if bypass and int(counts['executed']) != 23:
        raise RuntimeError('Expected every stale fixture to run')
    if (int(counts['failed']) != failures or int(counts['passed']) != 23 - failures
            or bool(run.returncode) != bool(failures)):
        raise RuntimeError(log)


def run(root):
    src = root / 'src'
    package = root / 'flowcheck'
    src.mkdir()
    package.mkdir()
    (package / 'package.blood').write_text('Package { name: "flowcheck", version: "0.1.0", entry: "flowcheck.main" }\n')
    (package / 'main.blood').write_text('namespace flowcheck\npub fn main() {}\n')
    checkout(FIX + '^', src)
    generate(package, matrix(src))
    test(package, 'before', 18)
    checkout(FIX, src)
    rows = matrix(src)
    generate(package, rows)
    test(package, 'after', 0)
    test(package, 'repeat', 0)
    generate(package, {**rows, (1, 6): [*rows[1, 6][:2], 1]})
    test(package, 'mutated', 1)
    generate(package, rows)
    test(package, 'restored', 0)
    if observe(src, 1, 6, True) != (list(range(1, 8)), False):
        raise RuntimeError('Seventh job failed after fix')
    # Only PHP changes. Blood still sees the fixed revision's test inputs.
    checkout(FIX + '^', src)
    last, timeout = observe(src, 1, 6, True)
    print('seventh after rollback', last, 'timeout', timeout)
    if not timeout or last != [list(range(1, 7)), 1, 1]:
        raise RuntimeError('Expected the regression')
    test(package, 'stale', 0)
    test(package, 'uncached', 0, bypass=True)
    generate(package, matrix(src))
    test(package, 'regenerated', 18)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        run(Path(directory))
