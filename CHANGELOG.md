# Changelog

## 1.0.0 (unreleased)

- Initial release of the `gistplatform/gist-api` PHP client for the Gist public API (`Gist\Api` namespace).
- Requires PHP 8.1+ and `ext-curl`; no runtime Composer dependencies.
- Covers all 130 public API operations across contacts, conversations, events, tags, subscription types, segments, forms, campaigns, teams, teammates, companies, company properties, contact notes, company notes, pipelines, stages, deals, articles, collections, assets, news centers, news items and ecommerce.
- Returns associative arrays with string keys and `Gist\Api\Page` for lists, with lazy pagination, cursor support and link safety.
- Applies local validation, shared error mapping, HTTP 200 error detection, retry rules with safe write handling, multipart uploads and per-request thread safety.
- Documents known API workarounds for teammates, collection updates and article listing/search.

Version 1.0.0 is not yet tagged or published on Packagist.
