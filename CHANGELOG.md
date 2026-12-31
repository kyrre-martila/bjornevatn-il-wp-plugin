# Changelog

## 0.7.8 — 2026-12-31

- Expose the assigned club-position holders to Etch term loops with a minimal public name and explicitly opted-in contact projection; omit placeholder email addresses.
- Cover empty roles, multiple holders, assignment removal and contact privacy in the integration suite.

## 0.7.7 — 2026-12-29

- Register manual rentals with contact details, agreed price and optional recorded external payment without creating WooCommerce orders.
- Allow validated edits of unlinked, unpaid rental terms and notes via the detail screen and native Abilities. Preserve paid and order-linked financial history.
- Remove rental bulk actions, add status colors and require explicit confirmation for trash actions.

## 0.7.6 — 2026-12-28

- Replace expanded rental list cards with a compact native WordPress list and individual protected detail pages.
- Keep contact details, notes, order links and validated rental actions on the detail page, including direct links from the admin calendar.

## 0.7.5 — 2026-12-28

- Add authenticated WordPress Abilities for BIL editorial, ticket-match and rental administration.
- Share rental creation, decisions, cancellation, internal notes and protected trash lifecycle between wp-admin and MCP.
- Keep linked rental orders and ticket history protected; package the Abilities module in release ZIPs.

## 0.7.4 — 2026-12-28

- Restore rental administration, settings tabs and booking action layout from PR #49 alongside customer communication from PR #50.

## 0.7.3 — 2026-12-28

- Require a mobile number in native account registration and profile forms, using WooCommerce billing phone storage.
- Clarify rental approval emails with a prominent payment button and populate missing billing names.
- Notify customers of received, rejected and paid rental requests; return administrators to the rental list after decisions.

## 0.7.2 — 2026-12-27

- Simplify rental booking with selected rate cards, native time dropdowns and a server-calculated period summary.
- Hide selection controls during an active reservation, retain the existing hold when editing and focus the next booking step.
- Replace the wide rental settings table with responsive labelled fieldsets.

## 0.7.1 — 2026-12-24

- Configure allowed start weekdays and hours per rate; resume or change an active hold without extending its expiry.

- Add date-first rental selection, asynchronous calendar navigation and server-calculated quotes.
- Add expiring browser-owned holds, countdown, cancellation and account return; reserve submitted requests until club review.
- Apply cleanup buffer only after rentals, not club blocks.
- Add hold ownership, expiry and request availability regression coverage and package the rental navigation script.

## 0.7.0 — 2026-12-23

- Add private clubhouse rental records, configurable rates and buffer, availability calendar, manual bookings and blocked periods.
- Add authenticated rental requests, administrator approval and linked native WooCommerce payment orders; validate booking ownership, amount and availability.
- Add customer rental account endpoint and manual cancellation of unpaid reservations after payment verification.
- Expose semantic calendar and request shortcodes for Etch styling; prevent direct cart purchase of the configured rental product.
- Include rental module in release packaging and add regression coverage for overlap and payment validation.

## 0.6.13 — 2026-12-21

- Correct match ticket PDF contrast and holder positioning; fit long team names within their own text areas. Season card and QR rendering remain unchanged.
- Keep native shared WooCommerce order emails with a neutral completed-order heading/subject and conditional PDF-attachment information linking to Min side; retain existing consumer information and attachment handling.
- Fix ticket issuance for Norwegian and other Unicode holder names with WordPress column-aware inserts; preserve the ASCII credential hash, locked snapshot checks and rollback.
- Cover rendered match PDFs, long names, native email content, paid mixed orders and unpaid order rejection in regression checks.

## 0.6.12 — 2026-12-21

- Align the empty purchase state with the ticket empty state; preserve native populated order views and WooCommerce hooks.
- Add account section headings and a collapsible password fieldset using native form hooks, preserving WooCommerce validation and nonce handling.
- Simplify single-address text and include the empty-order template in release package verification.

## 0.6.11 — 2026-12-21

- Include the account dashboard template in the release ZIP and verify its presence in the packaged artifact.
- Add an empty ticket state linking to the ticket sales page; simplify native purchase and address text and move nonce-protected logout below account content.
- Preserve native WooCommerce profile validation, ticket ownership, download permissions and existing account endpoints.

## 0.6.10 — 2026-12-21

- Make the existing authenticated ticket list the WooCommerce account dashboard; simplify navigation to tickets, purchases and profile, and group native address management under the profile.
- Keep existing ticket URLs, PDF authorization, WooCommerce form handling and extension hooks; mark account pages non-cacheable.
- Add semantic ticket status and holder markup for builder styling; cover dashboard routing, navigation and private ticket rendering in regression tests.

## 0.6.9 — 2026-12-21

- Expose the single available season year and validated active match details through Etch's native post dynamic-data filter; templates own layout and presentation.
- Keep WooCommerce form controls, holder validation, existing live totals and fallback ticket information unchanged.
- Cover the public data projection for ordinary products, overlapping seasons and invalid or inactive match sales in WooCommerce integration tests.

## 0.6.8 — 2026-12-21

- Show live ticket totals using WooCommerce tax-aware display prices and currency formatting; retain native cart calculations and validation.
- Improve holder fields and selected match information, and omit positive stock text for configured ticket products only.
- Add checkout quantity and display-price regression coverage.

## 0.6.7 — 2026-12-21

- Fix match-ticket product routing by using a dedicated `bil_ticket_sale_id` request parameter instead of the public `bil_match` post-type query variable.
- Cover real WordPress request routing and rendered holder fields in the WooCommerce regression suite.

## 0.6.6 — 2026-12-21

- Extend classic ticket checkout with explicit match-sale selection, shared holder/quantity validation and canonical match entitlement issuance.
- Deliver match PDFs in native paid order emails and through authenticated My Account downloads; retain existing refund release barrier.
- Keep match products unpublished until approval and acceptance testing.

## 0.6.5 — 2026-12-19

- Attach season-card PDFs to paid native WooCommerce customer order emails, including mixed orders before physical fulfillment; retain bounded native-email recovery and private temporary attachments.
- Record successful withdrawal-form delivery to avoid repeating the attachment in later confirmations.
- Present the email address as the login in new-account emails without changing existing usernames or password reset links.

## 0.6.4 — 2026-12-19

- Issue season tickets when an order is manually marked completed, including cash-on-delivery orders that do not invoke WooCommerce payment completion.
- Do not issue season tickets for COD orders still processing, even if WooCommerce records a paid date.
- Exercise the completed-order hook, deferred PDF email delivery and duplicate protection in the WooCommerce integration suite.
- Use shared, readable order information in native customer email bodies; stop generating and storing copies of full terms. Preserve existing records and the conditional official withdrawal-form attachment.

## 0.6.3 — 2026-12-18

- Capture the configured published sales terms in WooCommerce order metadata before payment, using the classic and Store API checkout hooks.
- Attach the captured terms as PDF (UTF-8 text fallback) to native customer order confirmation emails, and the official Norwegian Q-0319B withdrawal form where at least one line is not demonstrably exempt.
- Keep existing private season-ticket delivery unchanged; no payment, refund or order-status changes.
- Include the government form and existing PDF runtime's Helvetica metrics in the reproducible package; add focused WooCommerce regression tests.
