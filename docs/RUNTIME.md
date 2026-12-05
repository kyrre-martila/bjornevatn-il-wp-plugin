# Runtime requirements and compatibility matrix

0.2.0 targets maintained PHP 8.3/8.4, WordPress 7.0/7.1, MariaDB 10.11 LTS and MySQL 8.4 LTS on a single site. PHP 8.3 remains in security support; PHP 8.4 provides a longer support runway. PHP 8.0 is intentionally dropped. WordPress patch versions are pinned to 7.0.9 and 7.1.5 for repeatable tests; these were available from WordPress's version API and verified against core checksums on 2026-12-05. MariaDB 10.11/MySQL 8.4 avoid adding an already obsolete database baseline. Review pins and upstream security support before release and regularly afterward; version comparisons alone do not prove compatibility.

| Surface | Requirement / verification boundary |
| --- | --- |
| PHP | Minimum 8.3; CI 8.3 and 8.4, mysqli/mbstring/dom/zip installed for developer tools. Foundation runtime uses WP core APIs and mysqli/database advisory locks; no GD/PDF extensions required |
| WordPress | Minimum 7.0; CI exact 7.0.9 and 7.1.5; tests and ZIP activation use real WP core, single site |
| Database | MariaDB ≥10.11 or MySQL ≥8.4; CI both LTS branches; requires connection-owned advisory locks and option/role read/write permission. No custom domain tables yet; future transactional modules must verify InnoDB requirements |
| Node | 24 (maintained LTS), development only; lockfile pins ESLint dependencies |
| PHPUnit / coding standard | Locked PHPUnit 11.5 and WPCS 3.x; PHP compatibility static rules supplement actual matrix execution |
| WP-CLI | 3.0.1 PHAR, pinned download and SHA-256 verification; core download + verify-checksums |
| WooCommerce | Not required; integration is disabled even if installed. Absence is tested; no classic/block/HPOS compatibility declared |
| Etch / Bricks | Independent draft WP/REST contracts only; neither builder installed/tested, no compatibility declaration |
| Multisite | Unsupported; activation explicitly refused |
| Persistent object-cache plugins, DB proxies/failover, PHP 8.5+, older WP/DB/PHP | Not verified; no support/compatibility claim |

The eight CI cells are the Cartesian product of PHP {8.3, 8.4}, WordPress {7.0.9, 7.1.5}, database {MariaDB 10.11, MySQL 8.4}. Each cell executes PHP unit + real WordPress integration tests and installs the production ZIP on its own clean database without WooCommerce. All eight combinations passed in [CI run 47499971454](https://github.com/kyrre-martila/bjornevatn-il-wp-plugin/actions/runs/47499971454). Exact commands, counts, runtime observations and the corrected initial test timing failure are recorded in [VERIFICATION.md](VERIFICATION.md). Compatibility evidence is limited to the tested foundation and package behavior.

Composer is development-only. `composer.lock` records exact tools; `package-lock.json` records JS tooling. GitHub Actions are pinned to reviewed release commit SHAs. Docker uses maintained branch images so security patches can be rebuilt; image patch versions may advance and exact observed versions are recorded with results. Local setup is reproducible in commands/data isolation, not a promise of bit-identical external container images. The release ZIP itself is byte reproducible from identical repository contents/Python zlib version, with no package-manager resolution in its build.

No foundation runtime dependency is installed from Composer/npm. Existing bundled Dompdf/QR/jsQR remain quarantined source references with original licenses, are neither loaded nor packaged, and are not covered by the root Composer audit. Exact jsQR release origin remains unverified (audit A19); establish it or replace it under the future scanner dependency review before use. Runtime reuse of any library requires an origin/version/update plan and license/package verification.

## Decisions for owner review

The runtime matrix, proposed GPL-2.0-or-later foundation license, unassigned default roles and global domain-editor scope are proposed release choices for this PR. Confirm the hosting environment and assignment/publication policy before dependent domain releases. No team ownership, public contact/Spond, training DST/overnight, hero tie-break, source identity, payment/refund, season/admission or rental policy is decided by this foundation. Those decisions do not block disabled Core/Admin testing.
