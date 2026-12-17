# Bjørnevatn IL – WordPress plugin 0.4.1

Modular foundation for a clean WordPress installation. Core installation, separate capabilities, Norwegian overview/settings/diagnostics and release tooling are implemented. The plugin works without WooCommerce.

Native team and match post types are implemented. Sponsors and user-linked club positions are implemented, including administrative ordering. Season sale-window configuration and private entitlement table migration and internal pending-holder reservation are implemented; ticket issuance, WooCommerce sales, admission and rental are not enabled. Old 0.1.0 code is quarantined for reference and omitted from releases. No products, tickets, artifacts or imports are created. There is no 0.1.0 compatibility or data migration.

## Installation

Requirements: PHP 8.3+, WordPress 7.0+, MySQL 8.4+ or MariaDB 10.11+, single site. Tested combinations and limits are recorded in [runtime requirements](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/RUNTIME.md). WooCommerce, PDF/QR extensions and page builders are not required. Multisite is unsupported and activation is rejected.

1. Build with `python3 tools/build.py` or download the ZIP artifact from the Foundation CI workflow.
2. Upload `dist/bjornevatn-il-wp-plugin-0.4.1.zip` through WordPress Plugins → Add New → Upload Plugin and activate.
3. Open **Bjørnevatn IL → Diagnostikk**. Plugin version 0.4.1 and installed schema 3 should appear.
4. After upgrading, if schema 3 is not installed, use **Fullfør installasjon / prøv igjen** in Diagnostics. If installation failed, correct database/runtime access and use **Fullfør installasjon / prøv igjen**. Settings writes stay blocked until installation completes.
5. Under **Innstillinger**, set the club name. Under **Billettinnstillinger**, configure the default match-sale lead time and optionally up to two season years with inclusive sale start/end dates and a validity end date. Overlapping date windows are supported; empty rows disable that season. The settings use the site's local calendar date, not a calendar-year rollover. When WooCommerce is installed, select the existing simple season-pass product under **Billettinnstillinger**; pricing remains in WooCommerce. The sale-window selector and holder/snapshot validation are internal contracts only. The ticket checkout module remains unregistered until its complete payment/refund path passes acceptance testing. Keep ticket products unavailable to customers until then. Assign dedicated club roles deliberately through WordPress user administration; do not give inspectors administrator access.

No live website deployment is part of this release. Deactivation and plugin deletion have no data-erasure handler. See [installation and recovery](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/INSTALLATION.md) before future upgrades. The root `LICENSE` applies to foundation code; third-party reference code retains its own licenses in the repository and is not included in the ZIP.

## Local development and checks

Use Docker Compose v2 (isolated disposable test database). No external service or production credentials are needed:

```sh
docker compose build test
docker compose run --rm test composer install --no-interaction
docker compose run --rm test composer validate --strict
docker compose run --rm test composer lint
docker compose run --rm test sh -c "find includes tests -name '*.php' -not -path '*/qr-lib/*' -print0 | xargs -0 -n1 php -l"
docker compose run --rm test composer test:unit
docker compose run --rm test bash -c 'bash tools/setup-wp.sh && composer test:integration && python3 tools/build.py && python3 tools/verify-build.py && bash tools/smoke-package.sh'
npm ci --ignore-scripts
npm run lint
npm test
```

Node 24 is used for developer JS checks. Composer dependencies are locked development tools; there are no foundation runtime dependencies. `setup-wp.sh` creates a disposable WordPress installation inside the test container and refuses to reset an installed database. Tests mutate **only** that test database. Keep setup and integration checks in the same container command because `/tmp` is container-local. For native PHP development use the same commands, a dedicated `bil_test` database, and `WP_DB_HOST`/`WP_DB_PASSWORD`; never point these tests at shared or production data.

The PHP integration suite loads real WordPress and exercises options, roles, object mapping, hooks, database locks and activation. It is not a WooCommerce checkout or mobile camera suite. Manually dispatched CI executes tests on every PHP/WordPress matrix cell and smoke-installs the built ZIP. `npm run lint` uses ESLint for maintained tooling and syntax checks only for quarantined scanner assets.

`python3 tools/build.py` produces an allowlisted ZIP with stable file order, permissions and timestamps. `python3 tools/verify-build.py` verifies identical bytes on repeated builds and rejects development/legacy files. Production packages contain only thirteen PHP files, README and GPL license; no Composer/npm dependencies, tests, fixtures or unused libraries.

## Project documentation

- [Architecture and current foundation](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/ARCHITECTURE.md)
- [Roadmap and implementation status](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/ROADMAP.md)
- [Historical audit and remediation evidence](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/AUDIT.md)
- [Draft website contracts](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/WEBSITE-CONTRACTS.md) and [synthetic fixtures](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/tests/fixtures)
- [Installation, migrations and permissions](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/INSTALLATION.md)
- [Runtime matrix](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/RUNTIME.md) and [verification results](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/docs/VERIFICATION.md)
- [Repository instructions](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/blob/main/AGENTS.md)
