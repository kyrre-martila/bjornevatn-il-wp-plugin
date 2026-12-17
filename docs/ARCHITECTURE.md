# Target architecture and implemented foundation

Status: Phase 1 implemented in 0.2.0; domain models and workflows below remain proposals for later phases. Read [AUDIT.md](AUDIT.md) for verified current behavior and owner decisions; [ROADMAP.md](ROADMAP.md) defines incremental delivery. The owner confirmed on 2026-12-05 that no production data exists and the website will use a clean WordPress installation. Useful existing code is a starting point; 0.1.0 schemas, CPT identifiers, metadata and internal APIs are not compatibility contracts. Etch is the selected website builder; Bricks must remain viable through standard WordPress interfaces.

## Implemented in 0.2.0

The root bootstrap loads only `includes/class-plugin.php`, which explicitly registers Core activation and Administration hooks. `BIL_WP_Plugin::modules()` is the status registry; there is no filesystem discovery, container or generic repository. Only Core and Administration are active. All old top-level includes except the coordinator are permanently wrapped in an unreachable conditional, so direct includes cannot declare their functions or register hooks. The release allowlist excludes those files, assets and unused vendor code while retaining them and their original licenses in source control.

Core lives in `includes/core/` (capability maps and ordered installer); Norwegian menu, settings and diagnostics live in `includes/admin/`. Schema 1 adds settings; schema 2 installs roles. No domain CPTs, custom tables or public REST routes are registered. The connection-owned migration lock also serializes settings writes; version/error/prerequisite checks block writes after failure. Activation and an authorized explicit retry POST are the only migration triggers. See [installation/recovery](INSTALLATION.md), [runtime matrix](RUNTIME.md), [tests](../tests/integration/FoundationTest.php) and [draft website contracts](WEBSITE-CONTRACTS.md).

The inspector and supervisor roles have dedicated scan/override capabilities and no settings or WooCommerce permissions. Editorial object maps are defined and verified with test-only CPT registration, ready for future modules. No inspector or domain workflow is enabled by installing its dormant role. Owner-specific team assignment/publication decisions remain open.

## Principles and module boundaries

Remain one modular WordPress plugin with a small bootstrap and explicit hook registration. Keep WordPress as the editorial system and WooCommerce as the order/payment system. Domain operations must be callable independently of templates, Etch, Bricks, admin forms and REST handlers. Use small functions/classes where they clarify responsibilities; no dependency-injection container, event bus, generic repository framework or separate service is needed.

| Module | Responsibility | Dependencies |
| --- | --- | --- |
| Core | Paths/version, module registration, schema version and migrations, capability installation, shared time/error conventions | WordPress |
| Teams | Editorial team records, staff/contact visibility, training rules, Spond access policy | Core, media/users where appropriate |
| Matches | Canonical fixture records, source identity, sync jobs/parser, status, team mapping, upcoming queries and website priority | Core; optional Teams mapping |
| Sponsors | Editorial sponsor records and display eligibility | Core, media |
| Public data | Typed public metadata, bounded query functions/REST and hero resolver; optional thin builder adapters | Teams, Matches, Sponsors; no commerce dependency |
| Ticketing | Holder entitlements, unique issuance, lifecycle/refund policy, private credentials, protected PDF/QR artifacts/delivery | Core, Matches; optional season configuration |
| WooCommerce bridge | Product/cart/checkout inputs, order-item snapshots, payment/refund events, retry scheduling | WooCommerce + Ticketing; Rental when enabled |
| Admission | Match sessions, authorization, atomic eligibility/acceptance, attempts and overrides | Core, Matches, Ticketing; no builder dependency |
| Rental | Resource/rule configuration, availability, booking holds and conflict-safe state changes | Core; WooCommerce bridge for paid bookings |
| Administration | Club menu, scoped editorial/operational screens, diagnostics and job health | Available module APIs; optional WooCommerce status |

Teams/matches/sponsors/public data must work when WooCommerce is absent. Disable only dependent commerce actions with useful Norwegian diagnostics. Public data must not query ticket holders or scan tables. Admission uses entitlement services rather than constructing its own payment rules. Modules register their own hooks through the bootstrap. Reuse audited code where useful, but replace unsafe modules directly without compatibility wrappers for 0.1.0.

## Proposed directory structure

Introduce directories only when the corresponding module is changed; do not move the whole repository at once.

```text
bjornevatn-il-wp-plugin.php          # minimal bootstrap and plugin metadata
includes/
  class-plugin.php                  # explicit module loading
  constants.php                     # shared identifiers for the new model
  core/                            # capabilities, migrations, time, diagnostics
  teams/                           # registration, fields, validation, queries
  matches/                         # registration, source adapter/parser, sync, queries
  sponsors/                        # registration, fields, queries
  public-data/                     # REST schemas, query facade, hero resolution
  ticketing/                       # issuance, lifecycle, storage, credentials
  ticketing/artifacts/              # PDF, QR, protected download/delivery
  woocommerce/                     # classic and Store API adapters, order events
  admission/                       # validation, atomic storage, scanner endpoints
  rental/                          # rules, availability, reservations
  admin/                           # menu, settings and operational screens
assets/js/                         # scanner/admin scripts, no domain authority
lib/                               # runtime vendor distribution, tracked licenses
languages/
tests/                             # unit fixtures and WP/Woo integration suites
  fixtures/
docs/
```

Existing files can remain until a scoped PR benefits from moving them. Composer may manage runtime libraries and dev tools through a lockfile/build process; adding a dependency is not a prerequisite for modularization. Preserve licenses and establish the origin/version of the bundled jsQR source. Consider PHP namespace isolation only if dependency collisions justify its build cost.

## Data models and relationships

Names below are proposed English technical identifiers, **not schema changes or promises of final table/field names**. Choose coherent English CPT/meta identifiers for the clean installation; no aliases or imports for 0.1.0 are required. Final names are agreed in each schema PR and documented for website consumers.

### Editorial content: CPTs and registered metadata

| Entity | Proposed storage and fields | Relationships / rationale |
| --- | --- | --- |
| Team | New `bil_team` CPT: title, description/editor, featured image, dedicated hero attachment, status and display order | Editorial revisions/media/WP permissions. Stable local team ID, independent of source team names. |
| Team staff | Initially validated structured team meta: stable row key, role (coach/administrator), name, optional WP user ID, phone/email and per-field visibility | Multiple people per team; do not require a login for every contact. If cross-team shared contact editing becomes a real need, evaluate a private contact entity then. |
| Training rule | Structured team meta: weekday, local start/end time, location, valid-from/to and timezone | Small recurring editorial schedules; define overnight/overlap/exception behavior before implementation. Generate occurrences for a bounded date range, respecting Oslo DST rather than adding 24-hour UTC offsets. |
| Spond | Team meta for group code/invitation URL with explicit publication policy | Store private by default; publish only approved fields. No implied synchronization with Spond. |
| Match | New `bil_match` CPT: home/away source labels, club-team associations, kickoff UTC (nullable for TBD), source timezone, venue, competition/season, fixture status, source revision/last seen, priority, hero override | Editorial CPT retains WP ID across updates and supports builder queries. Team mappings use local IDs and source team identities where available; allow unknown mapping pending review. |
| Match sales configuration | Validated match metadata for explicit sales state/window and WooCommerce product association; immutable purchase details captured on order items | No separate sale CPT is needed solely to survive destructive reimports. Canonical match identity survives synchronization; introduce a separate offer entity only if actual commercial requirements justify it. |
| Season | Initially bounded plugin settings for identifier, label, validity, presale window and explicit eligible-match rule | A settings model is sufficient unless separate editorial season pages/workflows become necessary. Do not identify seasons solely by the server's current year. |
| Sponsor | New `bil_sponsor` CPT: name, logo attachment, website URL, tier, valid-from/to, display order | Editorial data, optional tier taxonomy if editors need shared tier management. Public query applies validity and publication policy. |
| Rental resource/rules | Start with one configurable clubhouse resource and validated settings for prices/windows/buffers | Avoid a generic resource platform until multiple resources are confirmed. Reservations are transactional, not editorial posts. |

Public descriptions support normal WordPress formatting under an explicit allowed-content policy. Use attachment IDs rather than arbitrary image URLs for team/sponsor/hero media. Staff contact data needs a deliberate public projection: registering a whole structured contact blob in REST would bypass individual visibility. Spond links and private contacts must not appear in public responses, caches or HTML accidentally.

### Transactional data: small purpose-specific tables

Postmeta cannot enforce uniqueness over holder slots, match admissions or overlapping bookings. Use `$wpdb->prefix` tables with schema versions, prepared queries and supported transactional storage. Validate engine/transaction support in diagnostics. Use WordPress APIs for CPTs and WooCommerce CRUD for orders; direct SQL is limited to plugin-owned tables. Exact columns/index sizes need a migration PR and tests.

| Table concept | Keys / fields | Invariants |
| --- | --- | --- |
| External match identity | source namespace, immutable external match ID, local match post ID, last source revision | UNIQUE `(source, external_id)` and a deliberate rule for one-to-one mapping. Prevent concurrent upserts from creating two canonical posts; reserve identity and reconcile interrupted creation. A tiny mapping table preserves editorial CPT benefits while enforcing external uniqueness. |
| Entitlement | internal ID, order/item IDs, holder index/name, type, match or season reference, state, token hash, timestamps | UNIQUE `(order_item_id, holder_index)` for new issuance; UNIQUE credential hash. Match tickets point to one canonical match; passes refer to a defined season/eligibility rule. Use one authoritative entitlement store from its first release; no duplicate ticket CPT storage. |
| Artifact/delivery state | entitlement ID, artifact kind/version, storage key, status, attempt/error metadata, delivery state | Unique work key per entitlement/kind/version; retries resume without issuing another entitlement. Keep raw credentials/artifact access private. A small entitlement-row state may suffice initially; separate rows only when multiple versions/attempt tracking require them. |
| Accepted admission | entitlement ID, canonical match ID, accepted-at UTC, inspector ID | UNIQUE `(entitlement_id, match_id)` as the final duplicate barrier; no check-then-write acceptance. |
| Admission attempt | entitlement reference when known, match ID, timestamp, inspector, outcome, override reason/actor | Append-only history, including rejected/overridden attempts. Redact raw codes; define retention. Overrides do not silently remove the original accepted-admission constraint. |
| Reservation | resource ID, start/end UTC, local timezone, state, hold expiry, Woo order/item IDs, price/rule snapshot | No overlapping blocking intervals for one resource; lock a stable resource row for overlap check + insert/update in one transaction. A unique start time alone is insufficient. |

Use the entitlement table as the single authority for ticket administration and admission. Do not create a parallel ticket CPT or legacy-code mapping. Use explicit services for state transitions so classic checkout, Store API, admin and jobs enforce the same rules.

## Key workflows

### Reliable match synchronization

1. A scheduled WP job and a manual authorized action call the same synchronization service. Hosting may need a real cron trigger; choose cadence with the owner/upstream provider.
2. Acquire an expiring per-source lock with safe ownership/recovery; overlapping workers must not release each other's lock.
3. Fetch using WordPress HTTP API with a fixed/allowlisted endpoint, validated numeric club identifier, timeouts, response-size/status/content checks and backoff. Keep diagnostics without sensitive payloads.
4. Parse a complete response into normalized records; validate external identity, required fields, duplicates, supported timezone encoding and cancellation semantics. Preserve source evidence needed for diagnostics without unnecessary personal data.
5. Upsert by unique external identity, retaining local post IDs. Update only source-owned fields; local priority, imagery, team mapping overrides and commercial records survive. Separate source values from explicit local overrides.
6. Apply reschedules/cancellations as state changes. A missing fixture is not automatically a cancellation/deletion unless the provider's complete-feed contract explicitly guarantees that interpretation. On malformed/partial/failed fetch, retain last good data.
7. Record attempt/success time, counts, error and reconciliation status. Invalidate relevant public query caches after successful changes. Handle DB failures visibly; use resumable per-record reconciliation instead of claiming a multi-post all-or-nothing transaction that WordPress hooks cannot guarantee.

Do not derive external identity from date, opponent or a local post ID. If the calendar cannot supply a stable identifier, investigate an approved source or block automatic production synchronization; never silently substitute the current hash. Real feed samples and usage permission are owner/provider dependencies.

### Checkout, issuance, artifacts and refunds

Classic and Store API adapters validate match/season selection, published/active eligibility, sale window and exact holder count against quantity using common logic. Recheck at order creation/payment transition. Save machine-readable order-item snapshots and Norwegian display labels using the new documented schema. Agree how cart quantity edits acquire missing holder names.

WooCommerce remains responsible for pricing totals, tax, payment, orders and refunds. Define issuance eligibility using agreed paid/status rules; retryable callbacks reserve unique holder slots and persist entitlement state. Same-name holders remain distinct. Do not use generated flags as the only duplicate barrier.

Generate QR before PDF when required; render to temporary protected files and replace only after success. Validate QR round-trip decode and Norwegian fonts. Deliver via a retryable, idempotent job using WooCommerce's existing scheduling capability where available; do not add another queue framework. Delivery retries must not create new entitlements, and transport success is not proof the recipient read an email.

Cancellation/refund revokes the affected entitlement(s), records why and invalidates admission immediately. Partial refunds require a defined holder allocation workflow; never arbitrarily revoke the first name match. Keep historical snapshots and admission records according to agreed retention. Recompletion/reactivation follows explicit rules and preserves identity/history. HPOS and legacy deletion must use WooCommerce lifecycle APIs, independent of `shop_order` posts.

### Atomic admission

Require a dedicated short-lived scanner session authorized by the match-specific access code (owner decision below), not a general WordPress login. Staff administration and overrides still require appropriate WordPress capabilities and object authorization. The future cookie-authenticated scanning endpoint must enforce same-origin/CSRF protection and derive its match identity from the session. Resolve an opaque credential privately; check active lifecycle, match/season eligibility and admission policy. Lock the entitlement row (or equivalent atomic state strategy) while validating/inserting admission so a simultaneous revocation cannot race acceptance. A unique accepted-admission key ensures only one first admission succeeds across devices. Record the outcome and operator in the same transaction where consistency requires it.

Overrides need a separate capability and reason, with a visible distinction from ordinary acceptance. Agree re-entry policy before deciding whether an override is a separate event or changes access. No offline acceptance is proposed; that would introduce a new synchronization/conflict policy. Scanner UI uses text nodes for dynamic values, HTTPS camera permissions and meaningful retry behavior after errors.

### Rental concurrency

Compute availability from active holds/confirmed reservations plus buffers in a consistent timezone. Within a transaction lock the resource row, expire stale holds according to one rule, check interval overlap and insert/transition a reservation. All admin/payment/cancellation paths acquire the same lock; test two concurrent overlapping submissions. Payment confirmation retries are idempotent. Decide what happens if payment succeeds after hold expiry before exposing paid reservations. WooCommerce handles money; the rental service handles availability.

## Public WordPress data interfaces

Prioritize this contract alongside Teams and Matches so website development can use stable fixtures while commerce work continues.

- Register editorial CPTs, suitable taxonomies and **allowlisted** metadata with types, validation, sanitization, authorization and REST schema. Use core REST where it represents data adequately; add a small versioned `bil/v1` endpoint only for derived queries/projections that core REST cannot express cleanly.
- Define query helpers for teams, a team detail, upcoming fixtures and active sponsors. Specify bounded limit/pagination, deterministic ordering (priority then kickoff then ID), nullable TBD kickoff, status/season/team filtering and default exclusion of cancelled/past fixtures. A website priority must not change sporting identity or ticket eligibility.
- Public match projection: local stable ID/permalink, team IDs/display names, kickoff in RFC 3339 with timezone context, venue/status, priority, resolved hero media and optional approved ticket-sales link. Do not expose order IDs, tokens, holder names or private settings.
- Public team projection: description, approved media, visible contact fields, bounded training occurrences and approved Spond invitation fields. Staff editing fields and the public projection are separate contracts.
- Proposed hero precedence: match override → associated club-team hero → club fallback. This is a proposal requiring owner confirmation; handle fixtures with multiple club teams and missing media explicitly.
- Etch and Bricks consume the same CPT/REST/query contracts. Optional dynamic tags/query integrations only adapt those contracts; builder templates do not own synchronization, visibility, eligibility or payment logic. Do not store critical plugin data in builder-specific serialized content.
- Document parameters, example responses, privacy exclusions and cache invalidation rules; verify the same representative team/match page in both selected builder versions. Keep public GET operations free of migration writes. Private endpoints require object-level permission callbacks.

Use bounded WP queries first, measure actual workloads, cache public projections only with complete invalidation on source/editorial/status changes. Do not introduce a custom fixture table solely for speculative performance.

## Permissions model

Proposed capabilities, assigned through explicit role setup/migrations rather than trusting menu placement:

| Actor | Allowed scope |
| --- | --- |
| Visitor | Published, visibility-filtered editorial projections only |
| Team editor | Edit approved team content/staff; optional own-team scoping if owner requires it |
| Match editor | Edit local match fields/mappings and priority; source/sales controls as separately granted |
| Sponsor editor | Sponsor editorial data and agreements |
| Ticket manager | View/manage private entitlements, protected artifacts and permitted revocations |
| Inspector | Access assigned match scanning and minimum holder data needed at the gate |
| Admission supervisor | Inspector actions plus reasoned override permission |
| Rental manager | Booking/rule administration, with separate payment permissions in WooCommerce |
| Club administrator | Settings, migrations, synchronization controls and diagnostics |

Example capabilities: `bil_manage_settings`, `bil_sync_matches`, `bil_manage_tickets`, `bil_scan_tickets`, `bil_override_admission`, `bil_manage_rentals`, plus mapped CPT edit/publish/read capabilities. These are proposed names. Install defaults deliberately, check capabilities on every entry point and object, never equate a nonce with permission, and do not automatically grant inspectors `manage_options`. WooCommerce roles/capabilities continue governing orders/refunds. Owner must decide team ownership and contact publication rights.

## Installation and future versioned migrations

The owner has confirmed a clean WordPress installation with no production data. Install the new CPTs, metadata schemas, capabilities, configuration and transactional tables directly. There is no 0.1.0 data import, legacy identifier aliasing, backfill, migration report, transitional adapter or dual-storage requirement. Development fixtures are disposable and clearly separated from real data; resets of a shared environment still require explicit authorization.

Establish versioned database migrations in the foundation phase **before** production use:

- Track installed schema/data versions separately from plugin version; numbered ordered migrations define prerequisites and advance the stored version only after successful completion. Clean install creates the latest supported schema deterministically.
- Make installation and upgrade re-entry safe; prevent concurrent installers, detect unsupported database/engine prerequisites and expose actionable Norwegian diagnostics. Failed/incomplete upgrades must not enable affected mutation endpoints. Never run destructive work as an incidental public GET or list view.
- Test clean installation, repeated installation, upgrade from each supported released schema and failure/retry recovery. Add bounded resumable batches only when a future real migration needs them, rather than building a general migration framework now.
- Once production launches, protect released data contracts. Each future schema/data change documents forward steps, backup/restore and rollback or forward-recovery limits, including orders/scans written during an upgrade. Reverting files alone is not a safe rollback after new writes.
- Deactivation/uninstall must not erase club, financial or admission records automatically. Data deletion is a separately authorized operation. Decide/test multisite support before advertising it.

## Safe development of replacements

The audited 0.1.0 bootstrap registered unsafe legacy workflows. Phase 1 now stops loading/registering the old importer, automatic product setup, issuance/cleanup, PDF/QR generation and scanner mutation routes while replacements are incomplete. Remove or server-side gate their hooks, jobs, direct action/AJAX/REST entry points and admin links; hiding menus alone is insufficient. Do not repair discarded workflows merely to keep them running.

Register each replacement only when its tests and permissions pass, with one authoritative implementation per workflow. Incomplete commercial/admission/rental modules remain unavailable on shared development/staging and website-only builds; any synthetic test helpers are isolated to explicit test environments. Test direct requests, scheduled callbacks and WooCommerce status events to prove old paths cannot run accidentally. The 0.2.0 foundation implements this containment and tests it. The unchanged 0.1.0 plugin must not be deployed as a safe foundation.

## Trade-offs and decisions

CPTs preserve familiar editing and builder integration but cannot guarantee transactional uniqueness. A few purpose-specific tables add migration burden while solving concrete issuance/admission/booking races; they do not justify replacing all editorial storage. The owner selected a dedicated editorial ticket-match CPT linked to the canonical fixture; immutable WooCommerce purchase snapshots still preserve historical commercial details separately from the current fixture display. Structured staff/training meta keeps the first team register small; shared contacts or complex exceptions may later justify separate entities.

WP-Cron and WooCommerce scheduling avoid extra infrastructure but depend on hosting execution and monitoring. Live feed identity, supported versions, role assignments, public contact/Spond policy, season/re-entry/refund rules, hero precedence and rental rules remain owner decisions listed in the audit. These later-phase proposals do not establish tested compatibility or expand the implemented Phase 1 scope.

### Classic season checkout (implementation in progress)

The unregistered `BIL_WP_Season_Checkout` adapter consumes the shared season selection and configured simple virtual product. It renders radio buttons for overlapping sale windows and one holder field per card (five maximum). No-JS submissions may contain unused trailing empty fields. Cart lines carry a server-validated snapshot and unique line identity; quantity changes require removal and re-addition. Classic order creation stores the snapshot using WooCommerce CRUD. Sale windows and holder count are revalidated before order creation. No commerce hooks are enabled by the bootstrap. Block/Store API, Etch rendering, product title projection, HPOS and integration acceptance tests remain outstanding. No ticket sales may be enabled until verified.

### Paid season order adapter (disabled)

Holder names have a shared 30-character limit, checked on the server and in the classic form; the PDF renderer must also fit the actual text width. The unregistered paid-order adapter reads only the immutable WooCommerce order-item snapshot, validates all holder slots and the order-wide limit, checks paid status and absence of refunds, reserves each line idempotently, then activates the complete set of reserved IDs in a single entitlement transaction. A revoked slot is never reactivated. The printable season number uses the globally unique entitlement ID (`BIL-YYYY-NNNN`, minimum four digits); it is not a QR credential. A failed reservation may leave pending slots for a repeat payment callback. Pending entitlements must not be delivered to customers. Refund/cancellation concurrency, retries outside payment callbacks, guest purchase policy, real gateway/HPOS/checkout verification and protected PDF delivery remain outstanding. Both commerce adapters stay unregistered until lifecycle acceptance passes.

### Cancellation and refund adapter (disabled)

Paid and invalidation callbacks share an order-specific database advisory lock; entitlement transitions additionally lock storage rows. Cancelled/fully refunded orders revoke all their entitlements. Exact fully refunded ticket lines revoke all their slots. Partial quantity or amount-only refunds cannot identify a holder: affected lines enter `review` (unallocated amounts hold the order's tickets), while identifiable unrelated item refunds leave ticket states alone. `review` and `revoked` block credential reconstruction; payment retries cannot activate either. Revocation is terminal, repeated events make no changes, and changed counts/reasons are recorded in private WooCommerce order notes. Neither commerce adapter is registered. Explicit holder allocation/release, reconciliation after failed hooks, atomic admission/refund race checks (including authoritative Woo order checks), and WooCommerce integration tests are still required before activation.

### Ordinary season refund cutoff (calculation only)

The owner confirmed a dedicated post type for matches with ticket sales will be the authoritative eligibility source, referencing the canonical match rather than adding a ticketed checkbox to `bil_match`. The purchased season and the first eligible kickoff at or after payment must be resolved from that source; the editorial CPT and refund cutoff resolver are now available, but payment execution is not wired. The pure cutoff helper calculates the earlier of 240 hours after payment and that kickoff, with an exclusive boundary. A null kickoff is allowed only after a successful authoritative query establishes there is no eligible match; missing/unavailable sources must fail closed. Do not infer ticket sales from home-team labels, all league fixtures or a second independent flag. The WooCommerce pre-refund hook is not registered or implemented until the source, eligibility (including match changes), actual admission checks and the authorized exception workflow are ready. Post-refund invalidation of already-completed refunds is unchanged.

### Private season PDF renderer (runtime verification pending)

The internal renderer reads active season entitlement data and a private QR credential, draws the approved 175 x 100 mm PNG with tFPDF in native millimetres, and draws the year, serial, width-fitted holder name and vector QR with a four-module quiet zone. Only PDF bytes are returned; there is no media attachment, file URL, public endpoint, or persisted bearer credential. The customer account/download controller checks ownership, the persisted holder slot, the WooCommerce payment/refund state and validity before and after rendering. The preview used Roboto; the initial implementation uses the bundled DejaVu Sans bold oblique font with UTF-8 subsetting and checks that the font has each requested glyph. It does not silently replace unsupported characters. The fixed layout does not need HTML/CSS parsing. The legacy Dompdf tree remains quarantined; the runtime manifest now pins tFPDF 1.33 and chillerlan QR 6.0.1. tFPDF creates non-sensitive font-metric caches in a request-private temporary directory which is cleaned up after rendering. The release build requires the Composer production lock and installed runtime, packages the approved libraries, only the required font and applicable licenses, and excludes legacy and development files. The committed dependency lock was generated on PHP 8.3; the isolated Composer audit and reproducible release build passed. Class-collision verification, PHP 8.3/8.4 rendering/QR decode tests and visual comparison remain outstanding. The service fails closed without the reviewed runtime. No purchase or download hooks are enabled.

### Customer ticket account (unregistered)
The WooCommerce-native account endpoint maps `bil-tickets` to `billetter` and adds Billetter after orders. It uses bounded pages of the authenticated customer's WooCommerce orders (newest purchases first) and reads private season entitlement rows for owned orders only. Pages can contain no tickets if the customer also buys merchandise. The owner is the purchasing account, not a name, order key or supplied customer ID; guest purchases are not supported by this controller. Ticket status distinguishes pending, review, revoked, expired and unavailable, using the same refund allocation rule as lifecycle invalidation. The date of expiry is inclusive in the site timezone. A ticket-specific POST nonce and a fresh ownership/payment/snapshot/refund/state check are required before and after rendering; PDF bytes are streamed with no-store headers, no public upload or QR URL. Revoked does not imply a refund (cancellation can also revoke). No staff override. Hook registration and the one-time rewrite flush are deferred until the WooCommerce checkout/lifecycle/HPOS and real HTTP access-control acceptance tests pass; the website-only build stays unchanged. The foundation tests cover pure status/slot policy and anonymous denial, not real authenticated WooCommerce requests.

### Season ticket email delivery (unregistered)
After successful paid-order activation, queue one order-level Action Scheduler action (no direct transport in the payment callback). Use WooCommerce's order billing email for a registered customer and its existing mail service, with the normal HTML email wrapper, a link to the authenticated Billetter endpoint and one PDF attachment per issued card. Require the complete original holder set and active/paid/non-expired status using the account/lifecycle policy, and recheck the order, recipient and tickets after rendering. A changed, partially revoked or ambiguous order blocks the entire automatic delivery; unaffected active cards remain available in the customer's account. Attachments are generated only in a random 0700 local temporary directory with 0600 files; remove known files in finally, never place PDFs in WordPress media or public URLs. A killed worker can leave private temporary files; operations must ensure the system temp directory is non-web-accessible and subject to appropriate retention. Email attachments are portable bearer tickets and can be forwarded; eventual admission still checks the live entitlement. Use the same order advisory lock as issuance/refunds and persist an order-meta sending/sent barrier via Woo CRUD before transport. Explicit failures retry at most three numbered attempts, spaced five then ten minutes; unknown transport outcomes must not automatically resend. Only Woo mail acceptance is recorded, not inbox delivery. Order notes contain generic outcomes, never names, addresses or credentials. Manual recovery of blocked/unknown sends and real WooCommerce/Action Scheduler/mail/HPOS acceptance testing remain outstanding. Neither the mail worker nor paid-order hooks are registered by the bootstrap.

### Individual season ticket refund allocation (payment execution pending)
The owner selected individual refunds within a multi-holder order. Refund identity is the exact original order item and one-based holder slot, never a name or whole order. The future controlled WooCommerce refund creator must persist the private `_bil_refunded_holder_slots` mapping on the refund object before payment/refund callbacks; the reader only applies explicit allocations for confirmed gateway refunds when line quantity, paid net/tax split and slot ranges agree. A partial refund without valid allocation still holds the affected line for review; a full line refund revokes all its cards as before. The shared lifecycle plan can revoke exact slots under the existing order transaction and the same plan blocks downloads even if post-refund invalidation has not run yet. Remainder currency minor units are allocated deterministically by slot using the original paid net and per-rate tax component, not the current product price. The current WooCommerce currency precision is used for verifying refund components; actual refund creation and discounted/taxed orders remain to be tested. No self-service refund POST, payment gateway call, or customer refund button is enabled: the authoritative ticketed-match source, admission checks, refund execution/idempotency and real WooCommerce payment gateway tests must be in place first. No match or refund execution source is inferred from ordinary fixtures.

### Editorial ticket matches (registered; no sales hooks)
The owner selected one separate private `bil_ticket_match` per published canonical `bil_match`, created through the nonce-protected Selg billetter button by a user with settings and source edit permission. Creation is serialized through the existing database advisory lock; duplicates/conflicts fail closed. The copy stores the match details and a source post ID; the source link is preserved on update. Current source data, not the initial snapshot, governs the sales window, so moving the fixture changes the calculated kickoff and window. A missing/unpublished source blocks the window. The Billettkamper submenu manages these copies; generic creation/deletion and REST/public queries are disabled. Billettinnstillinger stores the default number of calendar days (5 when absent; 0–365), with an optional per-sale override; blank inherits. Sales open at local midnight on the calculated day and end at kickoff, including across daylight-saving changes. The canonical match module in this branch does not yet have an active ICS importer or provenance field, so creation is available on all valid future published canonical matches rather than ICS-only. Match purchase, actual match cancellation/status semantics, payment, and integration acceptance are still pending. No checkout/refund hooks are activated.

### Season refund deadline resolution (internal, no payment execution)
The resolver uses the original paid instant and immutable purchased season year/valid-until snapshot. A ticket match belongs to the calendar year of its kickoff in the WordPress timezone; the cutoff ignores matches outside the purchased year or after the inclusive validity date, and ignores kickoff instants strictly before payment. Only the dedicated ticket-match posts are considered, not ordinary fixtures. The earliest qualifying kickoff (including one already elapsed) competes with the exclusive 240-hour deadline. A successful empty lookup means ten days; missing/unpublished source for a published sale, ambiguous source relationships, malformed records or unavailable calendar are errors, never permission to refund. Draft ticket matches do not contribute live kickoffs, but retained elapsed history still applies. Before changing or deleting source kickoff metadata through the standard WordPress APIs, or withdrawing a published sale/source through the normal post update API, record any elapsed eligible kickoff on the sale using append-only protected metadata. A future reschedule before kickoff uses the new time; a later edit cannot erase an already elapsed kickoff. This records scheduled kickoff, not evidence that the match actually took place. Direct SQL/import bypasses, actual cancellation and admission policy, hard deletion of ticketed matches, and atomic schedule/refund execution coordination need acceptance checks before activation. The internal customer account lookup derives the deadline from the authenticated purchaser's exact active holder slot and WooCommerce paid timestamp, reusing current order/snapshot/refund validation. It exposes no refund route or action and performs no payment. Execution must recheck the deadline under the order lock and coordinate match/admission concurrency before invoking a gateway. The calendar-year assumption must be revisited if seasons span New Year.

### Individual customer refund confirmation and gateway adapter (disabled)
The account adapter contains a per-active-card confirmation disclosure with the original paid slot amount, currency and deadline; a ticket-specific nonce and explicit confirmation are required before the POST. No customer-supplied order ID, amount, line or slot is accepted. Under the existing order advisory lock the executor reloads the authenticated owner's exact holder, paid order, snapshot and refund plan, recalculates the calendar deadline and allocates the original line net and each tax rate deterministically in currency minor units. Zero-value and unsupported-gateway refunds go to manual handling; no restock for virtual cards. The WooCommerce order's private pending-refund marker is persisted before the selected active entitlement is compare-and-set to review; other holder slots are unchanged. Use native wc_create_refund with one line quantity and gateway refund enabled; the scoped woocommerce_create_refund hook attaches the private exact holder allocation before native save/payment/refund callbacks. A successful, persisted gateway-paid refund must carry that allocation and agree with the shared refund plan before revocation and clearing the pending marker. A failed or uncertain attempt retains the marker and review hold; it is not retried automatically because a gateway may have refunded money even when local persistence or transport failed. Staff must reconcile the gateway and WooCommerce refund record before clearing the marker or resolving the review hold. No success claim is made about final settlement. The explicit server-side release barrier returns false independently of the account endpoint's registration: admission verification and atomic schedule/admission/refund coordination, gateway-specific idempotency/timeout and real Vipps refund behavior, native admin refund concurrency, HPOS/legacy CRUD and HTTP permission/CSRF acceptance still need to be completed before enabling. Do not enable it merely by turning on the customer account. No production refunds are invoked by this change.

### Match-specific scanner access (editorial code management registered; no public scanner yet)
The owner selected a single simple /skann page for volunteers with a six-character alphanumeric code instead of WordPress accounts. Code management is on each ticket-match edit screen, restricted to settings-capable staff with source and sale edit permission; mutations require POST and an object nonce. A new sale receives a random 128-bit private generation seed; the displayed code is derived with a separate HMAC domain and site auth salt, using a 32-character alphabet without 0/O or 1/I. Existing sales can generate a code on demand. Staff can rotate or close the code and thus invalidate every previous device session. Access is open from 2 hours before scheduled kickoff until 3 hours after, UTC instants formatted in local time. The internal verifier serializes code attempts under the existing database advisory lock. A bounded non-autoload option tracks 120 site-wide and 20 per server-observed network address per five-minute bucket; address identifiers are keyed hashes, no raw IPs or codes stored. A shared NAT/proxy can share the per-address limit; validate hosting configuration and operational lockout behavior before launch. Candidates are bounded to active published ticket matches in the interval; ambiguous matching codes and unavailable source data fail closed. Successful verification creates an independent 256-bit random opaque device token with only a hash-derived transient key, match identity, generation and absolute expiry stored server-side. Transients may expire early and users must re-enter the code. Each use resolves the live sale and kickoff, expiration and generation again; rotation, closure, rescheduling or unpublishing invalidates prior sessions. Device attribution is a separate keyed digest, not the raw bearer or a personal account. The public route is intentionally not registered: the next phase must add secure HttpOnly/Secure/SameSite cookie transport, same-origin CSRF checks, no-store and camera UI, atomic admission storage, eligibility and concurrency protection, HTTPS/browser and abuse acceptance tests. The existing WordPress inspector/supervisor capabilities remain for privileged staff/overrides. No live admission or refund execution is enabled.
