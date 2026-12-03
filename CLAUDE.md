# logillo-library-php-marketplace

The shared, platform-free core of Logillo's marketplace plugins
(`logillo-integration-marketplace-woocommerce`,
`logillo-integration-marketplace-prestashop`); see `README.md`.

## Notes

- PHP 7.4 syntax, no dependencies, no platform functions: a platform's HTTP
  and storage come in through `Transport` and `Store`, its log as a callable.
- No text a person reads: plugins word and translate their own.
- A Composer package (`logillo/marketplace-core`), released by tag `vX.Y.Z`
  with a `CHANGELOG.md` entry, semantic versioning. After a change: `make
  test`, changelog, commit, tag, release; then `composer update
  logillo/marketplace-core` and the end-to-end checks in each plugin. Tags and
  releases are published only on the user's word.
- Never book on Logillo's API from a test; `dev/mock-api.php` stands in.
