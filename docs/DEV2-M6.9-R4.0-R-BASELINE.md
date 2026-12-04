# R4.0-R frozen CI baseline

Accepted **CI evidence only** for extension commit `8623e555df3c7ba67f958787941f7eac0c47303d`, parent compatibility implementation `427dd3ca0e455f2af3e0943c38d119827806080a`, backend `e68fec50ef48d86f7666c5ff5e758f2a6e9fa313`, admin distribution `ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7`.

The GitHub connector returned completed/success for all four push workflows for the exact head and all nine jobs:

- [Validate and build / 47255073096](https://github.com/vcdog/xboard-snell-extension/actions/runs/47255073096) — one job.
- [Snell M5 panel control plane / 47255073110](https://github.com/vcdog/xboard-snell-extension/actions/runs/47255073110) — contract, pinned panel / SQLite / Redis / derived image, and four SQL matrix jobs: MySQL 5.7.44, MySQL 8.0, MariaDB 10.7.3, MariaDB 11.4.14.
- [Snell M5.3 real Laravel HTTP UAT / 47255073094](https://github.com/vcdog/xboard-snell-extension/actions/runs/47255073094) — one isolated MariaDB/Redis HTTP job.
- [Xboard upstream revision discovery / 47255073264](https://github.com/vcdog/xboard-snell-extension/actions/runs/47255073264) — one discovery job.

No production acceptance or second-upstream acceptance is implied. Real environment migration/rollback, original React source and UI acceptance are open. The schedule does not run until merged to the default branch. Do not merge to main or publish a release solely on this record.
