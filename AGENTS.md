# Repository development instructions

## Scope and sources of truth

This repository is `kyrre-martila/bjornevatn-il-wp-plugin`, a single modular WordPress plugin for Bjørnevatn IL. Treat current code and stored identifiers as a valuable foundation. Read `docs/AUDIT.md`, `docs/ARCHITECTURE.md` and `docs/ROADMAP.md` before platform work. The architecture/roadmap are proposals, not evidence that features exist or blanket authorization to implement all phases.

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

## Migrations and backward compatibility

- Never assume production data exists or is absent. Inventory and document both clean-install and existing-data paths until confirmed.
- Preserve existing CPT/meta/option names, SKUs, post IDs, order-item snapshots, ticket codes and external interfaces where practical. Existing Norwegian storage identifiers are legacy contracts, despite the English naming convention for new code.
- Schema/data changes require explicit versioning, resumable bounded batches, dry-run/reconciliation output, backup/restore and rollback/recovery instructions. Reverting files alone is not a rollback after new orders/scans.
- Separate additive schema, backfill, authority cutover and destructive cleanup when feasible. Never silently map ambiguous legacy matches/holders; report them for review. Do not fabricate per-match scan history from global counters.
- Deactivation/uninstall must not erase data automatically. Destructive cleanup needs explicit task authorization and a documented retention/migration plan.

## Documentation and future Codex tasks

Update affected contracts, README/setup instructions, migration/runbook notes and audit finding status when implementation changes them. Link findings to remediation evidence; do not rewrite historical static findings as if behavior was tested at audit time. Keep requirements, proposals, verified behavior and assumptions distinct.

Each PR describes the concrete problem and resulting behavior, scope, dependencies, data/compatibility effects, tests actually run and unresolved risks/owner decisions. Source findings need accurate file/line references or reproducible evidence. Do not expose secrets/personal data in examples, logs or commits. Documentation-only PRs verify their diff and links and explicitly state that functionality was unchanged. Do not merge or deploy unless the task authorizes it.
