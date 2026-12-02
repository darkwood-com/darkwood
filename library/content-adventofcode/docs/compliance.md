# Advent of Code content compliance review

Verified on 2 December 2026 against the tracked public tree and Git history.
No file contents from personal inputs are reproduced here.

## Findings

- `input/2020/day1.txt`, `day2.txt` and `day3.txt` are tracked personal puzzle
  inputs and are therefore publicly accessible in the current tree and history.
- No copied puzzle statement, answer file, session cookie, OAuth token or other
  authentication material was detected in the card.
- The Rust source expresses the participant's implementations and can remain.
- `Cargo.toml` exposes the historical public author identity already present in
  the imported Git history. It is not an authentication secret.
- The public subtree was imported from `matyo91/adventofcode` in commit
  `8370e52b1dc0111d2ef519ec85ac3165066a121c` and renamed to the canonical card
  path in `0f05ae2d0`. Historical commits record work on 2020 days 1–3.

## Remediation proposal

| Classification | Files or action | Recommendation |
|---|---|---|
| Remain | `src/`, `Cargo.toml`, `Cargo.lock`, README and new 2026 original code/notes | Preserve as participant-authored material. |
| Ignore | `2026/day*/input.txt`, `2026/day*/input/`, `input/2026/` | Rules are active in `.gitignore`; verify before every commit. |
| Remove from current public tree | `input/2020/day1.txt`, `day2.txt`, `day3.txt` | Requires explicit owner approval because removal is destructive cleanup. |
| Consider history remediation | The imported commits containing those three inputs | Decide with the owner and Advent of Code guidance; do not rewrite shared history during this mission. |

Before a future commit, run:

```sh
git check-ignore -v library/content-adventofcode/2026/day01/input.txt
git diff --cached --name-only
```

No 2020 file was removed and no Git history was rewritten in this activation.
