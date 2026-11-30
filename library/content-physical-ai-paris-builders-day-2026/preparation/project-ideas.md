# Five realistic project ideas

## 1. DuckFight Robust Commander — recommended

Optimize the five CPU commander parameters, evaluate against several tactics/opponents and fresh seeds, then visualize baseline-vs-final metrics. Deliver a self-contained ONNX, reproducible run command, JSON results, replay, and concise model card.

## 2. Agentic Fight Analyst

Parse DuckFight evaluation/replay outputs, explain losses/faults, propose the next parameter experiment, and maintain an auditable experiment log. Keep the controller deterministic; use an LLM only for analysis and report generation.

## 3. Godot Physical-AI Safety Sandbox

Build a compact 2D/3D simulated robot with range sensors and action constraints. A TypeScript/Python agent proposes actions; a safety layer rejects unsafe ones. Measure completion rate, collisions, and latency.

## 4. Teleoperation-to-Policy Dataset Tool

Use Godot input to record state/action trajectories in a LeRobot-inspired schema. Demonstrate dataset visualization, replay, and a simple cloned policy or heuristic baseline.

## 5. Edge-AI Recovery Supervisor

Use MicroDuck telemetry/replay features to classify unstable states and trigger a scripted recovery/retreat policy. Evaluate fall/fault/recovery metrics in simulation without training a large model.

All five can be demonstrated without physical hardware or a dedicated GPU.
