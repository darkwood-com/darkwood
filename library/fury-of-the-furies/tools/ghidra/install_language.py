#!/usr/bin/env python3
"""Build and install the "68000:BE:32:MacAline" Ghidra language (68040 + Macintosh A-line traps).

    python3 tools/ghidra/install_language.py            # build, install, print the language id
    python3 tools/ghidra/install_language.py --remove   # uninstall

Compiles tools/ghidra/language/68040mac.slaspec against the installed Ghidra's own 68000.sinc
(support/sleigh), and installs it as a user extension, outside the Ghidra installation:
~/Library/ghidra/ghidra_<version>_PUBLIC/Extensions/FuryMac68k/ (GHIDRA_USER_DIR overrides the
parent folder). The processor and compiler specs are Ghidra's 68000.pspec / 68000.cspec, copied.
export_code.py uses this language when it is installed.
"""

from __future__ import annotations

import argparse
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
GHIDRA = Path(os.environ.get("GHIDRA_INSTALL_DIR", "/Applications/Ghidra"))
LANG_ID = "68000:BE:32:MacAline"

LDEFS = """<?xml version="1.0" encoding="UTF-8"?>
<!-- Fury of the Furies project: Ghidra's 68040 language plus classic Macintosh A-line traps
     (tools/ghidra/language/68040mac.slaspec). -->
<language_definitions>
  <language processor="68000"
            endian="big"
            size="32"
            variant="MacAline"
            version="1.0"
            slafile="68040mac.sla"
            processorspec="68000.pspec"
            id="%s">
    <description>Motorola 68040 with Macintosh A-line traps as calls</description>
    <compiler name="default" spec="68000.cspec" id="default"/>
  </language>
</language_definitions>
""" % LANG_ID


def ghidra_version() -> str:
    props = (GHIDRA / "Ghidra" / "application.properties").read_text()
    return re.search(r"application\.version=(\S+)", props).group(1)


def target() -> Path:
    base = Path(os.environ.get("GHIDRA_USER_DIR", Path.home() / "Library" / "ghidra" / f"ghidra_{ghidra_version()}_PUBLIC"))
    return base / "Extensions" / "FuryMac68k"


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--remove", action="store_true")
    args = ap.parse_args()
    dest = target()
    if args.remove:
        shutil.rmtree(dest, ignore_errors=True)
        print(f"removed {dest}")
        return 0
    src = GHIDRA / "Ghidra" / "Processors" / "68000" / "data" / "languages"
    with tempfile.TemporaryDirectory() as tmp:
        t = Path(tmp)
        shutil.copyfile(src / "68000.sinc", t / "68000.sinc")
        shutil.copyfile(HERE / "language" / "68040mac.slaspec", t / "68040mac.slaspec")
        r = subprocess.run([str(GHIDRA / "support" / "sleigh"), str(t / "68040mac.slaspec"), str(t / "68040mac.sla")],
                           capture_output=True, text=True)
        if r.returncode or not (t / "68040mac.sla").exists():
            print(r.stdout + r.stderr, file=sys.stderr)
            return 1
        if dest.exists():
            shutil.rmtree(dest)
        langs = dest / "data" / "languages"
        langs.mkdir(parents=True)
        # Ghidra wants the sources beside the compiled .sla (and recompiles when they are newer).
        shutil.copyfile(t / "68000.sinc", langs / "68000.sinc")
        shutil.copyfile(t / "68040mac.slaspec", langs / "68040mac.slaspec")
        shutil.copyfile(t / "68040mac.sla", langs / "68040mac.sla")
    for f in ("68000.pspec", "68000.cspec"):
        shutil.copyfile(src / f, langs / f)
    (langs / "68040mac.ldefs").write_text(LDEFS)
    (dest / "Module.manifest").write_text("")
    (dest / "extension.properties").write_text(
        "name=FuryMac68k\ndescription=68040 with Macintosh A-line traps as calls (Fury of the Furies project)\n"
        f"author=Darkwood\ncreatedOn=\nversion={ghidra_version()}\n")
    print(f"installed {LANG_ID} in {dest}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
