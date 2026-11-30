# Track 2 — Open Physical AI

Source: authenticated handbook and Hugging Face LeRobot documentation, retrieved 2026-11-30.

## Requirements

- Define a physical-world or simulation problem and show AI perceiving, deciding, or controlling.
- Hardware is optional; simulation-only projects are fully eligible.
- Deliver a functional prototype/demo, evidence against the objective, technical documentation, and same-day progress.
- Any framework is allowed; LeRobot is encouraged but optional.

## Suggested areas

Manipulation/grasping, navigation, drones, vision-language-action, perception, edge inference, RL control, sim-to-real, HRI, sensor fusion, classical + learned control, and AI agents operating physical systems.

## LeRobot resources

- Python 3.12; lightweight base install via `pip install lerobot` or `uv pip install lerobot`.
- Extras: `dataset`, `training`, `evaluation`, `aloha`, `pusht`, `smolvla`, and hardware-specific packages.
- Apple Silicon: macOS 14+ for PyTorch; macOS 15+ for MPS acceleration. LIBERO is documented as Linux-only.
- Public models/datasets include ACT, Diffusion, SmolVLA, Pi variants, LeRobotDataset repositories, and simulation benchmarks.

## Realistic macOS/no-GPU options

1. A small Gymnasium/MuJoCo environment with a scripted or lightweight controller and rigorous evaluation.
2. Godot-based simulated sensor/actuator environment controlled by a TypeScript/Python agent over a local protocol.
3. LeRobot dataset inspection/visualization and policy evaluation on a small supported environment, avoiding large training.
4. Human-in-the-loop teleoperation/data-collection interface with simulated robot state.
5. Agentic safety supervisor that checks and constrains commands in a simulated environment.

Avoid GPU-heavy VLA fine-tuning, Linux-only LIBERO setup, or simulator stacks that have not already run on the laptop.
