=== MHM Order Finder for WooCommerce ===
Contributors: maxhandmade
Tags: woocommerce, orders, order search, hpos, customer support
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find a WooCommerce order without its order number — consistent search across HPOS and legacy order storage.

== Description ==

**MHM Order Finder for WooCommerce** helps store administrators, support teams, and fulfillment staff locate WooCommerce orders quickly when a customer does not have their order number.

It does not replace or alter the native WooCommerce Orders screen. Instead, it provides a focused search workflow with consistent behavior across both WooCommerce High-Performance Order Storage (HPOS) and legacy post-based order storage.

= Searchable fields (Lite 1.0 contract) =

* **Order number** — exact match on order ID.
* **Shipment tracking number** — exact match (separator- and case-normalized) for orders tracked with **Advanced Shipment Tracking for WooCommerce (4.0.2+)**. Other tracking plugins use different schemas and are not supported.
* **Billing phone** — exact match with phone-format normalization (stored customer phone values are never modified).
* **Billing email** — exact, case-insensitive match.
* **Customer name** — partial match on combined billing first and last name with Unicode and Turkish-aware case folding.
* **Company name** — partial match on billing company name (note: WooCommerce hides the checkout company field by default unless enabled in store settings; this plugin does not modify your checkout fields).
* **Billing address and city** — partial match on combined street address and city; list results indicate that the address matched without exposing masked address details.

= Privacy and storage principles =

* **HPOS and legacy parity** — works identically whether WooCommerce HPOS is enabled, running in compatibility sync mode, or using legacy post storage.
* **Non-destructive** — stored customer and order fields are never altered. Normalized shadow meta values are additive and removed when the plugin is uninstalled; your orders and customer records are never deleted.
* **No external calls** — the free plugin makes no outbound HTTP requests, collects no telemetry, and runs no license checks.
* **Explicit scope** — tax ID, product SKU, and customer notes are intentionally outside the 1.0 search surface.

= Requirements =

* WordPress 6.9 or higher
* WooCommerce 10.8 or higher (tested up to WooCommerce 11.0)
* PHP 8.2 or higher (PHP 8.3+ recommended)
* MariaDB 10.11+ or MySQL 8.4+

== Installation ==

1. Ensure WooCommerce 10.8 or higher is installed and active.
2. Upload the `mhm-order-finder` directory to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
3. Activate **MHM Order Finder for WooCommerce** through the Plugins screen in WordPress.

== Frequently Asked Questions ==

= Does this plugin replace the WooCommerce Orders screen? =

No. It leaves the native WooCommerce Orders screen, its queries, and its filters untouched.

= Does it work with WooCommerce HPOS (High-Performance Order Storage)? =

Yes. HPOS compatibility is declared and the test suite runs against both HPOS and legacy order storage.

= Which shipment tracking plugins are supported for tracking number search? =

Only **Advanced Shipment Tracking for WooCommerce (4.0.2+)** is supported. If it is not installed, tracking number search simply returns no matches and does not cause errors.

= Does uninstalling the plugin delete any orders or customer data? =

No. Uninstalling removes only this plugin's own options and normalized shadow meta keys. WooCommerce orders and customer fields remain untouched.

== Changelog ==

= 0.0.1 =
* Initial plugin scaffold, HPOS compatibility declaration, `mhm/ui-core` integration, extension seam contract, and automated quality gates.
