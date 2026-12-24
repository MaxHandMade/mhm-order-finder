# MHM Order Finder – Admin Order Search for WooCommerce

Find a WooCommerce order without its order number - by phone, email, name,
company, address or tracking number.

It never changes an order's details, leaves the WooCommerce Orders screen as it
is and sends nothing to an outside service.

| Searched field | Notes |
|---|---|
| Order number | |
| Billing phone | formatting and country code are normalised |
| Billing email | |
| Billing name | partial match |
| Billing company | partial match |
| Billing address and town or city | partial match |
| Tracking number | Advanced Shipment Tracking 4.0.2 or later |

Requires WordPress 7.0, WooCommerce 11.1 and PHP 8.3. High-Performance Order
Storage and the legacy order tables behave the same.

## Building the admin screen

The React source is in `src-react`, the built files are in `assets/admin`.

```bash
composer install
npm ci
npm run build
```

## Gates

Local and CI run the same commands:

```bash
composer run phpcs       # WordPress Coding Standards
composer run phpstan:0   # level 0, no baseline
composer run phpstan     # level 5, baseline allowed
composer run test        # PHPUnit
composer run gates       # all of the above, in CI order
```

One gate is not part of `gates`, because it needs a throwaway WordPress with
the Plugin Check plugin active. It builds the ZIP, or checks the one you give:

```bash
composer run check:plugin-check -- --wp=/path/to/wordpress [--zip=/path/to/archive.zip]
```

The PHPUnit suite needs the WordPress test library:

```bash
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1:3306 latest
```

## Licence

GPL-2.0-or-later
