# iWorks.ie Gentle Link Checker

Free WordPress plugin that checks links on your site in small batches. Built on [`iworks-tools-core`](https://github.com/littlegreenman70/iworks-tools-core).

Nothing locked, no Pro version. Not submitted to wordpress.org from this repository (Health Check is already in review).

## Requirements

- WordPress 6.5+
- PHP 7.4+ (no typed properties, union types, `match`, named arguments, enums, nullsafe or `readonly`)
- Composer and PHP 8.x for development tooling (Strauss needs PHP 8)

## Local development

```bash
composer install
composer lint
composer analyse
composer test:unit
bin/install-wp-tests.sh iworks_tests_lc root '' 127.0.0.1 latest
composer test:integration
composer build
```

Install the built zip on the local site; do not symlink this repo into `wp-content/plugins/`.

## License

GPL-2.0-or-later
