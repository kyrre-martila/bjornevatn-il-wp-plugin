# Phase 1 verification evidence

Date: 2026-12-05. Base: merged PR #14, `940e9c1`. All application checks use disposable local/test databases and synthetic data. No live website probes, imports, payments or deployment occurred.

## Local environment

Docker Engine 29.9.2, Compose 2.40.3, PHP 8.3.37, WordPress 7.1.5 (core checksums verified), MariaDB 10.11.20, PHPUnit 11.5.58, Node 24.22.3, ESLint 10.16.0. Composer/npm dependencies installed from committed lockfiles. Tests load actual WordPress with real options/roles/object capability mapping and an isolated database; WordPress functions are not mocked. `wp_die` and redirects throw only in the test harness to inspect denial/status outcomes.

| Command (inside `docker compose run --rm test` unless noted) | Result |
| --- | --- |
| `composer install --no-interaction` | PASS; dev tools installed, no runtime dependencies |
| `composer validate --strict` | PASS |
| `composer audit` | PASS; no known advisories for locked development dependencies; quarantined bundled libraries are outside this audit |
| `composer lint` | PASS; WPCS Core/Extra plus PHPCompatibilityWP checks, no errors/warnings on active foundation code |
| `find bjornevatn-il-wp-plugin.php includes tests -name '*.php' -not -path '*/qr-lib/*' -print0 \| xargs -0 -n1 php -l` | PASS; changed application/test PHP, including quarantined legacy files; third-party QR library excluded |
| `composer test:unit` | PASS: 2 tests, 79 assertions |
| `bash tools/setup-wp.sh && composer test:integration` | PASS: 19 tests, 364 assertions |
| Host `npm ci --ignore-scripts`, `npm run lint`, `npm test` | PASS; ESLint for maintained JS tooling, syntax-only checks on two archived scanner assets, 3 synthetic JSON fixture checks |
| `python3 tools/build.py && python3 tools/verify-build.py` | PASS; seven allowlisted files, valid GPL license, no vendor/dev/test/legacy files; repeated builds identical bytes; final SHA-256 `ff21f53cd87641cb3a605b2dadbd678bede304d2f8aa7975d921d37cc59329b6` |
| `bash tools/smoke-package.sh` | PASS; ZIP installs/activates on its own newly created WordPress database without Woo, schema reaches 2; deactivation preserves schema option; script removes only the database/path it created |
| `git diff --check` | PASS |

The integration tests cover clean/repeated installation, activation without WooCommerce, schema checkpoint vs plugin version, first-step and partial/role-storage failure, safe retry from schema 1, malformed/future schema rejection, affected-write refusal, two competing database connections, lock ownership/crashed-worker release and nested/exception lock handling. They also cover inspector/supervisor/editor/commercial role separation, exact-type object mapping, anonymous/scoped direct admin requests, POST/nonce/shape/sanitization gates, escaped diagnostics, first-install recovery before capabilities exist, read-only requests doing no installation, and direct inclusion/dispatch of legacy AJAX/action/Woo/job paths without mutation.

Initial test runs found and corrected fixture setup issues: cached current-user grants after role migration, missing admin template helpers in the standalone WP bootstrap, and WP scalar-option reloads returning strings. WPCS formatting warnings were fixed before the final passing run. A Debian Docker build exhausted the environment's small VFS disk; the final Alpine image built successfully. The environment's HTTPS proxy needed its existing CA bundle mounted read-only for local downloads; verification stayed enabled. A first Composer audit without that CA failed TLS; rerunning with the bundle passed. These are environment/setup outcomes, not hidden passing tests.

## GitHub Actions

The Foundation workflow runs actual PHP unit and WordPress integration tests, lint and a clean packaged activation test in each of eight PHP/WordPress/database cells. The first [CI run](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/actions/runs/47499805225) passed six cells and exposed a test synchronization error in both PHP 8.4/MySQL cells: `mysqli::close()` can return before MySQL processes disconnect and releases its advisory lock. The installer correctly returned busy during that interval. The test now polls `IS_FREE_LOCK` for at most two seconds before asserting successful retry; production locking was unchanged. The corrected [run 47499971454](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/actions/runs/47499971454), head `a7a212f8c6ab48de3aad56e987e0b5ecaffbe2f0`, passed **all eight cells**, including every lint, test, ZIP build, fresh packaged activation/deactivation and artifact upload step.

| PHP | WordPress | Database branch | Unit tests / assertions | WP tests / assertions | Package smoke |
| --- | --- | --- | --- | --- | --- |
| 8.3 | 7.0.9 | MariaDB 10.11 | 2 / 79 | 19 / 352 | PASS |
| 8.3 | 7.0.9 | MySQL 8.4 | 2 / 79 | 19 / 352 | PASS |
| 8.3 | 7.1.5 | MariaDB 10.11 | 2 / 79 | 19 / 362 | PASS |
| 8.3 | 7.1.5 | MySQL 8.4 | 2 / 79 | 19 / 362 | PASS |
| 8.4 | 7.0.9 | MariaDB 10.11 | 2 / 79 | 19 / 352 | PASS |
| 8.4 | 7.0.9 | MySQL 8.4 | 2 / 79 | 19 / 352 | PASS |
| 8.4 | 7.1.5 | MariaDB 10.11 | 2 / 79 | 19 / 362 | PASS |
| 8.4 | 7.1.5 | MySQL 8.4 | 2 / 79 | 19 / 362 | PASS |

The containment test inspects all existing core callbacks on legacy-shared hook names; WordPress 7.1 has ten more callback assertions than 7.0. Test coverage is the same 19 cases. PHP 8.4.28, MySQL 8.4.13 and MariaDB 10.11.20 were observed in CI logs. All eight produced the same plugin ZIP SHA-256 as the local Alpine and host Python builds (`83f6b1d74b55d5dde6960af5043fb04d1afacfdd415b62cb69521242352688d3`). The outer GitHub artifact wrapper is not itself a reproducible plugin ZIP.

The final host ZIP recheck initially encountered Docker-owned output permissions; adjusting only the generated `dist/` access and rerunning passed with identical bytes. No source/package content changed. The subsequent commit records this evidence only; runtime source and fixtures are unchanged from the tested head.

## Limits and owner decisions

No WooCommerce runtime, classic/block checkout, HPOS, page builders, camera/QR/PDF generation, public domain endpoints, multisite or production workloads were tested or enabled. Database lock contention is verified across two actual connections; this is not a load benchmark or DB failover certification. No persistent object-cache plugin was installed. Baseline A01–A19 domain issues remain open behind containment until replacement acceptance tests pass.

The PR proposes PHP/WP/database targets, unassigned dedicated roles, global domain-editor scope with no deletion privileges, GPL-2.0-or-later foundation licensing and preliminary website schemas. Owner review is required for these release/design choices and future contact/Spond publication, team ownership, training/DST, hero tie-break and upstream/commercial/admission/rental rules. These do not authorize enabling unfinished modules or deploying the live site.

Final source review corrected the dormant match-editor plural capability from `bil_edit_matchs` to `bil_edit_matches`, with explicit positive/negative assertions. Local integration now passes 19 tests / 364 assertions and the package was rebuilt and smoke-tested. The preceding CI table describes the earlier tested source; verification of the naming correction will be recorded after its new matrix run.
