# logillo-library-php-marketplace

The shared core of Logillo's marketplace plugins: what does not depend on the
shop platform, in plain PHP (7.4+, no dependencies), namespace
`Logillo\Marketplace`. Each plugin carries a copy of `src/` — the WooCommerce
plugin in `plugin/lib/`, the PrestaShop module in `logilloshipping/lib/` —
made by the plugin's `make lib`, which also adds the platform's direct-access
guard to each file and copies `dev/mock-api.php`. The rules are in
`logillo-specs`: `specs/integrations/marketplace/plugins.adoc`.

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
tests run against it. Its key is `test-key`.
