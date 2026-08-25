# MHM Order Finder for WooCommerce

Find a WooCommerce order without its order number - by billing phone, e-mail or
company name.

> **Status: scaffold.** There is no search functionality here yet. This
> repository currently holds the plugin shell and its quality gates, so that
> phpcs, PHPStan and PHPUnit run from the first commit rather than being
> retrofitted. Production coding starts after the Phase 0A exit report is
> approved.

## Repository layout

| Repo | Visibility | Holds |
|---|---|---|
| `mhm-order-finder` | this one | shipped free plugin source |
| `mhm-order-finder-dev` | private | environment + internal documents |
| `mhm-order-finder-docs` | private (for now) | user documentation |
| `mhm-order-finder-pro` | private | Pro add-on source |

Plans, specs and audits live in `mhm-order-finder-dev` and never in this
repository.

## Gates

Local and CI run the same commands:

```bash
composer run phpcs       # WordPress Coding Standards
composer run phpstan:0   # level 0, no baseline
composer run phpstan     # level 5, baseline allowed
composer run test        # PHPUnit
composer run gates       # all of the above, in CI order
```

The PHPUnit suite needs the WordPress test library:

```bash
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1:3306 latest
```

## Licence

GPL-2.0-or-later
