# Recommendations

## Track and project

Choose **DuckFightClub**. It has the clearest ready-to-run macOS/CPU path, fixed interface, measurable score, and official starter assets. Build **DuckFight Robust Commander**: baseline, CPU tactical search, held-out evaluation, frozen ONNX, replay, and reproducible report.

This uses Mathieu's strongest assets—automation, agents, reproducible tooling, full-stack presentation, and simulation—without depending on hardware or GPU training.

## Team strategy

1. ARCLN: best existing fit; propose owning simulation/evaluation, experiment automation, UI/report, and submission reproducibility.
2. team terminator: useful alternative for agent/system architecture; first require a concrete physical-AI objective.
3. If neither aligns, form a small team with a robotics/edge specialist and a simulation/evaluation specialist from the participant shortlist.

## Stack

- Official `duckfight-sumo` v0.2.0, Python 3.12, uv, MuJoCo, ONNX Runtime.
- Python scripts plus JSON/Markdown results; optional small TypeScript/React dashboard only after the fighter works.
- Git locally; no remote push of private event material.
- Optional Featherless call for report summarization only, never in the match-time policy.

## Event-day plan

| Time | Goal |
|---|---|
| 09:00–10:30 | Confirm team, reproduce baseline, state hypothesis and metric |
| 10:30–12:00 | Parameter change/search, first evaluation, capture baseline replay |
| 12:00–13:30 | Review failures, choose one improvement, confirm policy cutoff |
| 13:30–14:45 | Held-out tests, freeze working fighter, record demo |
| 14:45–15:15 | Validate/hash, submit entry, publish only shareable code/results |
| 15:15–16:15 | Polish evidence and 2-minute demo; avoid risky feature work |

## Maximize judging score

- Physical AI: show opponent/boundary observations changing control actions.
- Innovation: frame adaptive edge/attack behavior or evidence-driven agent analysis.
- Execution: report wins/draws/faults on multiple seeds and both sides.
- Progress: capture baseline at 10:30 and final at 14:45 using identical settings.
- Reproducibility: one command, pinned kit, ONNX hash, JSON results, and concise README.
