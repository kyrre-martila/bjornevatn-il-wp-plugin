# Preliminary website data contracts (draft-1)

Design only: no CPT, metadata registration, query helper or REST endpoint in this document exists at runtime in 0.2.0. English identifiers are proposals for Phases 2–5. All fixtures in `tests/fixtures/*.json` are explicitly synthetic public projections, with fake IDs and `example.test` contacts. Never import them automatically. Etch and Bricks consume common WordPress APIs; no builder-specific fields or storage are part of these contracts.

## Team (`bil_team` proposal)

| Field | Proposed type / policy |
| --- | --- |
| `id`, `slug`, `name`, `description_html`, `status` | WP integer ID, slug, title, allowed WP post HTML, WP publication status; public queries only published records |
| `display_order` | Integer 0–10000; order ascending, then ID |
| `featured_image_id`, `hero_image_id` | Nullable positive attachment IDs, validated image MIME and accessible published media; no arbitrary private media URLs |
| `staff` (stored) | At most 30 rows with unique stable `key`, role enum `coach`/`administrator`, name, optional WP user ID, phone/email and per-field visibility booleans |
| `staff` (public) | Allowlisted visible fields only; omit a row unless name publication is approved; never include user ID or visibility/editing data |
| `training_rules` | At most 20 unique-key rows; weekday ISO 1–7, `start_local`/`end_local` HH:mm, IANA timezone, location, ISO dates `valid_from`/`valid_to` |
| `spond` (stored) | Group code and invitation URL with independent explicit publication flags, both false by default; no credentials or sync implied |
| `spond` (public) | Null unless approved; otherwise only approved `group_code` and/or HTTPS `invitation_url` |

Proposed stored contact example (not a public response):

```json
{"key":"coach-1","role":"coach","name":"Eksempel Trener","user_id":null,"email":"coach@example.test","phone":"","visibility":{"name":true,"email":true,"phone":false}}
```

Draft validation: trim text, validate contact format, reject unknown keys, duplicate row keys and excess rows. Public schema must project each field explicitly; never register the entire stored staff/Spond blob as publicly readable metadata. A private email must be absent from HTML, REST, embedded JSON and caches, even when another field is public.

Training rules describe local recurring time; expansion takes a bounded date range, converts each occurrence using its timezone and returns RFC3339 start/end instants. Proposed limits: 31 days, at most 100 occurrences. Overnight training, DST gap/fold choices, overlap/exceptions and publication permissions require owner decisions before Phase 2. Do not silently add 24-hour UTC offsets or claim schedule expansion exists.

## Match (`bil_match` proposal)

| Field | Proposed type / policy |
| --- | --- |
| `id`, `slug` | Stable local WP identity; source rescheduling must retain it |
| `source`, `external_id`, revision/last seen | Private synchronization metadata, unique external mapping in a future table; exact upstream semantics unverified |
| `home_name`, `away_name`, `club_team_ids` | Text labels, bounded list of local team IDs; unknown mappings allowed and reviewed |
| `kickoff_utc` | RFC3339 UTC string or null for TBD; source timezone stored separately as IANA string |
| `venue`, `competition`, `season` | Bounded text and explicit season identifier |
| `status` | `scheduled`, `tbd`, `postponed`, `cancelled`, `completed`; publication status separate |
| `priority` | Integer 0–100; descending website display priority, no effect on identity, sale or admission eligibility |
| `hero_override_id`, `hero_image_id` | Nullable validated image attachment ID; override is editorial input, resolved image is public output |

Draft hero precedence: match override → associated club-team hero → club fallback → null. Multiple club teams need an owner-approved tie-break; do not silently choose an arbitrary team. Public data never includes tokens, order references, holders or unimplemented sale links. Source IDs are not derived from labels/time.

## Sponsor and club positions (implemented in 0.4.0)

Sponsors use `bil_sponsor`, native title, content, featured image, publication status and `menu_order`. Optional website URL is stored as `bil_sponsor_url`. The `bil_sponsor_level` taxonomy starts with Generalsponsor, Hovedsponsor and Sponsor. Public lists query published sponsors and order by menu_order ASC, ID ASC. No agreement validity dates or private financial metadata are implemented.

Club positions use the non-public hierarchical user taxonomy `bil_position`. Term relationships link existing users to positions; `bil_position_order` stores sibling ordering. WordPress access roles remain separate. The Etch term dynamic-data filter provides `item.bil.people` for child positions: an array of `displayName`, `phone`, and `email`. Only assigned users are included; phone and email require explicit public-contact opt-in, and `.invalid` addresses are suppressed. Empty roles return an empty array. Never use raw account email or user metadata in builder templates. The taxonomy remains non-public and is not exposed through REST.

## Intended WordPress query and REST surfaces

Future CPTs use dedicated capability maps, registered typed metadata with validation/sanitization/auth callbacks, and `show_in_rest` only for allowlisted fields. Core REST can serve ordinary editorial records (`/wp/v2/bil_team`, `/wp/v2/bil_match`, `/wp/v2/bil_sponsor`, final REST bases subject to schema PR review). Do not expose raw private blobs via generic meta responses.

Derived projections may use small `bil/v1` routes and equivalent PHP query helpers:

| Draft helper / GET route | Parameters | Result ordering |
| --- | --- | --- |
| `bil_wp_query_teams()` / `/bil/v1/teams` | `page` ≥1, `per_page` 1–100, default 20 | display_order ASC, ID ASC |
| `bil_wp_get_team(id)` / `/bil/v1/teams/{id}` | positive ID; optional training range ≤31 days | One visibility-filtered team or 404 |
| `bil_wp_query_upcoming_matches()` / `/bil/v1/matches` | page/per_page; optional team ID, season, status; future range ≤366 days | priority DESC, non-null kickoff first, kickoff ASC, ID ASC |
| `bil_wp_query_active_sponsors()` / `/bil/v1/sponsors` | page/per_page; optional approved tier | approved tier order, display_order ASC, ID ASC |

Default matches exclude cancelled/completed/past fixtures, include TBD last within their priority group; postponed matches with unknown time require explicit owner publication policy. Reject unknown/invalid filters with HTTP 400 rather than unbounded fallback. Use bounded WP_Query and explicit indexes/measurement before introducing caches. List envelopes will include items, page, per_page and total_pages, with capped counts. The fixtures use a design-only `synthetic` marker and `contract_version`, not a production API envelope promise.

Public GET handlers have read-only permission callbacks and perform no migrations. Private editing endpoints check capability **and object** on every call; cookie-authenticated writes require nonce. Cache keys must include visibility/publication/time/filter context and invalidate on staff/Spond/media/status/team/source/priority edits and validity boundaries. Private fields must be excluded before caching, not filtered afterward. Builder templates must not implement visibility, synchronization, money or eligibility logic. No tested Etch/Bricks compatibility is claimed.

## Match ticket shop (0.6.6 candidate)

The private `bil_ticket_match` CPT remains editorial. Opt-in native WP query args: `post_type=bil_ticket_match`, `post_status=publish`, `bil_active_ticket_sales=true`, `post__in=[0]`, `orderby=post__in`. The empty fallback protects older plugin versions; the candidate filters active sale IDs in kickoff order only if the configured virtual hidden ticket product is purchasable. Public source projections use the existing `bil_match_*` keys and `bil_ticket_purchase_url`; no private order fields. The URL carries the sale ID via `bil_ticket_sale_id`, not the entitlement ID; the classic cart form submits the same key. Do not use `bil_match` as a checkout request parameter because WordPress reserves it as the public match post-type query variable. Configure a distinct match product in plugin settings and publish it only after approval. Classic checkout only; verify Etch native rendering, Store API rejection, PDF layout and actual payment/email before launch.

## Ticket product presentation (0.6.8)

The native classic add-to-cart form remains authoritative. The ticket fields expose WooCommerce-formatted display totals for quantities 1–5; JavaScript selects the displayed value and synchronizes holder fields. Cart totals and validation remain server-owned. Ticket-specific Etch templates must retain the native product summary hook at priority 30 and extension notices at priority 29. Do not replace the native quantity input or POST fields. Positive stock text is suppressed only for configured ticket products; unavailable/backordered notices remain intact.
