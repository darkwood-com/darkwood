# Checklist before 1 December

## Mandatory

- [ ] Obtain the separate free FOST ticket from the authenticated portal.
- [ ] Save FOST ticket and AI Tinkerers QR code on the phone.
- [ ] Confirm arrival route to CNIT, Dragonnier 6; aim for 08:40.
- [ ] Bring laptop, charger, phone, and power adapter/extension.
- [ ] Prepare a 30-second intro: software/agents/automation/Godot, desired track, concrete contribution.

## DuckFightClub technical setup

- [x] Git 2.54.0 and Python 3.12.8 verified on 2026-11-30.
- [ ] Install `uv` (currently missing from `PATH`).
- [ ] Shallow-clone `duckfight-sumo` v0.2.0.
- [ ] Run `uv sync --locked` and `uv run duckfight fetch-baselines`.
- [ ] Validate `examples/baselines/rookie-starter.onnx`.
- [ ] Launch `uv run duckfight serve` and complete an exhibition.
- [ ] Export one modified commander and run evaluation across both sides.
- [ ] Keep a recorded replay/screenshot as demo fallback.

## Collaboration and submission

- [ ] Ask ARCLN about project/track first; then team terminator.
- [ ] Meet one robotics/edge specialist and one simulation/evaluation specialist from the shortlist.
- [ ] Freeze a working demo by 14:45.
- [ ] Submit a complete project entry by 15:15; treat 15:45 as a hard cutoff.
- [ ] Monitor organizer chat for the separate DuckFight policy cutoff and arena location.

Do not spend the evening installing LeRobot's full stack unless a specific open-track idea is chosen.

Environment snapshot: ffmpeg 8.1, Godot 4.7.2, Docker 29.9.2, Homebrew available, and about 202 GiB free disk. No dependencies were installed during this collection phase.
