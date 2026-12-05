# Proposed target architecture

Status: proposal, not implemented by this PR. Read [AUDIT.md](AUDIT.md) for verified current behavior and owner decisions; [ROADMAP.md](ROADMAP.md) defines incremental delivery. Existing implementation and identifiers are the starting point. No production-data state is assumed.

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

Teams/matches/sponsors/public data must work when WooCommerce is absent. Disable only dependent commerce actions with useful Norwegian diagnostics. Public data must not query ticket holders or scan tables. Admission uses entitlement services rather than constructing its own payment rules. Modules register their own hooks through the bootstrap; migrate existing functions behind compatible entry points before removing anything.

## Proposed directory structure

Introduce directories only when the corresponding module is changed; do not move the whole repository at once.

```text
bjornevatn-il-wp-plugin.php          # minimal bootstrap and plugin metadata
includes/
  class-plugin.php                  # explicit module loading
  constants.php                     # preserve legacy identifiers initially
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
  legacy/                          # only adapters still needed by real consumers
assets/js/                         # scanner/admin scripts, no domain authority
lib/                               # runtime vendor distribution, tracked licenses
languages/
tests/                             # unit fixtures and WP/Woo integration suites
  fixtures/
docs/
```

Existing files can remain until a scoped PR benefits from moving them. Composer may manage runtime libraries and dev tools through a lockfile/build process; adding a dependency is not a prerequisite for modularization. Preserve licenses and establish the origin/version of the bundled jsQR source. Consider PHP namespace isolation only if dependency collisions justify its build cost.

## Data models and relationships

Names below are proposed English technical identifiers, **not schema changes or promises of final table/field names**. Existing Norwegian CPT/meta keys remain supported during transition.

### Editorial content: CPTs and registered metadata

| Entity | Proposed storage and fields | Relationships / rationale |
| --- | --- | --- |
| Team | New `bil_team` CPT: title, description/editor, featured image, dedicated hero attachment, status and display order | Editorial revisions/media/WP permissions. Stable local team ID, independent of source team names. |
| Team staff | Initially validated structured team meta: stable row key, role (coach/administrator), name, optional WP user ID, phone/email and per-field visibility | Multiple people per team; do not require a login for every contact. If cross-team shared contact editing becomes a real need, evaluate a private contact entity then. |
| Training rule | Structured team meta: weekday, local start/end time, location, valid-from/to and timezone | Small recurring editorial schedules; define overnight/overlap/exception behavior before implementation. Generate occurrences for a bounded date range, respecting Oslo DST rather than adding 24-hour UTC offsets. |
| Spond | Team meta for group code/invitation URL with explicit publication policy | Store private by default; publish only approved fields. No implied synchronization with Spond. |
| Match | Retain `fotballkamp`: home/away source labels, club-team associations, kickoff UTC (nullable for TBD), source timezone, venue, competition/season, fixture status, source revision/last seen, priority, hero override | Editorial CPT retains WP ID across updates and supports builder queries. Team mappings use local IDs and source team identities where available; allow unknown mapping pending review. |
| Match sale | Retain `billettsalg_kamp` initially: canonical match ID, explicit sales state/window and historical display snapshot | Avoid breaking orders/tickets. Later decide whether it remains a separate offer or becomes settings on a match; migrate only with a clear need. |
| Season | Initially bounded plugin settings for identifier, label, validity, presale window and explicit eligible-match rule | A settings model is sufficient unless separate editorial season pages/workflows become necessary. Do not identify seasons solely by the server's current year. |
| Sponsor | New `bil_sponsor` CPT: name, logo attachment, website URL, tier, valid-from/to, display order | Editorial data, optional tier taxonomy if editors need shared tier management. Public query applies validity and publication policy. |
| Rental resource/rules | Start with one configurable clubhouse resource and validated settings for prices/windows/buffers | Avoid a generic resource platform until multiple resources are confirmed. Reservations are transactional, not editorial posts. |

Public descriptions support normal WordPress formatting under an explicit allowed-content policy. Use attachment IDs rather than arbitrary image URLs for team/sponsor/hero media. Staff contact data needs a deliberate public projection: registering a whole structured contact blob in REST would bypass individual visibility. Spond links and private contacts must not appear in public responses, caches or HTML accidentally.

### Transactional data: small purpose-specific tables

Postmeta cannot enforce uniqueness over holder slots, match admissions or overlapping bookings. Use `$wpdb->prefix` tables with schema versions, prepared queries and supported transactional storage. Validate engine/transaction support in diagnostics. Use WordPress APIs for CPTs and WooCommerce CRUD for orders; direct SQL is limited to plugin-owned tables. Exact columns/index sizes need a migration PR and tests.

| Table concept | Keys / fields | Invariants |
| --- | --- | --- |
| External match identity | source namespace, immutable external match ID, local match post ID, last source revision | UNIQUE `(source, external_id)` and a deliberate rule for one-to-one mapping. Prevent concurrent upserts from creating two canonical posts; reserve identity and reconcile interrupted creation. A tiny mapping table preserves editorial CPT benefits while enforcing external uniqueness. |
| Entitlement | internal ID, legacy ticket post ID if any, order/item IDs, holder index/name, type, match or season reference, state, token hash, timestamps | UNIQUE `(order_item_id, holder_index)` for new issuance; UNIQUE credential hash. Match tickets point to one canonical match; passes refer to a defined season/eligibility rule. Preserve legacy references without inventing order-item links. |
| Artifact/delivery state | entitlement ID, artifact kind/version, storage key, status, attempt/error metadata, delivery state | Unique work key per entitlement/kind/version; retries resume without issuing another entitlement. Keep raw credentials/artifact access private. A small entitlement-row state may suffice initially; separate rows only when multiple versions/attempt tracking require them. |
| Accepted admission | entitlement ID, canonical match ID, accepted-at UTC, inspector ID | UNIQUE `(entitlement_id, match_id)` as the final duplicate barrier; no check-then-write acceptance. |
| Admission attempt | entitlement reference when known, match ID, timestamp, inspector, outcome, override reason/actor | Append-only history, including rejected/overridden attempts. Redact raw codes; define retention. Overrides do not silently remove the original accepted-admission constraint. |
| Reservation | resource ID, start/end UTC, local timezone, state, hold expiry, Woo order/item IDs, price/rule snapshot | No overlapping blocking intervals for one resource; lock a stable resource row for overlap check + insert/update in one transaction. A unique start time alone is insufficient. |

Keep the legacy ticket CPT readable/administerable until migration is reconciled; the transactional entitlement becomes admission authority only after a controlled cutover. Do not maintain two competing write authorities indefinitely. Use explicit services for state transitions so classic checkout, Store API, admin and jobs enforce the same rules.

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

Classic and Store API adapters validate match/season selection, published/active eligibility, sale window and exact holder count against quantity using common logic. Recheck at order creation/payment transition. Save machine-readable order-item snapshots and retain existing display metadata for backward compatibility. Agree how cart quantity edits acquire missing holder names.

WooCommerce remains responsible for pricing totals, tax, payment, orders and refunds. Define issuance eligibility using agreed paid/status rules; retryable callbacks reserve unique holder slots and persist entitlement state. Same-name holders remain distinct. Do not use generated flags as the only duplicate barrier.

Generate QR before PDF when required; render to temporary protected files and replace only after success. Validate QR round-trip decode and Norwegian fonts. Deliver via a retryable, idempotent job using WooCommerce's existing scheduling capability where available; do not add another queue framework. Delivery retries must not create new entitlements, and transport success is not proof the recipient read an email.

Cancellation/refund revokes the affected entitlement(s), records why and invalidates admission immediately. Partial refunds require a defined holder allocation workflow; never arbitrarily revoke the first name match. Keep historical snapshots and admission records according to agreed retention. Recompletion/reactivation follows explicit rules and preserves identity/history. HPOS and legacy deletion must use WooCommerce lifecycle APIs, independent of `shop_order` posts.

### Atomic admission

Require login, dedicated capability, nonce for cookie-authenticated requests and an authorized selected match. Resolve an opaque credential privately; check active lifecycle, match/season eligibility and admission policy. Lock the entitlement row (or equivalent atomic state strategy) while validating/inserting admission so a simultaneous revocation cannot race acceptance. A unique accepted-admission key ensures only one first admission succeeds across devices. Record the outcome and operator in the same transaction where consistency requires it.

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

## Migration strategy

### Shared preconditions

Inventory site versions, all existing posts/meta/options, products/SKUs, order-item metadata, ticket codes/files/scans and external consumers. Establish a tested backup/restore and staging rehearsal. Introduce separate schema/data version options, resumable batches/checkpoints, dry-run counts and reconciliation reports. A plugin version bump is not a migration mechanism by itself. Avoid long migrations on ordinary page loads.

### If no production data exists

After owner confirmation, install new transactional schemas and editorial registrations on a clean staging database, seed only approved configuration and run acceptance tests. Existing development data can be migrated or reset **only with explicit authorization**. Keep current identifiers/adapters where they simplify continuity; do not carry a complex migration layer for data that is confirmed absent.

### If production data exists (or remains unknown)

1. Take protected backups including uploads; inventory duplicates, orphan sale/source links, same-name holder under-issuance and missing order items. Preserve current behavior until the new path is proven in staging, except separately authorized urgent safety fixes.
2. Add new schema/fields without destructive renames. Keep CPT/meta/SKU constants and legacy activation aliases readable. Preserve local match/sale/ticket IDs and public URLs where practical.
3. Map existing fixtures to external identities with explicit confidence. Name/time hashes are hints only; postponed/ambiguous matches go to human review. Do not reconnect sold tickets automatically to a different fixture.
4. Backfill entitlements retaining legacy ticket ID, code, artifact references and scan summaries. Recover order-item/holder slots only from reliable evidence; repeated names and incomplete history require review. Legacy global scan counts cannot be invented into match-specific histories; preserve them as legacy summaries.
5. Validate counts, commercial linkage, unique constraints and private-file access in a report. If duplicate legacy codes exist, plan credential replacement/delivery without silently invalidating other holders. Move artifacts to protected storage and retire old public paths/caches under an agreed plan.
6. Cut over issuance/admission to one authority during a controlled window or with explicit feature gating. Reconcile callbacks received during migration and prevent dual issuance. Keep read-only legacy adapters until all consumers are moved.
7. Retain rollback instructions and old data until reconciliation is signed off. Once real scans/orders are written to the new model, rollback must reconcile those writes; reverting plugin files alone is unsafe. A restore must not discard legitimate post-backup payments.

Uninstall/deactivation must not erase club, financial or admission data automatically. Data deletion is a separate documented operation. Each migration PR specifies forward/rollback behavior, batch recovery, multisite assumptions and tests; multisite support is not assumed until chosen/tested.

## Trade-offs and decisions

CPTs preserve familiar editing and builder integration but cannot guarantee transactional uniqueness. A few purpose-specific tables add migration burden while solving concrete issuance/admission/booking races; they do not justify replacing all editorial storage. Keeping the sale snapshot initially reduces commercial migration risk but requires explicit rules for displaying current fixture details versus historical purchase details. Structured staff/training meta keeps the first team register small; shared contacts or complex exceptions may later justify separate entities.

WP-Cron and WooCommerce scheduling avoid extra infrastructure but depend on hosting execution and monitoring. Live feed identity, supported versions, role assignments, public contact/Spond policy, season/re-entry/refund rules, hero precedence, rental rules and production data status remain owner decisions listed in the audit. None of these proposals establishes tested compatibility or authorizes schema changes in this documentation PR.
