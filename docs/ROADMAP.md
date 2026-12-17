# Development roadmap

Revised 2026-12-05 following confirmed owner decisions: no production data exists and the website starts on a clean WordPress installation. Redesign schemas, CPT identifiers, metadata and internal APIs directly, reusing useful code without maintaining 0.1.0 compatibility. No legacy adapters, backfills, dual storage or transitional migration reports are needed. Versioned database migrations are required for **future production upgrades** from the first new release.

Phase 1 is implemented as one cohesive 0.2.0 foundation PR after merged PR #14. Later phases remain planned and unavailable. Finding IDs reference [AUDIT.md](AUDIT.md); target boundaries/storage are in [ARCHITECTURE.md](ARCHITECTURE.md). All verified findings and security requirements remain applicable to replacement acceptance.

## Phase 1 implementation status (0.2.0)

| Item | Status / evidence |
| --- | --- |
| 1.1 Modular bootstrap and containment | Implemented: explicit Core/Admin registration; unreachable legacy includes; release exclusion; direct include, AJAX/action, scheduled hook and Woo callback integration tests |
| 1.2 Installer/migrations | Implemented: schema 1 settings, schema 2 roles; database advisory lock; durable checkpoints; partial failure/retry, competing connection and malformed/future schema tests |
| 1.3 Permissions/Norwegian admin | Implemented: dedicated roles/maps; type/object checks; protected overview/settings/diagnostics; initial-failure recovery; no Woo dependency |
| 1.4 Test harness/CI | Implemented: Docker/PHPUnit real WP database suites, WPCS, PHP/JS lint, locked dev tools, eight-cell PHP/WP/database CI matrix and fresh-package activation smoke test. Actual results in [VERIFICATION.md](VERIFICATION.md) |
| 1.5 Website contract design | Draft contracts and synthetic team/match/sponsor JSON delivered in [WEBSITE-CONTRACTS.md](WEBSITE-CONTRACTS.md); owner approval still required before domain implementation |
| Release preparation | Version 0.2.0; deterministic allowlisted ZIP; unused dependencies and fixtures omitted; installation/recovery/runtime documentation |

Phase 1 establishes a safe disabled foundation, not completed replacements for A01–A19. See [current finding status](AUDIT.md#phase-1-remediation-status-020) and the [runtime/assumption limits](RUNTIME.md). No live website deployment or production certification is included.

## Website parallel development

Phases 1–5 are the priority path for the website; they have no ticketing/payment dependency. Agree draft team/match/sponsor field contracts, privacy exclusions, representative JSON/query examples and clearly synthetic development fixtures in Phase 1. Refine them alongside Phases 2–4 so website layout/components can proceed in parallel. These are design/test fixtures, not production endpoints or a legacy adapter. Deliver production public queries, dynamic hero resolution and Etch integration in Phase 5. Sponsor work can proceed after foundation conventions are established while match-source verification continues. Keep contract changes coordinated with website developers; do not require commerce or rental completion for an editorial website release.

## Phase 1 — Technical foundation, modular architecture and installation

**Dependencies:** agree maintained PHP/WordPress/WooCommerce targets, initial editorial contracts and role responsibilities. A15/A16 establish the missing testing/installation baseline; A01–A14/A18 require containment before incomplete code is shared.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 1.1 | Explicit module bootstrap and containment of unsafe old workflows | Stop registering old importer, product auto-setup, ticket issuance/cleanup, artifact generation and scanner mutation hooks/jobs/routes. Server-side gates cover direct action/AJAX requests, scheduled invocation and Woo callbacks, not just menus. Incomplete modules remain unavailable; no accidental purchases/scans/imports on shared builds. Tests prove old entry points cannot mutate data. Reuse useful helpers without temporary repairs to discarded modules. |
| 1.2 | Clean installer and ordered versioned migrations, depends on 1.1 | New identifiers/schema contracts documented; fresh install reaches latest schema deterministically; repeated/concurrent install is safe; failed migration does not advance version or enable affected writes; failure/retry and future version-step fixtures pass. Installed schema version distinct from plugin version. No 0.1.0 imports/aliases/backfills. |
| 1.3 | Permissions and shared Norwegian administration | Explicit CPT/action capabilities installed deliberately; direct URL/endpoint/object tests reject unauthorized access; inspectors never need settings privileges. Editorial modules activate without Woo; commerce prerequisites diagnosed and unavailable actions remain gated. |
| 1.4 | Automated test harness and CI | Runnable documented PHP/WP test command, PHP/JS syntax/static checks and focused integration suites execute in CI on agreed versions; clean install/no-Woo/containment tests run. Document local setup and exact commands. This may be delivered alongside 1.1 so containment is tested from its first PR. |
| 1.5 | Website data contract design and synthetic fixtures | Team, staff visibility, training, Spond, match, sponsor and media field proposals reviewed; bounded query/response examples and nonpersonal fixtures let website components start. No false runtime/Etch compatibility claims; fixtures cannot be mistaken for live synchronized data. |

**Exit:** a safe modular foundation with repeatable installation, permission checks, tests and CI. The unchanged 0.1.0 plugin is not a deployable safe foundation. The original audit PR made no functionality/schema changes; the 0.2.0 implementation now supplies the foundation described above.

## Phase 2 — Team register, staff, training, Spond and images

**Dependencies:** Phase 1 installation/permissions/test conventions and owner publication/training decisions. Share field changes with the website contract work immediately.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 2.1 | Team CPT and editorial images | Team title/description, featured image and dedicated hero attachment editable through WP APIs; role/direct-URL checks pass; valid attachment/type checks; no Woo dependency. New English identifiers documented. |
| 2.2 | Multiple coaches/administrators and contact visibility | Stable staff rows, validated phone/email and per-field visibility; unauthorized editing rejected; hidden contacts excluded from public-ready projections/tests. A login is not required for every contact. |
| 2.3 | Recurring training schedules | Weekday/local time/location with validity periods; bounded occurrence generation handles agreed DST, overnight/exception and boundary behavior; invalid ranges rejected. |
| 2.4 | Spond group codes and invitation links | Validate code/URL and explicit publication choice; private by default until approved; visibility tests prevent disclosure in schemas, caches and public projections. No Spond synchronization implied. |

**Exit:** website team content can be populated on the clean installation; representative team fixtures and documented field contracts are available before final Etch integration.

## Phase 3 — Reliable match synchronization and team mapping

**Dependencies:** foundation, Phase 2 team IDs, actual source samples and upstream access/identity decisions. Source investigation can start alongside team development; do not enable live synchronization until stable identity is verified. Resolves A01/A02/A13/A14/A17 in the replacement.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 3.1 | Approved source contract/parser and canonical match model | Verified immutable external identity and endpoint usage; fixtures cover supported UID, UTC/TZID, folded/escaped fields, TBD/invalid times, cancellation/reschedule semantics. Unsupported or partial data fails visibly. New canonical match CPT/meta registered; no hash-based legacy mapping. Block production automation if stable identity cannot be established. |
| 3.2 | Unique source identity and non-destructive upsert, depends on 3.1 | Database-enforced source identity uniqueness; repeated/concurrent imports preserve one local match ID; interrupted creation recoverable. Failed/empty-invalid/partial responses retain last good data. Reschedules/cancellations update state in place; local media/priority/overrides survive. Valid empty feeds distinguished from transport/parser failure; no deletion inferred from absence without a verified contract. |
| 3.3 | Team mapping and editor review, depends on 2.1/3.2 | Stable local team association using source identity; unknown/ambiguous mappings visible, never silently assigned by name/time. Reimport preserves deliberate mapping overrides. |
| 3.4 | Scheduled/manual synchronization and diagnostics | Same service used by both; bounded HTTP calls, source lock ownership/stale recovery, overlapping-worker tests, retries/backoff and redacted errors. Last attempt/success/count visible; hosting scheduler setup documented. |

**Exit:** fixtures are reliable, team-linked and queryable without commerce. Destructive import and source-identity defects are resolved in the new service, not patched in an obsolete importer.

## Phase 4 — Sponsor register

**Dependencies:** Phase 1 editorial/permission conventions and agreed sponsor publication/tier rules. Can proceed while Phase 3 source work continues.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 4.1 | Sponsor CPT, media, links and tiers | Logo attachment/URL/tier validation; scoped edit/publish permissions; Norwegian forms; field contracts ready for website use. |
| 4.2 | Agreement validity and display order | Validity boundaries/timezone and deterministic tier/order behavior defined and tested; expired/unpublished sponsors excluded according to policy; share projection fixtures with website developers. |

**Exit:** sponsor content can be populated before the public website integration, independent of ticketing.

## Phase 5 — Public data interfaces, dynamic match hero and Etch

**Dependencies:** Phase 1 draft contracts and implemented team/match/sponsor models from Phases 2–4. Build each domain's public query as soon as its model is ready; final integration does not wait for commerce. Addresses A16 and related privacy/performance findings.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 5.1 | Typed public WordPress data interfaces | Allowlisted registered metadata/core REST or minimal versioned derived endpoints; bounded team detail, upcoming match and active sponsor queries with deterministic ordering, team/status/season filters and nullable TBD time. Private fields absent; invalid filters rejected; example responses/parameters/cache invalidation documented. |
| 5.2 | Match website priority and dynamic hero | Owner-approved precedence (proposed match override → club-team hero → club fallback); missing images/multiple club teams handled; priority cannot change match identity/admission eligibility; media/status edits invalidate projections. |
| 5.3 | Etch integration and builder independence | Team pages, upcoming matches, sponsors and hero render from standard shared data in the chosen Etch version; record executed smoke tests. No business/visibility logic in templates. Bricks remains viable via the same documented CPT/REST/query interfaces; demonstrate representative Bricks rendering before claiming tested compatibility, without requiring a parallel full website build. |

**Exit:** real website pages can consume stable public data and dynamic imagery. An editorial release may use the applicable Phase 9 gate now; commerce/admission/rental remain unavailable until their own acceptance gates pass.

## Phase 6 — Ticketing, season passes, WooCommerce, PDF and QR

Storage foundation: schema 5 installs a private InnoDB entitlement table with unique order-item/holder slot and credential-digest indexes. Schema 6 adds private keyed credential derivation and atomic, idempotent pending-slot reservation for validated immutable order lines. Paid order hooks, activation, refund and admission policy remain pending.

Purchase input foundation: the existing settings now optionally associate one simple WooCommerce product; common season selection and holder validation produce a server-side immutable snapshot. Product forms, purchase gating, cart/order hooks and Store API compatibility remain pending.

Configuration foundation: Billettinnstillinger supports two explicit season years, inclusive local sale windows, a validity end date, a simple WooCommerce season-pass product selector and the default match-sale lead time. Overlap and gaps are intentional. WooCommerce and ticketing modules remain unregistered; actual WooCommerce checkout, issuance, eligibility and admission acceptance remain open.

**Dependencies:** foundation, canonical match identity, owner payment/issuance/refund, season eligibility and privacy decisions. No sale/ticket CPT is retained solely for 0.1.0 compatibility. Resolves A04–A10/A14/A18 in the new workflows.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 6.1 | Entitlement schema and opaque unique credentials | Versioned table creation, UNIQUE item/holder slot and token hash; clean-install/retry tests. One authoritative store from first release, no legacy ticket mirror. Purchase snapshots capture historical details independently of current fixture state. |
| 6.2 | Woo products and classic cart/checkout validation | Explicit match sales/publication/windows, product association and holder quantity validation at cart/order creation; missing/stale/deactivated/unpublished/past selections rejected per policy; quantity edits handled. No old auto-setup or generated-flag shortcut. |
| 6.3 | Block checkout/Store API input and validation | Same domain validation as classic checkout; supported extension schema/input flow; complete and negative purchases tested in both modes. Declare compatibility only after evidence. |
| 6.4 | Idempotent issuance and Woo lifecycle | Repeat/concurrent callbacks create exactly one entitlement per paid holder slot, including same-name holders on different/same lines; partial failures recover. Agreed paid/status trigger, full/partial holder-refund allocation, cancellation/reactivation and deletion preserve accountable history. HPOS sync off/on and Woo legacy order storage tested through Woo CRUD/hooks. |
| 6.5 | Configurable seasons, presales and reusable passes | Explicit validity/presale/eligible-match rules; eligibility tests across multiple matches, invalid seasons, postponed/cancelled fixtures and boundaries. Actual per-match admission acceptance is delivered/tested in Phase 7. |
| 6.6 | Protected QR/PDF generation and downloads | Capacity selected for real credential lengths and round-trip decoding; Norwegian text/fonts; authorized owner/staff download, direct unauthorized access denied. Restricted remote resources and missing-extension diagnostics; failed regeneration retains current artifact. No public bearer files. |
| 6.7 | Retryable automatic delivery and diagnostics | QR generated before PDF when required; worker/mail/storage failures recover without duplicate entitlement or ordinary delivery; redacted actionable state shown to operators. No promise that transport success proves recipient reading. |

**Exit:** tested paid fulfillment, refund/invalidation and pass eligibility across selected checkout/order stores. Purchase flows stay gated until their complete safe path exists; QR possession alone is not sufficient admission authorization.

## Phase 7 — Admission control and scan history

**Dependencies:** canonical matches, Phase 6 entitlements/lifecycle/pass eligibility, agreed match admission/re-entry/override policy. Resolves A03/A11/A12 in the replacement.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 7.1 | Inspector/supervisor roles and match sessions | Authorized selected match required; inspectors have no settings privilege; nonce/object checks enforced directly; only minimum holder data exposed. |
| 7.2 | Atomic admission, revocation safety and attempt history | UNIQUE ticket/match first acceptance; two simultaneous devices yield exactly one first admission. Wrong match, refunded/inactive/expired/ineligible passes rejected; revocation race tested. Each attempt/operator/time/outcome recorded; a valid season pass works once at each eligible match. |
| 7.3 | Mobile scanner and accountable overrides | Dynamic text safely rendered, adversarial payloads tested; HTTPS camera permissions and agreed mobile devices, network failure/retry behavior checked. Separate override capability/reason with audit event; re-entry follows owner policy. |

**Exit:** staging gate rehearsal with representative concurrent devices and operational fallback. No offline acceptance feature is implied; the old scanner remains unavailable throughout replacement development.

## Phase 8 — Clubhouse rental and booking

**Dependencies:** foundation, confirmed resource/pricing/duration/buffer/cancellation rules, Phase 6 WooCommerce lifecycle patterns for paid bookings.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 8.1 | Resource/rules and read-only availability calendar | Agreed timezone, prices, durations/buffers and terms represented; bounded calendar correctly reflects blocking intervals/active holds; rule/date validation tests. Start with clubhouse requirements, not a generic resource platform. |
| 8.2 | Reservation schema, holds and overlap prevention | Lock stable resource row and check/insert blocking intervals atomically; concurrent overlapping submissions cannot both book. All admin/customer paths share locking; expiry/retry recovery and versioned install tests pass. |
| 8.3 | Woo payment, booking administration and cancellation | Idempotent duplicate/late payment callbacks, expired hold payment policy, failed payment/refund/cancellation and admin edits tested. Woo owns money; booking service owns availability; retain price/rule snapshots. |

**Exit:** tested double-booking prevention and explicit payment/expiry handling. Incomplete booking/payment paths remain gated.

## Phase 9 — Production readiness and release

Quality starts in Phase 1 and continues in each module; this phase completes release evidence for the enabled scope. A website-only release may reach this gate after Phase 5 with later modules explicitly unavailable.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 9.1 | Operational dashboard, diagnostics and privacy | Sync/job/issuance/artifact health visible by role; redacted errors, retention/export/erasure and Woo accounting retention policy tested for enabled modules; no credentials logged. |
| 9.2 | Dependency/security review and reproducible release packaging | Locked dependencies/origin/licenses reviewed; CI runs maintained PHP/WP/Woo matrix and appropriate domain tests; ZIP installs/activates on clean WP with/without Woo; required assets/autoload present, no secrets/dev material. |
| 9.3 | Future upgrade, backup and failure rehearsal/runbook | Numbered schema upgrade fixture, failed/interrupted upgrade and retry recovery tested; backup/restore and rollback/forward-recovery limits documented for future real orders/scans. No 0.1.0 migration rehearsal. Measured bounded queries/concurrency at agreed expected volumes; deployment/scheduler/operator instructions verified. |

**Production gate:** all audit findings affecting enabled workflows resolved with evidence (or explicitly excluded by unreachable module gates), upstream source semantics verified, supported compatibility actually tested and operational recovery rehearsed. No production data reduces transition work, not integrity/security obligations. Disabled obsolete code alone does not close findings; replacement acceptance must demonstrate the relevant invariants. Website-only release does not certify ticketing/admission/rental; enable each only after its own complete tests and release checks.

## PR discipline

Each PR states the concrete problem/result, audit finding IDs, dependencies, chosen schema/API, actual checks and remaining owner decisions. Keep scopes independently reviewable; no unrelated builder styling with sync/payment changes. Prefer focused failure/invariant tests over implementation mirrors. Do not spend effort preserving discarded 0.1.0 behavior. Keep future production data upgrades versioned and reviewable when they become necessary; avoid speculative backfills or transitional stores now. The original documentation PR authorized no application changes; Phase 1 is delivered separately as the 0.2.0 foundation.
