# Changelog

## 1.1.0 (2026-12-29)

- Native coverage for all 59 remaining public API operations: article redirects; collection and Help Center contents; ticket types, states and tickets (search, creation, conversion, updates, notes, assignment, status, linking, sharing and deletion); ideas and idea issues; insights and transcript extractions; Feedback boards, roadmap and posts; and news shipping previews.
- Caller-controlled preview, review, confirmation and versioned operations require explicit caller-supplied IDs, versions, reviews, confirmation flags and credentials. Previews do not write, and the client never infers approval, chains follow-up actions or polls; writes are not replayed after an uncertain delivery.

## 1.0.0 (2026-12-19)

- Initial release of the `gistplatform/gist-api` PHP client for the Gist public API (`Gist\Api` namespace).
- Requires PHP 8.1+ and `ext-curl`; no runtime Composer dependencies.
- Covers all 130 public API operations across contacts, conversations, events, tags, subscription types, segments, forms, campaigns, teams, teammates, companies, company properties, contact notes, company notes, pipelines, stages, deals, articles, collections, assets, news centers, news items and ecommerce.
- Returns associative arrays with string keys and `Gist\Api\Page` for lists, with lazy pagination, cursor support and link safety.
- Applies local validation, shared error mapping, HTTP 200 error detection, retry rules with safe write handling, multipart uploads and per-request thread safety.
- Documents known API workarounds for teammates, collection updates and article listing/search.
