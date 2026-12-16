# Foundation installation and recovery

## Released identifiers

Plugin version is `BIL_WP_VERSION = 0.2.0`; schema version is the independent integer `BIL_WP_Installer::SCHEMA_VERSION = 2`.

| Migration | Idempotent operation | Checkpoint |
| --- | --- | --- |
| 1 | Add `bil_settings` with `club_name` only when absent; validate the stored shape | `bil_schema_version = 1` |
| 2 | Install explicit roles/capabilities; verify durable capability storage | `bil_schema_version = 2` |

`bil_migration_error` contains only the fixed `migration_failed` code, never raw exceptions, SQL or credentials. No custom domain tables, CPTs, cron jobs, REST routes, products or legacy data imports exist in this release. Future modules introduce their own numbered migrations in the same ordered list. Tests include a schema-1 checkpoint, failure after step 1 and retry to 2; these are future-step fixtures, not support for an older production release.

Activation runs the installer. An authorized POST with nonce under Diagnostics explicitly retries it after failure or a future file upgrade. Ordinary public GETs, cron and admin list views never install or repair schemas. Code updates that require a newer schema block writes until that explicit installation completes. Unsupported future schema versions are rejected without downgrade.

## Phase 6 storage foundation

Schema 5 creates the private `{$wpdb->prefix}bil_entitlements` InnoDB table, validates required columns and full unique indexes before checkpointing, and preserves existing data on retries. No ticket CPT, WooCommerce hooks, public REST endpoint, raw credential or artifact is created. A failed or incompatible table leaves the prior version checkpoint and the existing installer error gate. Do not drop or edit the table on a live installation; investigate the schema and correct it through a reviewed migration. After upgrading, use Diagnostics to complete schema 5 if activation did not run.

The holder slot is one-based by future issuance contract. An order-item/slot pair and each SHA-256 credential digest are unique; names are deliberately not unique. `match_id` and `season_year` are alternative references; `valid_until` snapshots the season validity end when issued. UTC timestamps and state are supplied by the future domain service. This migration does not issue, revoke or admit any entitlement.

Schema 6 adds a random 256-bit installation credential key in the non-autoloaded private option `bil_ticket_credential_key`. Never expose it in settings, REST, logs or diagnostics; retain it in protected database backups. It derives stable v1 opaque HMAC credentials for an order-item/holder slot without storing the raw credential on the entitlement. Deleting or changing the key breaks artifact reconstruction; the service fails closed instead of silently replacing an invalid key or a missing key when entitlements exist. No key rotation or reissue policy is exposed yet. Do not manually change it. Backups containing this key must be protected as ticket credentials.

The internal reservation accepts a validated immutable paid-order-line snapshot, checks one to five named slots, reserves all slots transactionally, and rejects conflicting replays. It returns pending IDs, never activates or revokes them. Call only outside another transaction; failures return fixed errors and may be retried. No payment or public HTTP hook calls this service yet; future adapters must verify WooCommerce payment status, order ownership, sale eligibility and refund state before invoking it, and enforce the order-wide holder limit.

The optional `bil_settings.season_product_id` refers to one existing simple WooCommerce product; no product or price is created or changed. If WooCommerce is absent the setting is preserved, and no product selector is shown. Shared selection returns zero, one or two available years, defaulting to the newest in an overlap. The internal sale snapshot validates the year and exact named quantity and captures the configured validity date. Checkout remains unregistered.

## Concurrency and failure

Installation and all implemented settings writes use the same database-scoped, blog-specific `GET_LOCK(name, 0)` advisory lock. Only the acquiring connection releases it in `finally`. A competing installer/write returns a busy error without changing state. A lost connection releases the lock at the database; no time-based lease can be stolen from a still-running migration. A nested installer is refused. Database accounts must support `GET_LOCK`/`RELEASE_LOCK`; disabled functions/proxies that cannot maintain a single connection are unsupported.

Successful migrations checkpoint in order; failures retain the previous checkpoint. Operations are idempotent, so retry resumes the failed step even if it partially wrote options or roles. This is forward recovery, not an all-or-nothing transaction: WordPress option/role APIs are not rolled back together. The installed version, persisted failure status and prerequisites gate settings writes under the same lock. Role grants have durable verification because WP_Role::add_cap has no success return. In-process option caches are invalidated after lock acquisition before reading the checkpoint. No persistent object-cache plugin has been tested.

On failure: check Diagnostics, runtime requirements and database permissions; repair the environment and retry. A schema newer than this code requires restoring compatible code, not editing the version option. Do not manually advance the checkpoint or delete a failure flag to bypass gates. If database writes themselves are unavailable, the older checkpoint still blocks the new schema's writes. No raw database error is shown by plugin diagnostics; consult controlled server logs without sharing secrets.

## Capabilities and object permissions

| Role | Deliberate grants beyond `read` |
| --- | --- |
| Existing WordPress administrator | `bil_manage_settings` only |
| `bil_club_administrator` | `bil_manage_settings`, `bil_sync_matches` |
| `bil_team_editor`, `bil_match_editor`, `bil_sponsor_editor` | Domain-only primitive edit/publish/read-private capabilities (no deletion grants) from `BIL_WP_Capabilities::editorial()` |
| `bil_ticket_manager` | `bil_manage_tickets` |
| `bil_inspector` | `bil_scan_tickets` |
| `bil_admission_supervisor` | `bil_scan_tickets`, `bil_override_admission` |
| `bil_rental_manager` | `bil_manage_rentals` |

No users are assigned to new roles automatically. Existing editor/subscriber/shop-manager grants are untouched. No club role receives `manage_options`, WooCommerce payment/refund access, media upload or general post editing. Roles can be combined deliberately for people who perform multiple jobs. Migrations add only specified capabilities and preserve pre-existing owner customizations; they do not remove unrelated role grants. WordPress administrators can assign roles through their existing user-management authority.

The domain capability map defines `edit_post`, `read_post`, `delete_post` meta capabilities and separate primitive capabilities; meta capabilities are never granted directly. Future editorial CPTs must register that map with `map_meta_cap => true`. The foundation's `can_edit(post_id, post_type)` verifies an allowlisted exact type and WordPress's object-level permission. The integration test registers a **test-only** team CPT to verify mapping; the product registers none. Global domain editing is the provisional scope; team assignment/publishing policy needs owner approval before Phase 2. Inspector match assignment and operational object checks belong to Phase 7; no scanner endpoint exists now.

All implemented admin screens and both mutation handlers recheck `bil_manage_settings`. Before migration 2 creates that capability, existing `activate_plugins` holders can reach recovery administration; menus and handlers use the same temporary requirement. This prevents a first-install failure from hiding its own retry screen. The fallback ends at schema 2 and never applies to inspectors. Mutations additionally require POST and action-specific nonce. Menus are not authorization. Settings are allowlisted to a nonempty sanitized club name, maximum 120 UTF-8 bytes, and optional season windows. Each season has a unique year, inclusive sale start/end and validity end date, validated before saving. A maximum of two seasons is supported and blank rows are omitted; overlapping and non-overlapping windows are valid. The optional settings key requires no schema migration; settings updates merge under the existing installation lock. The WooCommerce sales and ticket issuance modules remain unregistered. Domain services remain responsible for their future object context; dormant role capabilities do not enable features.

## Retention and future release operations

Deactivation/uninstall do not erase options, roles, posts or files. There is no uninstall script or reset button. No production data exists and no old data migration is provided. Preserve the old repository code and bundled licenses for selective reuse; never re-enable a quarantined file to make a feature available temporarily.

Before a future production upgrade: back up database, uploads and plugin ZIP together; test restore and the numbered upgrade on an isolated copy. Reverting PHP files alone is not a database rollback. Prefer forward recovery of a failed idempotent step; restore a consistent backup only under a separately approved operational plan. Ticket/order/admission history and privacy retention rules must be designed before those modules are released. Multisite, persistent object caches, database failover/proxies and nonstandard customized roles require separate verification.

## Ticket runtime release build

The ticket renderer uses separate Composer production dependencies under `runtime/`. Install the committed lock using `composer install --working-dir=runtime --no-dev --no-interaction --prefer-dist`, then run `composer check-platform-reqs --working-dir=runtime --no-dev` and `python3 tools/build.py && python3 tools/verify-build.py`. The build fails if the lock or installed runtime is missing or package versions differ. Composer is required on the build host only, not on WordPress. The ZIP contains the selected runtime source and licenses; the development and historical vendor trees are excluded. The ticketing hooks remain disabled pending acceptance testing.
