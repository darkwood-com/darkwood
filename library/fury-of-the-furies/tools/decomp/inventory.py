#!/usr/bin/env python3
"""Function inventory and call graph of one edition, from its Ghidra exports.

    python3 tools/decomp/inventory.py mac-1.1      # -> sources/CODE/mac-1.1/functions.json
                                                   #    docs/reverse-engineering/CODE_mac-1.1.md

Joins every segment's CODE_<n>.functions.json (export_code.py) into one registry keyed
"<segment>:<entry>" (e.g. "7:0x1a4"), and adds what the per-segment exports cannot see:

- **jump-table calls**: Ghidra writes a call through the A5 jump table as
  `(**(code **)(unaff_A5 + 0xNNN))()`; an entry i is called at A5 + table offset + 8 i + 2
  (the JSR lands on the entry's MOVE.W #seg / _LoadSeg pair, which the Segment Loader replaces by
  a JMP once the segment is loaded), so NNN names the entry, and CODE 0 the segment and offset it
  leads to. These are resolved into the target function;
- callers (the reverse of calls and jump-table calls);
- the jump-table index of each function that is an entry.

The Markdown summary (no code, only names, counts and addresses) lists the segments, the trap
census (every Toolbox / OS trap the edition calls, with how many functions call it), and the
functions that call the Resource Manager. Function meanings are not given: they are UNKNOWN
until reconstructed.
"""

from __future__ import annotations

import json
import re
import struct
import sys
from collections import Counter, defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FUNC_HEADER = re.compile(r"^// (\S+) @ 0x([0-9a-f]+)$", re.M)
JT_CALL = re.compile(r"\(\*\*\(code \*\*\)\(unaff_A5 \+ (0x[0-9a-f]+|\d+)\)\)")
RESOURCE_TRAPS = {"_GetResource", "_Get1Resource", "_GetNamedResource", "_Get1NamedResource", "_GetIndResource",
                  "_Get1IndResource", "_LoadResource", "_ReleaseResource", "_DetachResource", "_OpenResFile",
                  "_OpenRFPerm", "_HOpenResFile", "_UseResFile", "_CloseResFile", "_CountResources",
                  "_Count1Resources", "_GetResInfo", "_SizeRsrc", "_GetResourceSizeOnDisk", "_HighLevelFSDispatch"}


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__)
        return 2
    edition = sys.argv[1]
    code = ROOT / "sources" / "CODE" / edition
    code0 = (ROOT / "sources" / "extracted" / edition / "CODE" / "0.bin").read_bytes()
    jt_a5 = struct.unpack_from(">I", code0, 12)[0]
    jt = {}
    for i in range(struct.unpack_from(">I", code0, 8)[0] // 8):
        off, move, seg, trap = struct.unpack_from(">HHHH", code0, 16 + 8 * i)
        if move == 0x3F3C and trap == 0xA9F0:
            jt[i] = (seg, off + 4)

    funcs: dict[str, dict] = {}
    for idx in sorted(code.glob("CODE_*.functions.json"), key=lambda p: int(p.stem.split("_")[1].split(".")[0])):
        seg = int(idx.stem.split("_")[1].split(".")[0])
        bodies = {}
        text = (code / f"CODE_{seg}.c").read_text()
        heads = list(FUNC_HEADER.finditer(text))
        for k, h in enumerate(heads):
            bodies[int(h.group(2), 16)] = text[h.end():heads[k + 1].start() if k + 1 < len(heads) else len(text)]
        for f in json.loads(idx.read_text()):
            entry = int(f["entry"], 16)
            funcs[f"{seg}:{entry:#x}"] = {"segment": seg, "entry": f"{entry:#x}", "name": f["name"], "size": f["size"],
                                         "decompiled": f["decompiled"], "traps": f["traps"],
                                         "local_calls": [c for c in f["calls"]],
                                         "_body": bodies.get(entry, "")}
    by_seg_entry = {(v["segment"], int(v["entry"], 16)): k for k, v in funcs.items()}
    entry_index = {v: i for i, v in jt.items()}

    unresolved = Counter()
    for k, f in funcs.items():
        targets = []
        for m in JT_CALL.finditer(f.pop("_body")):
            n = int(m.group(1), 0)
            i, rem = divmod(n - jt_a5 - 2, 8)
            if rem or i not in jt:
                unresolved[n] += 1
                continue
            t = by_seg_entry.get(jt[i])
            if t:
                targets.append(t)
            else:
                unresolved[n] += 1
        f["jt_calls"] = sorted(set(targets), key=lambda t: (int(t.split(":")[0]), int(t.split(":")[1], 16)))
        name_to_key = {funcs[x]["name"]: x for x in funcs if funcs[x]["segment"] == f["segment"]}
        f["local_calls"] = sorted({name_to_key[c] for c in f["local_calls"] if c in name_to_key})
        ji = entry_index.get((f["segment"], int(f["entry"], 16)))
        f["jump_table_index"] = ji
    callers = defaultdict(set)
    for k, f in funcs.items():
        for t in f["jt_calls"] + f["local_calls"]:
            callers[t].add(k)
    for k, f in funcs.items():
        f["callers"] = sorted(callers.get(k, ()), key=lambda t: (int(t.split(":")[0]), int(t.split(":")[1], 16)))

    (code / "functions.json").write_text(json.dumps(funcs, indent=1) + "\n")

    trap_users = defaultdict(set)
    for k, f in funcs.items():
        for t in f["traps"]:
            trap_users[t].add(k)
    segs = defaultdict(list)
    for f in funcs.values():
        segs[f["segment"]].append(f)
    seg_json = json.loads((code / "segments.json").read_text())
    names = {}
    res = json.loads((ROOT / "sources" / "extracted" / edition / "resources.json").read_text())
    for r in res:
        if r["type"] == "CODE":
            names[r["id"]] = r["name"]
    roots = [k for k, f in funcs.items() if not f["callers"] and f["jump_table_index"] is None]
    lines = [f"# CODE of `{edition}`", "",
             f"Generated by `tools/decomp/inventory.py {edition}` from the Ghidra exports (do not edit). "
             "Names and counts only; meanings UNKNOWN until reconstructed.", "",
             f"{len(funcs)} functions, {sum(f['decompiled'] for f in funcs.values())} decompiled; "
             f"jump table: {len(jt)} entries at A5+{jt_a5:#x}; "
             f"{sum(len(f['jt_calls']) for f in funcs.values())} jump-table call edges resolved, "
             f"{sum(unresolved.values())} A5-relative indirect calls not in the table "
             f"({len(unresolved)} distinct offsets: procedure pointers kept in globals, INFERRED).", "",
             "| Segment | Name | Bytes | Functions | Decompiled | Jump-table entries | Distinct traps |",
             "|---:|---|---:|---:|---:|---:|---:|"]
    for s in sorted(segs):
        fs = segs[s]
        lines.append(f"| {s} | {names.get(s) or '–'} | {seg_json[str(s)]['size']:,} | {len(fs)} | "
                     f"{sum(f['decompiled'] for f in fs)} | {sum(1 for f in fs if f['jump_table_index'] is not None)} | "
                     f"{len({t for f in fs for t in f['traps']})} |")
    lines += ["", f"Language: `{seg_json['1'].get('language', '?')}`.", "",
              f"## Trap census ({len(trap_users)} distinct traps)", "",
              "Each trap with the number of functions calling it, and its first callers (`segment:entry`).", "",
              "| Trap | Functions | First callers |", "|---|---:|---|"]
    for t, users in sorted(trap_users.items(), key=lambda kv: (-len(kv[1]), kv[0])):
        first = sorted(users, key=lambda u: (int(u.split(':')[0]), int(u.split(':')[1], 16)))[:4]
        lines.append(f"| `{t}` | {len(users)} | {', '.join(first)}{' …' if len(users) > 4 else ''} |")
    lines += ["", "## Resource Manager and file callers", "",
              "Where the custom data types are loaded from: the functions calling a resource or file trap.", "",
              "| Function | Segment | Traps | Jump-table index | Callers |", "|---|---:|---|---:|---:|"]
    for k, f in sorted(funcs.items(), key=lambda kv: (kv[1]["segment"], int(kv[1]["entry"], 16))):
        rt = sorted(set(f["traps"]) & RESOURCE_TRAPS)
        if rt:
            lines.append(f"| `{k}` | {f['segment']} | {', '.join(f'`{t}`' for t in rt)} | "
                         f"{f['jump_table_index'] if f['jump_table_index'] is not None else '–'} | {len(f['callers'])} |")
    lines += ["", f"Functions with no caller and no jump-table entry: {len(roots)} (called through procedure "
              "pointers, or not code at all: to be checked one by one)."]
    out = ROOT / "docs" / "reverse-engineering" / f"CODE_{edition}.md"
    out.write_text("\n".join(lines) + "\n")
    print(f"{edition}: {len(funcs)} functions, {len(trap_users)} traps, "
          f"{sum(len(f['jt_calls']) for f in funcs.values())} jump-table edges, {sum(unresolved.values())} unresolved; "
          f"wrote {code.relative_to(ROOT)}/functions.json and {out.relative_to(ROOT)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
