# Submission

Source: authenticated handbook and public DuckFightClub submission guide, retrieved 2026-11-30.

## Hackathon entry

- Submit through the AI Tinkerers portal by 15:45 CET.
- Include objective, approach, stack, demo, measurements, same-day progress, and shareable links.
- A late update may not be seen by judges even though the portal permits it.

## DuckFightClub policy

- Separate competition-desk workflow; opening time and cutoff were not published.
- One self-contained ONNX file, maximum 32 MiB.
- Beginner autonomous contract: float32 `[1,72]` input, float32 `[1,14]` output, metadata `duckfight_contract=sumo_v1`.
- Bundle commander, normalization, and walker; no network calls, external weights, Python dependencies, custom operators, or CUDA-only inference.
- Validate, hash, and test the exact frozen file on both sides against multiple opponents.

See `sources/documents/duckfight-SUBMISSION.md`.
