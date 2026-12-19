# Maintenance and release policy

Develop cards independently. Deploy applications only from the exact tested Git revision and committed Composer locks. Internal applications may explicitly require compatible Darkwood packages on dev-main. Check the satellite source tree and Packagist reference against each lock. Keep stable constraints for distributed libraries, unrelated projects and incompatible integrations. Never relax global stability. Resolve updates in development only. Use composer install in deployment.

Maintenance, CI, mirror synchronization and authorized deployments do not trigger release preparation, signatures, stable tags, GitHub releases, articles or social posts. Start a coordinated version campaign only on an explicit request. An individual package release needs a separate explicit request. Preserve independent product versions. Show published product versions publicly and report installed references separately in internal diagnostics.
