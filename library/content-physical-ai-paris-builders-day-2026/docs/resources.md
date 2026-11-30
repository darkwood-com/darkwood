# Resource catalogue

Retrieved 2026-11-30. “Prepare” means download/read before the event; no large models or repositories were installed.

| Resource | Track | Purpose / requirements | License | Prepare? |
|---|---|---|---|---|
| [duckfight-sumo](https://github.com/picsoung/duckfight-sumo) | DuckFightClub | Local MuJoCo arena, models, walkers, ONNX validation/evaluation; Python 3.12, uv, Git, CPU | Apache-2.0 code; third-party assets retain terms | Yes, v0.2.0 shallow clone |
| [Participant guide](https://duckfight.club/participate/) | DuckFightClub | Rules, 72-value observation contract, 14 actions, CPU constraints | Site content; code links separate | Yes, read |
| [microduck_rl](https://github.com/pollen-robotics/microduck_rl) | DuckFightClub | PPO/MuJoCo Warp training, MJCF assets, ONNX export; CUDA locally or HF Jobs | Apache-2.0 code; meshes CC BY-NC-SA 4.0 | Study only |
| [microduck-challenges](https://github.com/pollen-robotics/microduck-challenges) | DuckFightClub | Frozen-opponent patterns and challenge training folders | Not clearly surfaced on repo landing page | Study pattern only |
| [MuJoCo docs](https://mujoco.readthedocs.io/) | Both | Physics simulation | Apache-2.0 | Reference |
| [ONNX Runtime](https://onnxruntime.ai/) | DuckFightClub | CPU policy inference; event page specifies 1.24.4 | MIT | Installed through locked kit |
| [LeRobot](https://github.com/huggingface/lerobot) | Open | Datasets, policies, robot API, evaluation | Apache-2.0 | Optional; avoid full install tonight |
| [LeRobot installation](https://huggingface.co/docs/lerobot/main/installation) | Open | Python 3.12; macOS 14+ on Apple Silicon; macOS 15+ for MPS acceleration | Docs; repo Apache-2.0 | Read |
| [LeRobot simulation](https://huggingface.co/docs/lerobot/simulation) | Open | Local/served simulator environments; some suites are Linux/GPU-oriented | Apache-2.0 repo | Choose only macOS-compatible env |
| [Pollen Robotics Hub](https://huggingface.co/pollen-robotics) | Both | Public robotics models/datasets and organization resources | Per-repository | Browse, do not bulk-download |
| [Gymnasium](https://gymnasium.farama.org/) | Open | Standard RL environment API | MIT | Optional |
| [Stable-Baselines3](https://stable-baselines3.readthedocs.io/) | Open | PPO and other RL baselines | MIT | Optional, only for scoped project |

Preserved documentation is in `sources/documents/`.
