# Changelog

## 0.6.3 — 2026-12-18

- Capture the configured published sales terms in WooCommerce order metadata before payment, using the classic and Store API checkout hooks.
- Attach the captured terms as PDF (UTF-8 text fallback) to native customer order confirmation emails, and the official Norwegian Q-0319B withdrawal form where at least one line is not demonstrably exempt.
- Keep existing private season-ticket delivery unchanged; no payment, refund or order-status changes.
- Include the government form and existing PDF runtime's Helvetica metrics in the reproducible package; add focused WooCommerce regression tests.
