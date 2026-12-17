# Portal App tooling

Run commands from the card root. The [application guide](../README.md) lists the build, preview and quality commands.

| Directory | Responsibility |
| --- | --- |
| env | Locked PHP 8.5 development and quality shells built with Navi |
| php-cs-fixer | Shared Navi rules with the reader's file list |
| phpstan | Static analysis of reader sources |
| phpunit | Offline tests and Symfony configuration checks |
| nativella | Setup, local servers, shared resources, builds, archive checks and previews |

The Castor entry point imports the tasks from each quality tool and the environment. The quality shell supplies their binaries. The links under `bin/` keep the existing command names for Nativella. Only the Symfony console is copied from that directory into native packages.
