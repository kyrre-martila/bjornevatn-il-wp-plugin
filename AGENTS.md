# Repository development instructions

## Scope and sources of truth

This repository is `kyrre-martila/bjornevatn-il-wp-plugin`, a single modular WordPress plugin for Bjørnevatn IL. Reuse useful audited code. The owner confirmed no production data and a clean WordPress installation; 0.1.0 identifiers, schemas and internal APIs may be redesigned without compatibility layers. Read `docs/AUDIT.md`, `docs/ARCHITECTURE.md` and `docs/ROADMAP.md` before platform work. The architecture/roadmap are proposals, not evidence that features exist or blanket authorization to implement all phases.

For each task inspect actual code, hooks and consumers; do not rely on README/old PR claims. Keep the requested PR scope small. Documentation-only tasks must not modify application code, schemas, dependencies or functionality. Do not rewrite/restructure the application as an incidental cleanup. Record owner-dependent decisions and make progress on independent work without inventing requirements.

## Coding conventions

- Use English source identifiers and technical documentation; Norwegian user-facing strings, with the `bjornevatn-il` text domain for translatable plugin text.
- Use standard WordPress/WooCommerce APIs and WordPress coding/security conventions for changed code. Respect surrounding formatting for minimal patches; no unrelated repository-wide reformat.
- Retain `bil_wp_`/`BIL_` prefixes for procedural/global identifiers. New namespaced classes are acceptable when useful; avoid a framework or abstraction for its own sake.
- Register module hooks explicitly through the bootstrap. Keep business rules independent of admin forms, REST handlers, JavaScript and page builders. Etch/Bricks adapters consume common WP data/query APIs.
- Keep team/match/sponsor/public modules usable without WooCommerce. WooCommerce owns orders, totals, payments and refunds; use its CRUD/lifecycle APIs so HPOS does not depend on order posts.
- Validate time against explicit source/site timezone semantics; store transactional instants in UTC and format with WP timezone APIs. Do not pass offset `current_time('timestamp')` values as Unix timestamps to `wp_date`.
- Preserve third-party licenses. Do not hand-edit bundled libraries or add dependencies without a concrete requirement, version/origin/update plan and packaging verification.

## Security and integrity

- Check capabilities and object scope on every mutation/private endpoint. Menu visibility is not authorization; nonces prevent CSRF and do not grant permission. Use dedicated inspector/override capabilities.
- Validate types, shape, size, allowed values and domain eligibility before mutation; unslash request text, sanitize on input and escape for the actual output context. JavaScript inserts dynamic values with `textContent` or equivalent safe DOM operations.
- Public REST metadata/projections are explicit allowlists with schemas/permissions. Hidden staff contacts, Spond credentials, holder names, order references and bearer ticket codes must not leak into public HTML, REST, media URLs, caches or logs.
- Use prepared SQL for plugin-owned tables; standard APIs for WP editorial data and WooCommerce commerce data. Uniqueness/concurrency requirements must have database enforcement, not only check-then-insert code or client cooldowns.
- Ticket issuance identity is order item + holder slot, never a person's name. Refund/cancellation revokes entitlement with accountable history; do not hard-delete operational history by default.
- Admission validates selected match, lifecycle and eligibility atomically with duplicate protection. Overrides require explicit permission/reason and a recorded outcome.
- Match synchronization must preserve last good data on transport/parser/validation failure and update by verified stable external identity. Never delete old imports before fetching/validating replacements. Do not infer cancellation from absence without an upstream contract.
- Bound remote requests and public queries. Use WordPress HTTP APIs, trusted endpoints, explicit timeouts/status validation and redacted diagnostics. Generate replacement files successfully before retiring current artifacts.

## Testing and verification

At the audit baseline there is **no automated application test suite**, CI or project test command. The vendored Dompdf PHPUnit file is not a plugin suite. Do not claim tests passed when they do not exist or a runtime is unavailable.

For future behavioral changes add focused tests of the changed invariants/failure modes. Prioritize failed/partial import preserving data, external reschedules/cancellations, timezone/DST, same-name holders, repeated/concurrent issuance, partial refunds, concurrent scans, protected downloads and overlapping reservations. Do not add tests solely to mirror trivial implementation details.

Run existing checks and checks appropriate to changed behavior. PHP lint is not an integration test; JS syntax is not a camera test. Record exact commands/results, relevant versions and environmental limitations. Never test destructive imports/refunds against production. Use local/staging fixtures without real personal data.

Before declaring WooCommerce support, test classic and block/Store API paths, HPOS authoritative storage with sync disabled/enabled and legacy order storage on the agreed version matrix. Test activation without WooCommerce. Verify Etch and Bricks through shared standard data contracts on actual selected versions before claiming builder compatibility.

## Clean installation and future upgrades

- The clean-install decision is confirmed; do not reopen production-data uncertainty or add 0.1.0 adapters, alias fields, backfills, dual storage or migration reports. Choose coherent English identifiers and one authoritative store per domain. Preserve useful code, not obsolete storage contracts.
- Establish ordered versioned database migrations, installed-version tracking, safe repeat installation and upgrade failure/retry tests in the foundation phase. Add resumable batches only when a concrete future upgrade needs them.
- After production launch, preserve released data/API contracts or provide an explicit versioned upgrade. Document backup/restore and rollback/forward-recovery limits for real upgrades; reverting files alone is not a rollback after new orders/scans.
- Do not reset shared development data without task authorization. Deactivation/uninstall must not erase data automatically; deletion requires explicit authorization and a retention plan.

## Safe replacement development

The first implementation PRs must disable registration of unsafe old importer, product setup, issuance/cleanup, artifact and scanner workflows while replacements are developed. Gate server entry points, scheduled jobs and WooCommerce callbacks as well as admin links; menu hiding alone is insufficient. Verify direct requests/callbacks cannot invoke old behavior. Do not spend temporary repair PRs on modules that will be replaced before production.

Enable each replacement only after its permission/integrity acceptance criteria pass. Keep incomplete commerce, admission and rental paths unavailable in website-only/shared builds, with synthetic helpers restricted to explicit test environments. The documentation PR itself must not implement these changes and does not make unchanged 0.1.0 safe to deploy.

## Documentation and future Codex tasks

Update affected contracts, README/setup instructions, migration/runbook notes and audit finding status when implementation changes them. Link findings to remediation evidence; do not rewrite historical static findings as if behavior was tested at audit time. Keep requirements, proposals, verified behavior and assumptions distinct.

Each PR describes the concrete problem and resulting behavior, scope, dependencies, data/compatibility effects, tests actually run and unresolved risks/owner decisions. Source findings need accurate file/line references or reproducible evidence. Do not expose secrets/personal data in examples, logs or commits. Documentation-only PRs verify their diff and links and explicitly state that functionality was unchanged. Do not merge or deploy unless the task authorizes it.
