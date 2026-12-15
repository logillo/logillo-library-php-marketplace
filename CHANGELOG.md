# Changelog

Versions follow semantic versioning: a change in what a class does or how it
is called is a major version, a new class or rule a minor one, a fix a patch.

## 0.3.0

- `SettingsRules`: the collection fields a shop must fill (`REQUIRED`, `missing_collection()`) and the checks of every setting's value before it is saved (`check()`), with an error code per field for the plugin to word.

## 0.2.0

- A terminal check Logillo refuses (a request it does not accept) is told apart from one Logillo did not answer: `TerminalCheck::finding()` gives `SyncPlan::REFUSED`, `TerminalCheck::reason()` Logillo's reason, and `SyncPlan::advance()` ends the task as refused with that reason.
- `PriceRequest::missing_pickup()`: the collection address fields a shop has left blank, which every price inquiry needs.

## 0.1.0

- The shared core of the WooCommerce plugin 0.4 and the PrestaShop module 0.1: the API client and errors, regions, units, parcels and price inquiries, the collection schedule, price searches, the rate book and quotes, parcel terminal lists, limits and checks, contract checks, the network sync plan, booking requests and statuses, update files; the stand-in API.
