# logillo-library-php-marketplace

The shared, platform-free core of Logillo's marketplace plugins
(`logillo-integration-marketplace-woocommerce`,
`logillo-integration-marketplace-prestashop`); see `README.md`.

## Notes

- PHP 7.4 syntax, no dependencies, no platform functions: a platform's HTTP
  and storage come in through `Transport` and `Store`, its log as a callable.
- No text a person reads: plugins word and translate their own.
- After a change: `make test` here, then `make lib` and the end-to-end tests
  in each plugin. The plugins' copies are never edited by hand.
- Never book on Logillo's API from a test; `dev/mock-api.php` stands in.
