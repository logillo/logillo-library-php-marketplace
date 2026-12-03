# logillo-library-php-marketplace

The shared core of Logillo's marketplace plugins: what does not depend on the
shop platform, in plain PHP (7.4+, no dependencies), namespace
`Logillo\Marketplace`. It is the Composer package `logillo/marketplace-core`,
installed by each plugin from this repository (`composer.json` there); a
plugin's zip carries it in `vendor/`. The rules are in `logillo-specs`:
`specs/integrations/marketplace/plugins.adoc`.

## Versions and releases

Each version is a tag `vX.Y.Z` with a section in `CHANGELOG.md`, following
semantic versioning: a change in what a class does or how it is called is a
major version, a new class or rule a minor one, a fix a patch. A plugin
requires `^0.1`-style ranges and pins the exact commit in its
`composer.lock`. To ship a change:

1. change and test it here (`make test`), add the changelog entry, commit,
   tag `vX.Y.Z`, push the tag and publish its GitHub release;
2. in each plugin: `composer update logillo/marketplace-core`, run its tests
   and end-to-end checks, commit the lock file, release the plugin.

Dependabot in each plugin repository proposes step 2 when a new tag appears.
What a plugin installs leaves out `tests/` and `dev/` (`.gitattributes`): the
stand-in API never reaches a shop.

## What is here

* `ApiClient`, `ApiError` — the Logillo public API with the shop's key; the
  HTTP request goes through the plugin's `Transport` (WordPress's HTTP API,
  or `CurlTransport`).
* `Store` — where a plugin keeps what the library caches (WordPress
  transients and options; PrestaShop's `logillo_cache` table).
* `Regions` — the regions and their API and terminal list addresses.
* `Units`, `Parcels`, `PriceRequest` — a shop's goods as the parcels and the
  price inquiry Logillo prices.
* `Schedule` — collection dates and the pickup window.
* `PriceSearch` — runs an inquiry once, keeps its result, rejoins a search
  still running.
* `RateBook`, `Quote` — the quotes a shop offers, the customer's price, the
  quote booked when the chosen one no longer holds, what an order keeps of
  a quote, its name and delivery estimate.
* `TerminalLists`, `PointLimits`, `TerminalCheck`, `ContractCheck` — the
  published parcel terminal lists, which terminals take the parcels, whether
  Logillo delivers to one, and what an option keeps of contract checks.
* `SyncPlan` — the plan of "Sync networks".
* `BookingRequest`, `Statuses` — the booking request and its outcome, a
  booking's statuses.
* `Updates` — a release's update file.

A plugin words everything a person reads itself, in its platform's
translation system; the library's own texts are log lines and API errors.

## Test

```sh
make test
```

`dev/mock-api.php` stands in for the Logillo API, the terminal lists and a
release (`php -S 0.0.0.0:9099 dev/mock-api.php`); the plugins' end-to-end
tests run it from this repository's checkout next to theirs. Its key is
`test-key`.
