#!/usr/bin/env python3
"""Restore the private Godot runtime, import it, and launch one Fury edition."""

from __future__ import annotations

import argparse
import os
from pathlib import Path
import shutil
import subprocess
import sys

CARD = Path(__file__).resolve().parents[1]
PUBLIC_ROOT = CARD.parents[1]
EDITIONS = ("original", "native", "enhanced", "enhanced-mobile")


def godot_binary(requested: str | None) -> str:
    candidates = [requested] if requested else [
        os.environ.get("GODOT"), shutil.which("godot"), shutil.which("godot4"),
        "/Applications/Godot.app/Contents/MacOS/Godot",
    ]
    for candidate in candidates:
        if candidate:
            resolved = shutil.which(candidate)
            if resolved:
                return resolved
    raise ValueError("Godot 4.7 not found; pass --godot /path/to/Godot or set GODOT")


def run_checked(command: list[str], *, import_log: Path | None = None) -> None:
    if import_log is None:
        subprocess.run(command, check=True)
        return
    result = subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    import_log.parent.mkdir(parents=True, exist_ok=True)
    import_log.write_text(result.stdout)
    # Godot can report script errors while still returning exit code 0.
    if result.returncode or "SCRIPT ERROR" in result.stdout or "Failed to load script" in result.stdout:
        raise ValueError(f"Godot import failed; see {import_log}")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--edition", choices=EDITIONS, default="original")
    parser.add_argument("--corpus", default="mac-1.1")
    parser.add_argument("--core-root", type=Path, default=Path(
        os.environ.get("DARKWOOD_PRIVATE_ROOT", str(PUBLIC_ROOT.parent / "darkwood-core"))))
    parser.add_argument("--godot", help="Godot executable (or set GODOT)")
    actions = parser.add_mutually_exclusive_group()
    actions.add_argument("--prepare-only", action="store_true", help="Restore and import, then exit")
    actions.add_argument("--smoke-test", action="store_true", help="Exercise the actual launcher, then exit")
    actions.add_argument("--web-output", type=Path, help="Write the private Enhanced Mobile Web export to a directory")
    parser.add_argument("--screenshot", type=Path, help="Save the rendered window during --smoke-test")
    parser.add_argument("game_args", nargs=argparse.REMAINDER, help="Game options after --")
    args = parser.parse_args()
    if args.screenshot and not args.smoke_test:
        parser.error("--screenshot requires --smoke-test")
    if args.web_output and args.edition != "enhanced-mobile":
        parser.error("--web-output requires --edition enhanced-mobile")
    game_args = args.game_args[1:] if args.game_args[:1] == ["--"] else args.game_args
    if any(arg.startswith(("--edition=", "--corpus=")) for arg in game_args):
        parser.error("Set --edition and --corpus before --")
    try:
        engine = godot_binary(args.godot)
        companion = args.core_root.resolve() / "library/fury-of-the-furies-core"
        restore = companion / "tools/restore.py"
        if not restore.is_file():
            raise ValueError("Private fury-of-the-furies-core card not loaded; load it in the sibling "
                             "darkwood-core checkout or pass --core-root /path/to/darkwood-core")
        run_checked([sys.executable, str(restore), "--public-root", str(PUBLIC_ROOT),
                     "--scope", "runtime", "--corpus", args.corpus, "--apply"])
        project = CARD / "godot"
        log = project / ".godot/fury-import.log"
        run_checked([engine, "--headless", "--path", str(project), "--import"], import_log=log)
        print(f"Godot runtime ready: {args.edition}, {args.corpus}.", flush=True)
        if args.prepare_only:
            return 0
        if args.web_output:
            destination = args.web_output.resolve()
            destination.mkdir(parents=True, exist_ok=True)
            run_checked([engine, "--headless", "--path", str(project), "--export-release",
                         "Web Enhanced Mobile", str(destination / "index.html")],
                        import_log=project / ".godot/fury-mobile-web.log")
            if not (destination / "index.html").is_file():
                raise ValueError("Godot did not write the Web export")
            print(f"Private Enhanced Mobile Web export: {destination}")
            return 0
        command = [engine, "--path", str(project)]
        options = [f"--edition={args.edition}", f"--corpus={args.corpus}"]
        if args.smoke_test:
            if not args.screenshot:
                command.append("--headless")
            command += ["--script", "res://tests/test_launcher.gd"]
            options += ["--play-level=0", "--play-keys=-*20,R*60,-*120", "--mute"]
            if args.screenshot:
                options.append(f"--screenshot={args.screenshot.resolve()}")
        command += ["--", *options, *game_args]
        if args.smoke_test:
            result = subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                                    text=True, timeout=120)
            print(result.stdout, end="")
            return 0 if (result.returncode == 0 and "LAUNCHER: PASS" in result.stdout
                         and "SCRIPT ERROR" not in result.stdout) else 1
        return subprocess.run(command).returncode
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        print(f"Fury launch failed: {error}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
