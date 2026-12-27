# Darkwood Flow

Read [the Flow skill](skills/flow/SKILL.md) before choosing a driver or changing a pipeline. Use this directory as the component root, including in the Darkwood monorepo.

- Start with [README.md](README.md) and check the installed version with `composer show darkwood/flow` in the consuming application. Keep stable and development examples separate.
- Follow an input from `src/FlowFactory.php` through `src/Flow/Flow.php`. Admission lives in `src/IpStrategy/`, waiting in `src/Driver/`, external processes in `src/Job/ProcessJob.php`.
- On the development checkout with PHP 8.6 and Composer dependencies, run `php examples/bounded-concurrency.php 24 4 5`. For changes to workers also run `php benchmarks/failures.php` and see [the optional benchmarks](benchmarks/README.md).
- Report the revision, commands, observed peak, missing or duplicate results, and any untested drivers. After a failure, verify that another input can finish on the same instance.
- Keep reusable integration advice in the skill. The documentation build copies that file to /skills/flow/SKILL.md. Build the site with `npm run build` from docs/.

- For dev-main admission changes run AdmissionTest, including interrupted events, duplicate inputs and reuse. Keep broker delivery separate from local cleanup.
