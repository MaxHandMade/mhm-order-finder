=== MHM Order Finder – Admin Order Search for WooCommerce ===
Contributors: maxhandmade
Tags: woocommerce, orders, order search, hpos, customer support
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find a WooCommerce order without its order number: by phone, email, name, company, address or tracking number.

== Description ==

A customer calls about an order and does not know the order number. Type what they do know. **MHM Order Finder** searches your orders by phone number, email address, name, company, address or shipment tracking number, and shows which detail matched.

The screen is under **WooCommerce → MHM Order Finder**. It never changes an order's details, and it leaves the WooCommerce Orders screen as it is.

= What you can search by =

* **Phone number:** the whole billing number, not just its last digits, with or without spaces, country code or leading zero. `0532 123 45 67` and `+90 532 1234567` find the same order. A number without a country code is read as a number in your store's country.
* **Email address:** the whole billing address.
* **Name, company, billing address and town or city:** any part of it, from 3 characters, with the words in any order. Upper and lower case do not matter, and neither do Turkish letters: `yilmaz` finds `Yılmaz`.
* **Shipment tracking number:** the whole number, for orders tracked with Advanced Shipment Tracking for WooCommerce 4.0.2 or newer.
* **Order number:** the order's own number in WooCommerce.

= What your staff see =

* The result list shows phone numbers, email addresses and tracking numbers masked. When an address matches, the list says so without showing it.
* **Details** opens one order with the full contact details and buttons to copy them. **Open in WooCommerce** opens the order in a new tab.
* Only users who may edit orders can open the screen, and each order is checked against the user's own permission to read it.
* The whole screen works from the keyboard.

= Your customers' data =

* Nothing is sent anywhere. The plugin makes no external requests.
* To search quickly, it keeps a simplified copy of the searchable details with each order, in your own database. Uninstalling the plugin deletes the copy. Your orders stay.
* The search term is sent in the request body, so it does not end up in web server logs or the browser history.

It works with WooCommerce High-Performance Order Storage (HPOS), with the older order storage, and with compatibility mode.

English and Turkish are included.

== Installation ==

1. In **Plugins → Add New Plugin**, search for "MHM Order Finder", then install and activate it. WooCommerce 11.1 or newer must be active.
2. Open **WooCommerce → MHM Order Finder** and type what you know about the order.

Orders you already have are prepared for search in the background. See "How long until my existing orders can be found?" below.

== Frequently Asked Questions ==

= WooCommerce already has an order search. Why this one? =

It is made for the moment a customer is on the phone. It finds a phone number with or without the country code, says which detail matched, hides contact details in the list, and gives the same results with either order storage.

= How long until my existing orders can be found? =

The plugin prepares them in the background, newest first, for about 20 seconds every 5 minutes. In our tests that was about 2,400 orders each time, so 10,000 orders take about 25 minutes and 100,000 orders about 3.5 hours. Your server may be slower or faster. A notice shows how many orders are left. New orders can be found at once, and an email address or order number works for every order from the start.

This uses WordPress's scheduled tasks. If they are turned off on your site and nothing replaces them, older orders are not prepared.

= Why do I see a message about the 1,000 most recent orders? =

One search looks at the 1,000 most recent matching orders. If more match, the screen says so. Type more of the name or address, or use the phone number or email address.

= Which tracking plugins are supported? =

Advanced Shipment Tracking for WooCommerce, version 4.0.2 or newer. Without it, everything else works.

= Can I search by province, postcode or shipping address? =

No. The address search covers the street and the town or city of the billing address. Whole provinces would match too many orders to help you find one.

= I use a plugin that gives orders their own numbers. Can I search by those? =

No. The search uses the number WooCommerce itself gives the order. You can find the order by any of the other details.

= Searching by company finds nothing. Why? =

WooCommerce hides the company field at checkout unless you turn it on. If customers cannot enter a company, there is nothing to find. The plugin does not change your checkout.

= Can I use it on a multisite network? =

Activate it on each site that needs it. Every site searches its own orders. Network activation is not supported.

= My host or a security plugin records requests. Does that matter? =

It can. Some firewalls and monitoring tools store the content of requests, and that content includes what your staff search for. If you use one, have it leave out requests to `mhm-order-finder/v1`.

= What happens when I uninstall it? =

Deleting the plugin removes its settings, its scheduled tasks and the search copy. Orders and customer details are not touched.

== Screenshots ==

1. Search by name. Contact details are masked, and each row says what matched.
2. One order opened, with the full contact details and buttons to copy them.
3. Search by shipment tracking number.

== Source code ==

The admin screen is built from React source that is not part of the download. The readable source of everything is public:

* Plugin: [github.com/MaxHandMade/mhm-order-finder](https://github.com/MaxHandMade/mhm-order-finder). The screen's source is in `src-react`. To build it, run `composer install`, `npm ci` and `npm run build`.
* Shared interface library, in `vendor/mhm/ui-core`: [github.com/MaxHandMade/mhm-ui-core](https://github.com/MaxHandMade/mhm-ui-core).

== Changelog ==

= 1.0.0 =
* First release.
