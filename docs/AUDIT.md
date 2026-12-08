# Technical audit

## Scope and evidence

Audited on 2026-12-04 against `8a2a4167c106eda3b607364154c1059dfeb1e50a` (`main`). This PR changes documentation only. Findings below come from application PHP, scanner JavaScript, bundled library integration/source and tracked repository configuration, rather than README claims. Line references refer to that commit; ranges identify the relevant code path.

This is a static technical audit, not a penetration test or a production certification. No WordPress installation, WooCommerce runtime, database, production data or live FIKS response was available. At audit time production-data status was unverified. **Owner decision confirmed 2026-12-05:** no production data exists; the website will use a clean WordPress installation. Bundled third-party code was inventoried and its integration reviewed; it has not received a complete independent security review. Proposed behavior is in [ARCHITECTURE.md](ARCHITECTURE.md); sequencing is in [ROADMAP.md](ROADMAP.md).

## Phase 1 remediation status (0.2.0)

This section records subsequent implementation evidence. All original findings and baseline line references below remain historical facts; disabling obsolete code does **not** close the replacement domain findings.

| Findings | Current status / supporting evidence |
| --- | --- |
| A01, A02, A13, A17 (import/identity/time/queries) | Contained, replacement open. Importer and sales helpers cannot be declared by direct include; bootstrap never registers them; no list-view backfills or import jobs. `FoundationTest::test_legacy_entry_points_are_unreachable_even_when_included` and `test_public_requests_do_not_install_or_repair` |
| A03–A10, A12, A18 (ticketing/artifacts/commerce/admission) | Contained, replacement open. All old product/issuance/cleanup/artifact/scanner files quarantined and omitted from ZIP; no Woo callbacks or AJAX/action mutations. Containment test dispatches legacy action/Woo/job hooks and verifies no new posts; no checkout, QR, HPOS or admission correctness claim |
| A11 (permissions) | Foundation remediated; future domain acceptance open. Explicit dedicated role grants, mapped object helper and POST/nonce/capability checks. Integration tests cover scoped roles, anonymous/direct requests, object type/mapped permissions, CSRF and schema-blocked settings writes. Inspector has no settings or override access |
| A14 (errors/prerequisites/recovery) | Foundation remediated; importer/artifact recovery open. Norwegian diagnostics, prerequisites, redacted failure marker, ordered checkpoints, concurrent installer/write exclusion, failure/retry tests and first-install recovery before capabilities exist |
| A15 (tests/CI/build/runtime) | Foundation tooling implemented. Locked PHPUnit/WPCS/ESLint tools; actual real-WP tests in CI; deterministic allowlisted ZIP and clean packaged activation/deactivation without Woo. See [exact verification](VERIFICATION.md), [runtime matrix](RUNTIME.md), `.github/workflows/ci.yml`, `tools/verify-build.py` |
| A16 (migrations/public contracts) | Migrations implemented and failure-tested. Website schemas and synthetic fixtures documented; runtime public endpoints remain Phase 5 work, not claimed implemented |
| A19 (UI/packaging/dependencies) | New foundation UI is Norwegian; no unused vendor/QR/scanner code in release. Historical library origin/collision review remains open before reuse. Original third-party licenses are preserved in the repository |

No production data was imported, no domain modules were enabled and no live website was contacted. Future role/publication/hero/source/commercial/rental decisions remain with the owner. The [roadmap](ROADMAP.md) records Phase 1 status separately from later production gates.

## Current implementation inventory (audited 0.1.0 baseline)

| Area | Actual implementation and entry points |
| --- | --- |
| Bootstrap | `bjornevatn-il-wp-plugin.php:15-29` defines version/path constants and starts `BIL_WP_Plugin`; `includes/class-plugin.php:8-41` loads all modules on `plugins_loaded`. Procedural prefixed functions with one coordinating class; WooCommerce modules guard hook registration. |
| Administration | `admin-menu.php:6-30`, `admin-dashboard.php:21-66`, `admin-settings.php:21-124`: common menu, product/season status, club name/logo and season settings. Mostly `manage_options`. |
| Product setup | `install.php:6-40,64-97`: every authorized admin initialization finds/creates published `BIL-SEASON` and `BIL-MATCH` products, stores IDs and forces SKU/virtual metadata. New products have no price. No versioned installer or migration framework. |
| Matches | `kampimporter.php:8-30,42-98`: public REST-enabled `fotballkamp` CPT, `fotballkamp_lag` taxonomy and manual calendar import. Taxonomy is registered but not populated by import. No scheduled synchronization. |
| Match sales | `match-sales.php:6-17,37-45,398-468`: private `billettsalg_kamp` CPT with copied match details, source WP post ID, computed key and activation state. Administrative activation/deactivation and list columns. |
| Product input | `woocommerce-match-product.php:6-18,95-397` and `woocommerce-season-product.php:6-18,59-292`: classic product form selections and JavaScript attendee fields; POST validation, cart data and WooCommerce line-item metadata. Season/presale selection exists. |
| Ticket issuance | `woocommerce-match-tickets.php:11-71,103-171`, `woocommerce-season-tickets.php:11-55,87-150`: completed-order hooks, name-based existence checks and one private CPT record per extracted attendee. Billing-name fallback. |
| Ticket administration | `tickets.php:13-39,53-114,283-313`: private `billett` CPT, metabox, editable name/type, readonly commercial references and manual artifact actions. |
| PDF | `pdf.php:6-156,159-260`: manual A6 Dompdf rendering with club logo, optional QR URL, ticket identity and match/season details; upload attachment storage. |
| QR and admission | `qr.php:6-11,79-179,182-329`: manual PHP QR image generation, administrator scanner page, authenticated AJAX lookup and scan counters. `assets/js/bil-wp-scan.js:78-164`: camera, jsQR decoding, local cooldown and override UI. |
| Lifecycle | `woocommerce-ticket-cleanup.php:11-53`: hard-deletes tickets on leaving completed status and on legacy order-post deletion. |
| Dependencies | Checked-in Dompdf distribution and Composer-generated autoload metadata under `lib/`; Arase QR code source under `includes/qr-lib/`; browser jsQR bundle. No application-level dependency manifest/lock or build tooling. |

All PHP paths in the remaining findings are relative to `includes/` unless otherwise stated.

### Existing storage and relationships

No custom tables or `register_post_meta` schemas exist in application code. `constants.php:9-49` centralizes most existing identifiers.

| Entity | Stored fields / relationship |
| --- | --- |
| `fotballkamp` | `kamp_tidspunkt` (Oslo wall-time string), `kamp_sted`, `kamp_hjemmelag`, `kamp_bortelag`, `kamp_importert`; lazily populated `bil_match_key`. Team taxonomy has no team-register relationship. |
| `billettsalg_kamp` | `billettsalg_tidspunkt`, `billettsalg_sted`, `billettsalg_hjemmelag`, `billettsalg_motstander`; `fotballkamp_id` is a **local post ID**, not a FIKS identifier. `bil_match_key` joins by derived identity; activation uses both `billettsalg_active` and legacy `billettsalg_aktiv`. |
| `billett` | `eier_navn`, `unik_kode`, `billett_type`, `ordre_id`, `produkt_id`, `sesong_aar` or `billettsalg_kamp_id`, optional `kamp_label`; PDF/QR attachment IDs and generated flag; scan count, first/last timestamps and last inspector ID. No order-item/holder-slot identifier or lifecycle state. |
| WooCommerce line item | Match ID/key/labels or `bil_season_year`; holder-name array under `Navn på eier`. Match issuance writes generated markers, but does not use them as an atomic issuance guard. |
| Options | Product IDs, club name/logo, current year/presale and `wp_kampimport_fiks_id`. |
| Files | Public upload-tree PDF/PNG files named from the ticket code, with WordPress media attachments. |

### Bundled dependency inventory

`lib/vendor/composer/installed.json` records Dompdf **3.1.4** (lines 4-5), php-font-lib **1.0.1** (71-72), php-svg-lib **1.0.0** (119-120), masterminds/html5 **2.10.0** (168-169) and sabberworm/php-css-parser **8.9.0** (238-239). QR source identifies Kazuhiko Arase/MIT in `includes/qr-lib/qrcode.php:3-12`; no package/version manifest establishes the exact bundled jsQR release. The tracked library tree is about 11 MB. These are inventory facts, not a vulnerability scan or a claim that dependencies are current/secure.

## Severity definitions

- **P0:** immediate critical incident/blocker requiring emergency response, such as demonstrated unrestricted compromise or confirmed live catastrophic loss.
- **P1:** high risk to data integrity, admission, privacy or paid fulfillment; resolve before production dependence on that workflow.
- **P2:** significant reliability, compatibility, maintainability or correctness issue; address in planned hardening.
- **P3:** lower-impact consistency/documentation issue.

No P0 incident was established. This does not imply safe production operation. P1 is used for destructive code paths without assuming a production incident occurred.

## Confirmed findings

### A01 — P1: destructive import precedes retrieval and validation

**Evidence:** `kampimporter.php:43-60` queries imported matches and permanently deletes them at lines 53-54, then calls suppressed `file_get_contents` at line 57. An empty response returns zero after deletion. Nonempty HTML/error text or an unparseable calendar also yields no replacement events (`60-98`). The query uses default post status, so this is not a claim that every possible status is deleted.

**Risk:** network/source/parser failure removes published imported matches; every successful refresh also changes local IDs and removes local metadata/editorial changes. Match-sale source references can dangle. Historical events are discarded because only future parsed events are recreated.

**Remediation:** retrieve using WordPress HTTP APIs with timeout/status/body limits, parse and validate a complete candidate set before mutation, upsert by stable external identity, retain last good records on failure and report errors distinctly from a valid empty calendar. No delete-and-recreate synchronization. Add failure fixtures before changing the importer.

### A02 — P1: match identity changes when fixtures move

**Evidence:** importer `64-92` reads DTSTART/SUMMARY/LOCATION but no UID/external match ID, revision or cancellation status. `match-sales.php:299-315` hashes lowercased team names plus date/time; `334-343` preserves an existing hash. `436-453` copies details and stores the current local source ID only when sales are activated/updated.

**Risk:** reimport of a rescheduled fixture has a new key and new post ID; existing sale/tickets remain attached to old copied details. Cancelled fixtures have no explicit state. Repeated equivalent imports can reconnect by hash, but that is not stable external identity or automatic reconciliation.

**Remediation:** verify the upstream UID/API semantics and permitted source access with real fixtures. Persist source namespace and immutable external ID, update schedule/status in place, preserve editorial fields and sales references. No legacy hash mapping is required for the clean installation; source identity must still be verified.

### A03 — P1: admission ignores match eligibility and is not atomic

**Evidence:** `qr.php:255-306` accepts code/force only, looks up any eligible post status via `post_status => any`, checks a global count and updates postmeta in separate operations. It never checks order status, match, ticket type or season eligibility. `309-327` retains only first/last/count and last operator. Override is available to the same `manage_options` caller.

**Risk:** wrong-match or expired-season tickets can be accepted; a season pass becomes globally “already scanned” after its first event; two devices can both read zero and return valid. Counters are not an audit history, and forced admission is not separately accountable.

**Remediation:** require an authorized match context and active entitlement; enforce a unique `(ticket, match)` admission in a transactional table, atomically with lifecycle validation. Preserve every attempt/override outcome with operator/time and an explicit override policy.

### A04 — P1: issuance collapses paid holders and permits concurrent duplicates

**Evidence:** match `woocommerce-match-tickets.php:50-55,103-134` and season `woocommerce-season-tickets.php:48-53,87-118` identify an existing ticket by order + match/season + **name**, without order item or holder index. Existence check and post insertion are separate operations. Issuance loops extracted names, not paid quantity; missing names fall back to a single billing name (`match:74-96`, `season:58-80`). Match markers are written at `61-70` even when some individual creations fail and are not read as a guard.

**Risk:** two holders with the same name, including separate order lines, receive only one ticket in serial execution. Simultaneous callbacks can create duplicates. Quantity changes or incomplete metadata are not reconciled; interrupted post/meta writes have no recoverable state model.

**Remediation:** unique database issuance key `(order_item_id, holder_index)` independent of name; validate holder count against paid quantity and refund allocation. Make repeat/concurrent callbacks safe and recover partially completed artifacts independently of issuance.

### A05 — P1: short ticket codes have no uniqueness guarantee

**Evidence:** match `169-171`, season `148-150` generate an order-prefixed four-character random suffix, uppercased, with no collision check or unique index. Scanner `qr.php:269-282` uses the first matching ticket; files use code-based paths (`qr.php:110-111`, `pdf.php:123-124`).

**Risk:** collisions within an order/type can alias holders and overwrite artifacts. Order IDs are exposed in bearer codes and filenames; the suffix provides a limited search space. This audit does not claim a successful brute-force attack; AJAX admission itself requires administrator permission.

**Remediation:** high-entropy opaque credentials with enforced uniqueness and no bearer tokens in logs/public listings. Consider hashed token lookup in private storage.

### A06 — P1: QR rendering fixes capacity below generated ticket-code length

**Evidence:** `qr.php:171-174` uses `new QRCode`, `addData`, `make` without selecting capacity. Bundled `qr-lib/qrcode.php:38-41` defaults to version 1/high correction; `127-138` does not resize. Its own table (`587-588`) allows 10 alphanumeric characters at version 1/high correction, while even `BIL-MATCH-1-ABCD` is 16. Overflow calls `trigger_error(..., E_USER_ERROR)` at `353-358`. The automatic size helper at `462-480` is not used.

**Risk:** normal generated ticket codes exceed configured QR capacity and hit a fatal overflow path before PNG creation. This conclusion is verified by code/capacity analysis, **not** an executed PHP reproduction in this environment.

**Remediation:** choose sufficient/automatic capacity and turn failures into recoverable errors; test round-trip decoding of real match/season code lengths on supported PHP/GD and mobile scanner combinations.

### A07 — P1: private tickets produce publicly addressable bearer artifacts

**Evidence:** PDF `110-140,180-185,230-254` and QR `98-127` write to the standard uploads tree and register media attachments containing code/name or bearer QR. `tickets.php:270-280` returns direct attachment URLs. There is no plugin-controlled download authorization. Cleanup `woocommerce-ticket-cleanup.php:51-52` deletes posts only, with no attachment cleanup callback in application code.

**Risk:** possession/discovery of a file URL exposes holder identity and a reusable credential, independently of private CPT settings. Order cancellation need not remove the files. Actual web-server/CDN accessibility and retention are deployment-dependent and were not probed.

**Remediation:** protected storage plus authenticated owner/staff downloads (or explicitly approved expiring delivery links), revoke entitlements independently of file deletion, and retention/export/erasure rules from the first production release. No legacy artifact migration is required.

### A08 — P1: lifecycle cleanup destroys history and does not allocate refunds

**Evidence:** `woocommerce-ticket-cleanup.php:15-20,37-52` permanently deletes all related tickets on **any** transition out of completed, including administrative moves back to processing. There are no partial-refund/item-refund handlers. Only completion generates tickets (`woocommerce-*-tickets.php:11`).

**Risk:** scan history/identity is destroyed, completed → processing → completed can issue fresh credentials, partial refunds are not mapped to holders, and returning to a paid status has no controlled reactivation history. A successful payment does not necessarily produce completed status for every product/payment configuration.

**Remediation:** explicit entitlement lifecycle and idempotent item/holder refund handling; preserve audit records and revoke access, define issuance trigger with owner/payment requirements. Do not infer payment or cancellation policy solely from one status transition.

### A09 — P2: HPOS compatibility is incomplete/unverified

**Evidence:** issuance uses `wc_get_order`, order getters and line-item metadata APIs (good foundation). Cleanup `woocommerce-ticket-cleanup.php:12,23-29` relies on `before_delete_post` and `shop_order`, which is not a storage-independent WooCommerce order-deletion lifecycle. No HPOS compatibility declaration exists in the bootstrap or module registration.

**Risk:** HPOS-only order deletion is not reliably covered by this post hook; compatibility cannot be asserted even though most order reads/writes use WooCommerce APIs.

**Remediation:** use WooCommerce order lifecycle APIs/hooks, then test HPOS authoritative storage with synchronization both disabled/enabled and legacy storage; declare compatibility only after evidence. Do not move WooCommerce orders into plugin tables.

### A10 — P2: checkout integration targets classic forms, with validation gaps

**Evidence:** `woocommerce-match-product.php:11-18,197-205,221-261,371-395` and `woocommerce-season-product.php:11-17,162-218` collect `$_POST` product inputs and use classic checkout line-item/process hooks. No Store API extension schema, request validation or block input integration exists. The classic final match check skips a missing match ID (`387-389`) and tests only active flag, not published type/status or kickoff. `match-sales.php:499-519` returns all published active sales without future-date filtering. Season selection/names are not revalidated against final cart quantity at checkout.

**Risk:** block/Store API purchases have no supported input contract; exact block behavior depends on WooCommerce version and must be tested. Cart quantity changes can desynchronize holder count; expired or malformed cart selections can survive incomplete final checks.

**Remediation:** share domain validation across classic/Store API paths, check required identity, eligibility and quantity before order creation, and implement supported block extension points. Add cart update, deactivated/unpublished/past fixture and missing-metadata tests.

### A11 — P2: capabilities do not isolate editorial, ticket and admission access

**Evidence:** `tickets.php:30-39` and `match-sales.php:37-45` omit custom capability mappings, leaving default post capabilities; menu/settings/scanner/import use `manage_options` (`admin-menu.php:10`, `qr.php:256`, `kampimporter.php:152`). Ticket mutation checks `edit_post` (`tickets.php:292`, `pdf.php:18`, `qr.php:35`). Ticket type is arbitrary sanitized text (`tickets.php:296-312`).

**Risk:** menu hiding is not an authorization boundary; users with default post-editing capabilities can have broader CPT access than intended, while inspectors require full settings privilege. Invalid ticket types can be stored. Exact role exposure must be checked against installed role customizations.

**Remediation:** explicit capability maps and per-action object checks, dedicated inspector/override capabilities and allowlisted ticket states/types. Test direct edit URLs, AJAX and REST as each role.

### A12 — P2: scanner inserts untrusted QR text into HTML

**Evidence:** `assets/js/bil-wp-scan.js:22-25,70-75` passes unknown scanned text returned in `response.code` (or `lastCode`) to `innerHTML`. Server `qr.php:262,278-279` applies `sanitize_text_field`, but a scanned string consisting entirely of HTML markup can be stripped to an empty `response.code`, causing the client to use the raw `lastCode` fallback. Other response fields are also interpolated (`38-44`).

**Risk:** scanner DOM output is an injection sink accessible through physical QR input; server sanitization is not context-aware HTML escaping. A browser exploit has not been executed here, so exploitability of particular payloads remains untested.

**Remediation:** construct DOM nodes using `textContent` for every dynamic value; retain fixed markup separately. Test adversarial scanned strings and API data in a browser.

### A13 — P2: mixed time semantics and incomplete calendar parsing

**Evidence:** importer `64-68` captures a timestamp substring and treats it as Europe/Oslo, ignoring `Z`/TZID semantics, folded lines, date-only events and calendar escaping/status. `match-sales.php:308-315` and `pdf.php:301-308` use PHP-default timezone parsing; product `348-368` interprets stored strings in the WP timezone. `woocommerce-match-product.php:343-345` and `admin-settings.php:26` pass `current_time('timestamp')` (offset timestamp) into `wp_date`, potentially applying the site offset again. `install.php:53-54` defaults current season to UTC year + 1, unlike UI fallbacks to current year.

**Risk:** UTC events may shift, site timezone changes alter interpretation, DST/season boundaries disagree, unsupported valid calendars can silently lose events. Upstream actual date encoding is unknown.

**Remediation:** explicit source timezone parsing and validation, UTC instants for comparisons/storage and WP timezone for display; fixtures for Oslo summer/winter/DST and UTC calendars. Define season boundaries explicitly.

### A14 — P2: limited error handling, diagnostics and recoverability

**Evidence:** importer `57-58,81-95` suppresses transport errors, has no explicit request timeout/status validation and increments count even when insertion returns zero (`wp_insert_post` is called without error-return flag). `151-175` treats valid zero-event results as error. PDF `55-56` and QR `94-95` delete old artifacts before replacement succeeds. PDF catches only `Exception` around rendering (`99-103`); QR assumes GD (`171-177`), and Dompdf required extensions are listed in `lib/vendor/composer/installed.json:20-27` without plugin diagnostics. PDF enables arbitrary remote image loading (`pdf.php:93-95`) from configured logo URLs.

**Risk:** silent/misreported import failures, lost usable files on regeneration, fatal missing-extension/overflow paths, and avoidable server-side remote requests. No unrestricted SSRF exploit or library CVE is established by this audit.

**Remediation:** structured errors and WooCommerce logger integration with redaction, prerequisite diagnostics, bounded WP HTTP requests, safe local/allowlisted image resources and atomic file replacement. Keep last successful artifact until replacement is stored.

### A15 — P2: no application test suite, CI or reproducible release process

**Evidence:** tracked tree contains no application tests, root Composer/npm manifest, lockfile, PHPCS/PHPUnit configuration, `.github` workflow or packaging script. `lib/vendor/dompdf/dompdf/phpunit.xml` is upstream configuration, not a plugin suite. Header `bjornevatn-il-wp-plugin.php:5-7` declares 0.1.0/PHP 8.0 but no WordPress/WooCommerce tested matrix. Libraries are committed rather than resolved through an application lockfile.

**Risk:** data-loss/concurrency regressions and missing release files go undetected; no evidence establishes WordPress/WooCommerce/HPOS/block support. PHP 8.0 is an outdated baseline; choose maintained target versions rather than claiming current compatibility.

**Remediation:** introduce focused integration tests and fixture tests, WPCS/static checks, supported-version matrix, dependency inventory/update policy and reproducible plugin ZIP/smoke test preserving required licenses/runtime dependencies. Do not package upstream test/dev material unnecessarily.

### A16 — P2: missing public metadata contracts and migration infrastructure

**Evidence:** matches/taxonomy expose REST (`kampimporter.php:19,29`), but application code registers no typed/authenticated post metadata, custom REST routes or documented builder query contract. Installer only does admin-time product setup (`install.php:6-40`); opportunistic match-key backfill runs on list views (`match-sales.php:349-374`).

**Risk:** Etch/Bricks can query core posts, but useful match details have no standard REST schema; builder-specific ad hoc access would duplicate policy. Future renames/table moves have no version/checkpoint/reconciliation mechanism.

**Remediation:** publish allowlisted typed editorial data and shared query helpers, keep sensitive data private; establish versioned database migrations for future production upgrades. Redesign CPT/meta/internal contracts for the clean installation without legacy adapters or aliases.

### A17 — P2: unbounded queries and read-time work limit scale

**Evidence:** importer `47-54`, sales `404-416,499-519` and cleanup `37-52` fetch unbounded sets. Ticket existence checks perform multi-postmeta queries for each holder (`woocommerce-match-tickets.php:103-134`, season equivalent). Sales list rendering looks up sale records per row (`match-sales.php:226-233`); list loading backfills keys (`349-374`). Product setup writes metadata each privileged admin request (`install.php:24-39,95-97`).

**Risk:** growing orders/fixtures increase database work and request duration; operational edits become migration triggers. No load benchmark was run and no throughput claim is made.

**Remediation:** paginated/batched jobs, bounded public queries and measured caching with invalidation; indexed unique transactional keys for issuance/admission. Avoid premature wholesale replacement of editorial CPTs.

### A18 — P2: activating a new sale does not make it selectable

**Evidence:** `match-sales.php:425-429` creates a new sale as `draft`; activation at `455-456,471-474` sets flags but never publishes it. The product picker queries only `publish` (`499-502`), and selection validation also requires `publish` (`woocommerce-match-product.php:86-92`).

**Risk:** a newly activated sale is shown as active in admin but is absent from the purchase dropdown until separately published. No end-to-end execution was performed; this is a verified mismatch between creation and query conditions.

**Remediation:** define the distinction between editorial publication and sales activation, make the new workflow explicit and test activation through product selection.

### A19 — P3: minor consistency and packaging debt

**Evidence:** English interface fragments remain (`admin-dashboard.php:48`, `tickets.php:108-110`, `qr.php:257,266`); PDF loader duplicates a fallback path (`pdf.php:164-168`). `lib/dompdf` is an empty tracked file, whereas the active loader uses `lib/vendor/autoload.php`. Third-party global class names (`QRCode`, `Dompdf`) are reused if already loaded (`qr.php:153-163`, `pdf.php:159-177`).

**Risk:** inconsistent Norwegian UI, confusing maintenance paths and dependency-version collisions with other plugins. A collision has not been reproduced.

**Remediation:** translate remaining user-facing strings, document/clean distribution layout in a later PR and assess dependency isolation only if needed; avoid adding a framework merely to solve hypothetical conflicts.

## Security and privacy controls worth preserving

Admin import/settings/sales actions already check capabilities and nonces (`kampimporter.php:151-159`, `admin-settings.php:21-45`, `match-sales.php:260-269`). Ticket saves check object edit permission and nonce (`tickets.php:283-312`). PDF/QR handlers validate ticket type in generation functions and object permission in handlers. Most PHP templates use `esc_html`, `esc_attr`, `esc_url`; PDF text is escaped. Ticket CPT is not publicly queryable. These are useful foundations, but they do not protect direct upload URLs or provide business-level roles.

Holder names, order links, credentials and inspector IDs/timestamps are personal/security-sensitive data. No plugin privacy exporter/eraser, retention process, consent/visibility model or per-attempt audit log exists. Define retention alongside WooCommerce accounting obligations; do not erase financial records indiscriminately. Contact publication and Spond links will need separate visibility decisions before any public schema includes them.

## Compatibility assessment

| Surface | Verified evidence | Runtime status |
| --- | --- | --- |
| WordPress | Standard hooks/CPT/taxonomy/options/media APIs; ABSPATH guards in most application files | No activation, multisite, PHP lint or supported WP matrix executed |
| WooCommerce absent | Modules guard hook registration; dashboard product helpers guard missing functions | Static evidence only; no no-Woo smoke test |
| Classic product/cart/checkout | Existing hooks, field renderers and order-item persistence | Not end-to-end tested; A04/A10 remain |
| Block product/checkout / Store API | No dedicated extension/input contract | Unsupported by evidence; do not advertise compatibility |
| HPOS | Order CRUD used for issuance; legacy deletion hook remains | Unverified/incomplete; A09 |
| Etch / Bricks | Core match CPT/taxonomy REST discovery, direct WP post/meta access possible | Neither builder installed/tested; no business logic depends on either today |
| PDF/QR/camera | Bundled rendering/scanning paths | QR capacity defect confirmed statically; no rendering/mobile camera validation |

## Useful existing code and concepts to preserve

Reuse the small-module bootstrap concept, shared Norwegian menu/settings, WooCommerce SKU discovery where still appropriate, WooCommerce ownership of orders/payments, validated holder arrays, purchase snapshots, nonce/object-permission checks and escaped PHP output. Manual artifact tools and scanner warnings/override concepts may be reused after security/integrity tests. The sale snapshot illustrates why historical purchase details matter; it does not justify retaining the old sale CPT or hash linking.

No production data or 0.1.0 compatibility must be preserved. Choose new English CPT/meta/API identifiers and authoritative transactional stores as needed; omit old ticket CPT duplication, activation aliases, backfills and transitional adapters. Preserve all findings A01–A19 as verified baseline defects; replacements must satisfy their security/correctness requirements before use. Findings are not closed merely because old code is disabled.

## Implementation direction after owner confirmation

The revised roadmap begins with architecture, installation, permissions, tests and CI, including disabling unsafe old workflows at server-side registration/entry points. Replace affected modules directly rather than scheduling temporary repairs to discarded import/QR/scanner code. Keep unfinished workflows inaccessible until tested replacements are enabled. This documentation-only PR does **not** disable any existing code: the unchanged 0.1.0 build remains unsafe for deployment or real transactions. Future production upgrades require ordered versioned database migrations from the first clean release.

## Missing functionality against the platform goals

- **Teams:** no team CPT, descriptions/images/heroes, multiple staff/contact visibility, valid-period training rules or Spond fields. A name taxonomy is not a team register.
- **Matches:** no automatic schedule/locking/retries, stable source identity, cancellation/reschedule reconciliation, club-team mapping, bounded upcoming query contract, priority or hero resolution.
- **Tickets:** basic issuance exists; automatic PDF/QR delivery, robust idempotency, per-holder quantity/refund reconciliation and explicit invalidation are missing.
- **Season passes:** year/presale selection exists; reusable match-specific entitlement validation and configurable eligibility are missing.
- **Admission:** camera UI exists; dedicated inspector role, match session, atomic acceptance, complete history and accountable overrides are missing.
- **Rental:** no availability, pricing, holds/reservations/payment, conflict prevention or cancellation module.
- **Sponsors:** no sponsor CPT, logos/tiers/validity/order fields.
- **Operations:** common menu and basic status exist; operational diagnostics, job health, migrations, privacy workflows, roles and release readiness are missing.

Absence here means absent from this repository's implementation, not necessarily absent from other site plugins or club processes.

## Verification performed

- Reviewed all 16 top-level `includes/*.php` modules, plugin entry point, scanner JS, QR integration/library capacity path, bundled Composer metadata/autoload prerequisites, README and tracked configuration.
- **No automated application tests exist.** There is no project test command to run. Upstream Dompdf PHPUnit configuration is not an executable plugin suite and its test dependencies are not bundled.
- `php --version`: **failed, exit 127 (`php: command not found`)**. PHP syntax checks and executable QR reproduction could not run; no PHP checks are claimed as passed.
- `node --check assets/js/bil-wp-scan.js` and `node --check assets/js/jsqr.js`: **passed** on Node v24.22.3. These are syntax checks, not browser/admission tests.
- No live imports, checkouts, payment/refund requests, database mutations or production probes were performed.
- Documentation-only diff and relative links are checked before commit; these checks do not validate plugin behavior.

## Owner decisions and remaining clarification

The clean-install/builder direction is resolved below. Clarify remaining decisions before dependent implementation; none is silently assumed:

1. **Resolved:** no production data exists and the website starts on clean WordPress; Etch is selected, with Bricks remaining viable through standard interfaces. Confirm supported WordPress/PHP/WooCommerce/builder versions and hosting/backup tooling for future production operations.
2. Which teams/competitions/home and away matches are in scope? What is the approved FIKS source, stable identity contract, polling rate and right to use/cache it? Real response samples are needed.
3. What is the club's canonical timezone, season boundary, admission window, re-entry policy and eligible season-pass match set? How are postponed/cancelled fixtures treated commercially?
4. Should paid processing orders issue tickets, or only completed orders? How should partial refunds select holders, transfers/name changes work and passes be revoked/reactivated?
5. Who may edit teams/sponsors, publish each contact field/Spond link, inspect tickets and override scans? What personal-data retention and delivery policies are required?
6. What hero fallback/priority rules should the website use? Which public fields should be exposed to both builders? Builder compatibility must be demonstrated using the chosen installed versions.
7. For rental: resources, timezone, duration/buffer rules, payment/hold expiry, pricing, cancellation and manual override policy remain undecided.
8. Agree supported PHP/WordPress/WooCommerce versions, checkout modes, expected event volumes/devices, hosting job execution and release channel. No capacity or availability SLA is invented here.
