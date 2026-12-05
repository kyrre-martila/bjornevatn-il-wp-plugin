# Development roadmap

This is a proposal for small, independently reviewable PRs after the documentation audit. No feature, refactor or schema change belongs in the audit PR. Finding IDs refer to [AUDIT.md](AUDIT.md); target design is in [ARCHITECTURE.md](ARCHITECTURE.md).

## Phase 0 — Establish evidence and stop destructive refresh

**Priority:** first; A01/A06 and deployment uncertainty. Team/public-interface work may start independently after its schema decisions are agreed. Do not wait for all commerce work to build the website.

| PR | Scope / dependencies | Acceptance criteria |
| --- | --- | --- |
| 0.1 | Test bootstrap, source/parser fixtures and supported-runtime decision | A runnable WP/PHP test command and CI execute on agreed versions; no-Woo activation smoke test; fixtures cover failed/empty/malformed import; existing behavior characterized without claiming it is correct. Record production-data inventory and backup plan before migrations. |
| 0.2 | Minimal importer safety fix (A01/A14), depends on 0.1 | No record deletion on failed fetch, malformed response or incomplete parse; valid empty response distinguished from failure; bounded WP HTTP request and useful admin error; tests demonstrate existing data survives. Keep existing IDs/data where possible without bundling the full sync redesign. |
| 0.3 | QR capacity/error fix (A06), depends on 0.1 | Current match/season codes and long representative IDs render and decode correctly; failure produces a recoverable error; missing GD is diagnosed; no unrelated QR-library rewrite. |
| 0.4 | Scanner output and artifact safety containment (A07/A12), separate from schema redesign | Dynamic scanner values use safe text rendering with browser checks; document actual upload accessibility, protected-delivery transition and legacy-file remediation. No privacy claim until direct-file access is tested. If artifact migration is substantial, split it into a subsequent PR with its own inventory/rollback plan. |

**Exit:** destructive import regression is covered, failures are visible and deployment/runtime unknowns are documented. P1 commerce/admission risks remain release blockers for those workflows, even while public website work proceeds.

## Phase 1 — Team register and public website contract

**Priority:** highest feature work; can run in parallel with Phase 2 source investigation. Dependencies: owner decisions on editorial fields, privacy and supported versions; Phase 0.1 harness.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 1.1 | Team CPT, capabilities, descriptions and media | Editors can manage team title/description/featured and dedicated hero images using WP APIs; role/direct-URL tests pass; private fields do not leak; works without WooCommerce. Existing CPTs/data unchanged. |
| 1.2 | Multiple coaches/admins and contact/Spond visibility | Multiple stable staff rows, individually controlled contact fields and approved invitation fields; validation and unauthorized-edit tests; public projection excludes every hidden field. |
| 1.3 | Recurring training rules with validity | Bounded occurrence queries respect valid periods, timezone and agreed exception/overnight rules; DST/boundary fixtures pass; Norwegian editor labels. |
| 1.4 | Versioned public team/match query contract and fixtures | Typed schemas/examples, bounded pagination/order and privacy filtering; stable development fixtures allow website development before live sync; contract tests reject invalid filters and ensure no private data. Clearly mark fixture data as development-only. |
| 1.5 | Etch and Bricks integration verification | Same team/detail/upcoming-fixture data can be rendered through standard interfaces in agreed versions; record actual smoke-test evidence and any adapter limitations; no business rules in builder templates. Depends on 1.4 and Phase 2.1 schema agreement, not ticketing. |

**Exit:** website developers can build team pages and fixture components against a documented stable contract. Training/staff PRs can be reviewed independently; do not defer the entire public contract until every team field is complete.

## Phase 2 — Stable match identity and non-destructive synchronization

**Priority:** alongside Phase 1. Dependencies: 0.2, actual upstream fixtures/identity/access decisions, production-data inventory. Coordinate match schemas with 1.4.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 2.1 | Source contract/parser and canonical match fields (A02/A13) | Document verified external ID semantics and approved endpoint; fixtures include UID, UTC/TZID, folding/escaping, TBD/invalid times, cancellation and reschedule cases supported by source. Unsupported payloads fail explicitly. If stable identity cannot be verified, block production automation and document the dependency. |
| 2.2 | Unique identity mapping + migration dry run | Versioned additive schema and resumable mapping; repeated identities cannot create two local matches concurrently; ambiguous legacy hashes produce a review report; no sold match silently remapped. Clean-install and existing-data migration tests. |
| 2.3 | In-place upsert and cancellation/reschedule policy | Repeated feed preserves WP IDs, local media/priority/overrides, team associations and sale links; time changes update same fixture; cancellations retain history; failed/partial fetch keeps last good set. Depends on 2.1/2.2. |
| 2.4 | Scheduled sync, locking/retries and diagnostics | Manual/scheduled entry points share logic; overlapping workers safe, stale lock recovery tested; bounded retries/backoff; last-success/error/count visible; hosting execution documented; valid empty feed not destructive. |
| 2.5 | Team mapping, upcoming queries, priority and hero resolver | Unknown/ambiguous mappings visible for editor review; public queries exclude cancelled/past by agreed rules, use deterministic bounded order and correct timezone; hero fallback tested. Depends on 1.1/1.4 and 2.3. |
| 2.6 | Sale reconciliation adapter | Existing sale/order snapshots survive; current fixture link resolves after reimport/reschedule; deactivated/unpublished/past sale behavior agreed and tested; legacy activation aliases remain readable. |

**Exit:** public website can use real synchronized team-linked fixtures without relying on commercial modules. No delete-and-recreate import remains. Source health and ambiguity are visible to operators.

## Phase 3 — Transactional ticket issuance and WooCommerce lifecycle

**Priority:** required before relying on expanded paid ticket sales. Dependencies: Phase 0 harness, canonical match identity/sales adapter, owner issuance/refund/privacy policies. Split migrations from behavioral cutover.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 3.1 | Entitlement schema, unique credentials and migration report (A04/A05/A16) | Unique item/holder slots and credential hashes; clean install, repeat/interrupt/resume tests; legacy code/ID preservation and ambiguity reporting; backup and rollback instructions. No accidental dual authority. |
| 3.2 | Idempotent issuance and recovery | Repeated and simultaneous callbacks issue exactly one entitlement per paid holder slot; same-name holders on same/different lines remain distinct; quantity/missing metadata and partial-write failures tested; correct status/payment rule documented. |
| 3.3 | Classic cart/checkout validation | Required published/active match/season and holder count rechecked at order creation; quantity edits, missing input, stale/deactivated selections and sale windows tested; snapshots retain current legacy keys. |
| 3.4 | Store API/block integration | Supported block inputs/extensions feed the same validation; complete purchase test on classic and block checkout, including negative cases; no compatibility declaration ahead of tests. |
| 3.5 | Refund/cancellation/reactivation lifecycle (A08/A09) | Full/partial refund holder allocation, cancellation, repeated events and recompletion preserve history and revoke correctly; storage-independent order deletion works with HPOS sync off/on and legacy storage. |

**Exit:** issuance/refund invariants pass under both selected checkout modes and Woo order stores; generated markers are diagnostic only, not a substitute for unique constraints. Unresolved legacy ambiguities are accounted for before cutover.

## Phase 4 — Protected ticket artifacts, delivery and season passes

Dependencies: Phase 3 entitlement model, privacy/retention and season eligibility decisions. Artifacts and season rules can be separate tracks after the shared model is stable.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 4.1 | Protected PDF/QR storage and authorized download (A07/A14) | Non-owner/unauthorized access rejected; legacy public paths inventoried/retired under agreed plan; regeneration failure retains old artifact; Norwegian text/media and QR decoding verified; remote resources restricted. |
| 4.2 | Retryable generation/delivery | QR precedes PDF when required; generation and email retries do not issue extra tickets or duplicate normal deliveries; recover after worker failure; operator sees actionable redacted errors. Test missing dependencies and storage/mail failures. |
| 4.3 | Seasons/presales and reusable passes | Explicit season validity, presale and eligible-match rules; same pass admitted once per eligible match across multiple matches, invalid elsewhere; boundary/reschedule/cancellation policy tested. Existing season year/order metadata migrated or adapted. |

**Exit:** customer fulfillment is automatic and recoverable, credentials remain private, season passes have explicit match eligibility. Delivery transport outcomes are monitored without promising receipt/read confirmation.

## Phase 5 — Production admission control

Dependencies: Phase 3 lifecycle and Phase 4.3 for pass acceptance; canonical matches. Existing scanner can be hardened earlier, but do not label it production-ready until these criteria pass.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 5.1 | Inspector/supervisor capabilities and match sessions | Inspectors scan only authorized matches without admin settings access; direct endpoints enforce permissions/nonces; response exposes minimum necessary personal data; role tests pass. |
| 5.2 | Atomic admission and attempt history (A03) | Two concurrent devices yield exactly one first acceptance; wrong match, inactive/refunded credential and ineligible season rejected; revocation race tested; attempt outcomes/operator/time retained. |
| 5.3 | Mobile scanner reliability and accountable overrides | Agreed phones/browsers on HTTPS handle camera denial, network errors/retry and QR payload attacks; override needs separate capability/reason and is recorded; re-entry policy matches owner decision. |

**Exit:** gate rehearsal on staging with representative concurrent devices, audited overrides and a documented operational fallback. No offline scan feature is implied.

## Phase 6 — Sponsors and clubhouse rental

Sponsors can begin after Phase 1's editorial/public contract conventions, without waiting for commerce. Rental requires confirmed rules and Phase 3 Woo lifecycle patterns.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 6.1 | Sponsor CPT, validity, tier/order and public query | Validated logo/link, explicit agreement dates and deterministic display; hidden/expired sponsors excluded per policy; role checks and public schema tested. |
| 6.2 | Rental resource/rules and read-only availability | Agreed prices, timezone, buffers, duration and cancellation terms represented; bounded calendar returns correct unavailable intervals including active holds. No payment promises yet. |
| 6.3 | Reservation schema/holds and conflict-safe booking | Simultaneous overlapping submissions cannot both reserve; all admin/customer writes share locking; expired holds release capacity correctly; migration/recovery tests pass. |
| 6.4 | WooCommerce payment and cancellation bridge | Duplicate/late payment callbacks, failed payment, cancellation/refund and administrative edits tested against expiry/overlap policy; WooCommerce owns charges/refunds; price/rule snapshots retained. |

**Exit:** rental has a tested double-booking barrier and explicit payment/expiry resolution, with administration and cancellation. No generic multi-resource engine without a demonstrated requirement.

## Phase 7 — Operational readiness and release

Incrementally introduce these checks from Phase 0; this phase completes the release gate rather than postponing all quality work.

| PR | Scope | Acceptance criteria |
| --- | --- | --- |
| 7.1 | Operational dashboard/logging/privacy | Job/import/issuance/artifact health and redacted errors visible to appropriate roles; retention/export/erasure behavior reconciled with Woo financial retention; no credentials logged. |
| 7.2 | Reproducible dependencies, CI and plugin packaging | Locked reproducible runtime dependencies with licenses, dependency/security review, agreed PHP/WP/Woo matrix, syntax/static/integration checks; clean ZIP installs/activates with/without Woo; assets/autoload/media dependencies present, no secrets/dev junk. |
| 7.3 | Upgrade rehearsal, load/gate rehearsal and runbook | Both clean-install and production-data migration paths tested; backup restore, interrupted migration, rollback with new commerce writes and job recovery rehearsed; measured queries/concurrent scans against agreed expected volumes; unresolved findings explicitly triaged. |

**Production gate:** relevant P1 findings resolved, compatibility supported by executed tests, upstream sync contract verified, migrations reconciled, protected delivery validated, inspector rehearsal complete, and operators know how to diagnose failures. Later sponsors/rental need not block an explicitly limited team/fixtures website release. Paid tickets, season passes, admission and rentals each require their own completed acceptance gates; an editorial release does not certify them.

## PR discipline

Each PR states concrete problem/result, finding IDs, dependencies, data/compatibility impact and actual verification. Keep schema additions, backfills, cutovers and cleanup separately reviewable when possible. Use small tests of invariants/failure cases rather than snapshots mirroring implementation. Do not combine builder styling with sync/payment changes. Preserve existing data until reconciliation justifies removal. Owner decisions in the audit are implementation dependencies, not assumptions to be filled silently.
