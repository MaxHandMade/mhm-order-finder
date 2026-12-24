![MHM Order Finder – Admin Order Search for WooCommerce](.wordpress-org/banner-1544x500.png)

# MHM Order Finder – Admin Order Search for WooCommerce

A customer calls about an order and does not know the order number. Type what
they do know, and MHM Order Finder shows the order and which detail matched.

![Searching for "yılmaz" lists three orders with masked contact details](.wordpress-org/screenshot-1.png)

## What you can search by

| Detail | How it matches |
|---|---|
| Phone | the whole billing number, however it is written: `0532 123 45 67` and `+90 532 1234567` find the same order |
| Email | the whole billing address |
| Name, company, address, town or city | any part from 3 characters, words in any order; `yilmaz` finds `Yılmaz` |
| Tracking number | the whole number, with [Advanced Shipment Tracking](https://wordpress.org/plugins/woo-advanced-shipment-tracking/) 4.0.2 or later |
| Order number | WooCommerce's own number for the order |

## Your customers' data

- The result list masks phone numbers, email addresses and tracking numbers.
  Full details appear only when you open an order.
- Only users who may edit orders can open the screen, and each order is checked
  against the user's own permission to read it.
- The plugin makes no external requests, and the search term is never in the URL.
- It keeps a simplified copy of the searchable details in your own database.
  Uninstalling the plugin deletes the copy; your orders stay.

It never changes an order's details and leaves the WooCommerce Orders screen as
it is. English and Turkish are included.

## Requirements

WordPress 7.0, WooCommerce 11.1 and PHP 8.3, or newer. It works with
High-Performance Order Storage (HPOS), the older order storage and compatibility
mode.

[readme.txt](readme.txt) answers common questions, such as how long existing
orders take to become searchable.

## Building from source

A plain download of this repository does not run as a plugin: the PHP
dependencies in `vendor/` are not committed. The admin screen's React source is
in `src-react`, and its built files in `assets/admin` are committed.

```bash
composer install
npm ci
npm run build
```

## Checks

Run these before you open a pull request. CI runs them too.

```bash
composer run gates   # coding standards, static analysis, translations, PHPUnit
npm test             # Jest, for the admin screen
```

PHPUnit needs the WordPress test library and a MySQL or MariaDB server:

```bash
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1:3306 latest
```

Two more checks need a throwaway WordPress:

- **Plugin Check**, WordPress.org's own tool, on the release archive:
  `composer run check:plugin-check -- --wp=/path/to/wordpress`
- **Browser tests**: `e2e/setup.sh` builds a shop from a release archive, then
  `npm run test:browser` runs against it. The options are at the top of the script.

## Reporting a problem

Open an [issue](https://github.com/MaxHandMade/mhm-order-finder/issues) with your
WordPress, WooCommerce and PHP versions. Leave out real customer details.

## Licence

GPL-2.0-or-later
