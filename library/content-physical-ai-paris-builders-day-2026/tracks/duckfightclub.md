# Track 1 — DuckFightClub

Sources: authenticated handbook/message, [starter repository](https://github.com/picsoung/duckfight-sumo), [participant guide](https://duckfight.club/participate/), retrieved 2026-11-30.

## Hardware and model

- MicroDuck: about 25 cm, about 800 g, 14 servo joints; open-source biped by Pollen Robotics.
- Starter kit bundles the robot model, collision meshes, two walking policies, browser renderer, UI, validator, evaluator, and commander/walker export example.
- Detailed MJCF assets and training environments live in `microduck_rl`; no separate physical robot is needed for the hackathon path.

## Minimum no-hardware setup

- macOS/Linux/Windows laptop, browser, Git, uv, Python 3.12, internet for first dependency sync.
- No GPU, CUDA, Node.js, PyTorch, account, or model download is required for local matches and CPU tactical optimization.
- Pin kit v0.2.0:

```bash
git clone --branch v0.2.0 --depth 1 https://github.com/picsoung/duckfight-sumo.git
cd duckfight-sumo
uv sync --locked
uv run duckfight fetch-baselines
uv run duckfight validate examples/baselines/rookie-starter.onnx
uv run duckfight serve
```

## Practice rules

- Ring-out: trunk center beyond yellow boundary continuously for 100 ms.
- Falls remain in play; simultaneous ring-outs/timeouts are draws.
- First-to-two swaps sides after every round, including draws, up to five rounds.
- Policies run at 50 Hz; physics/servo dynamics at 200 Hz.
- Normal practice: 1 m radius/30 s; exhibition: 0.5 m/30 s. Final tournament settings remain unannounced.

## Policy contract

- One self-contained ONNX, max 32 MiB, CPU-only inference.
- Output float32 `[1,14]`.
- `locomotion_v1`: input `[1,61]`, tactics supplied by app.
- `sumo_v1`: input `[1,72]`, autonomous opponent/boundary observation; metadata `duckfight_contract=sumo_v1`.
- ONNX Runtime 1.24.4; 200 ms call guard. No custom ops, network service, external weights, or recurrent-state inputs.

## Existing policies and training

- Bundled walking policies and scripted commanders are baselines, not learned sumo champions.
- CPU path: optimize five commander parameters with cross-entropy search through real MuJoCo bouts; walker remains frozen.
- Full PPO/sumo baseline: not included in the starter kit. `microduck_rl` provides PPO foundations but requires CUDA locally or Hugging Face Jobs.
- Recommended for this event: CPU parameter optimization plus robust held-out evaluation, not last-minute GPU training.

## Evaluation

- Track wins/draws/faults/contact, test multiple opponents, seeds, and both starting sides.
- Keep training/test seeds disjoint and freeze/hash the final ONNX.
- A strong evidence package includes baseline vs optimized results, exact settings, runtime versions, and replay.

## Competition gap

Policy cutoff, final compute limits, official runner platform, drawn-bracket procedure, and final tournament format were not announced at retrieval.
