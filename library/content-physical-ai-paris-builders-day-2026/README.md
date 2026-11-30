# Physical AI Builders Day — Paris 2026

Private preparation workspace for the event on **Tuesday, 1 December 2026** at CNIT Paris La Défense.

## Status at retrieval

- Retrieved: 30 November 2026 (Europe/Paris).
- AI Tinkerers registration: **confirmed**.
- Mandatory additional access: **free FOST ticket still required** for CNIT entry; keep it on the phone.
- Portal inventory: 18 distinct event/participant/job pages inspected, plus four participant-list pages and five public technical sources.
- Portal state: 2 accepted teams, 64 visible attendees, 0 submitted project entries, 2 judges, 2 mentors, 5 organizers.
- Recommended track: **DuckFightClub**, using the CPU tactical-optimization path and a reproducible ONNX fighter.

## Read first

1. [Preparation checklist](preparation/checklist.md)
2. [Schedule and inconsistencies](docs/schedule.md)
3. [Logistics](docs/logistics.md)
4. [DuckFightClub track](tracks/duckfightclub.md)
5. [Recommendations](preparation/recommendations.md)

Authenticated participant, team, and credit details are intentionally ignored by Git. Do not publish this workspace.

## Symfony preparation dashboard

The card includes a deliberately small Symfony 8.2 application that exposes only the public preparation material. Private attendee, team, credit, and authenticated-source files are neither indexed nor routed.

```bash
composer install
php bin/console app:preparation:check
php -S 127.0.0.1:8000 -t public
```

Open `http://127.0.0.1:8000`. The dashboard links to the schedule, logistics, judging criteria, public resources, both tracks, the checklist, project ideas, and recommendations. It does not call an external API and stores no user data.
