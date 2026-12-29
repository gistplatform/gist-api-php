# gist-api-php

The official PHP client for the [Gist API](https://developers.getgist.com/): contacts, conversations, companies, notes, deals and pipelines, events, tags, subscription types, segments, forms, campaigns, teams and teammates, help center articles, collections, help center contents and article redirects, tickets, ideas, boards, roadmap, private posts, insights, news, file uploads and ecommerce.

The Composer package is `gistplatform/gist-api` and the namespace is `Gist\Api`. The package requires PHP 8.1 or later and `ext-curl`, and has no runtime Composer dependencies.

## Installation

Install [gistplatform/gist-api](https://packagist.org/packages/gistplatform/gist-api) with Composer.

```sh
composer require gistplatform/gist-api
```

## Quick start

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Gist\Api\Client;

$token = getenv('GIST_API_KEY');
if ($token === false || $token === '') {
    throw new RuntimeException('Set GIST_API_KEY to a Gist API key or OAuth token.');
}
$client = new Client(accessToken: $token);

$contact = $client->contacts->create(email: 'ada@example.com', name: 'Ada Lovelace');
echo $contact['id'], "\n"; // => 42

foreach ($client->contacts->list(['per_page' => 50]) as $record) {
    echo $record['email'], "\n";
}
```

Resource methods return associative arrays with string keys: the API's JSON with its outer wrapper removed. List methods return a `Gist\Api\Page` (see [Pagination](#pagination)). Methods that take attributes accept an associative array, named arguments, or both; named arguments win on collision, and API fields pass straight through in their wire spelling. `(string) $client`, `var_dump($client)` and `print_r($client)` never include the access token.

### Attributes and arrays

- Attribute methods such as `contacts->create` and `conversations->update` accept one associative array, named arguments, or both: `$client->contacts->create(['email' => 'ada@example.com'], name: 'Ada')`. Named arguments override array entries with the same key.
- Top-level attribute keys are sent as strings in insertion order. Unrestricted attribute maps preserve unknown keys. Tag operations send only their documented top-level fields.
- Wire field names stay in their API spelling (`user_id`, `external_id`, `parent_collection_id`, `custom_properties`, `message_type`, and so on) when passed as named arguments. Fixed lookup and option parameters use camelCase (`findBy(userId: ...)`, `batchCreate(contacts: ...)`, `assets->upload(..., contentType: ...)`).
- PHP reserves parameter names for arguments. If a wire key matches an argument you already passed, put it in the attribute array, for example `$client->conversations->update(5, ['id' => 7])`. Campaign and tag IDs always come from the positional argument when supplied.
- Query parameters for list methods are passed as one associative array, for example `$client->contacts->list(['page' => 2, 'per_page' => 10])`. `null` query entries are omitted; `false` and `0` are kept.
- For attributes, contact batches and tag recipients, passing the wrong PHP type raises `TypeError`. Passing an array with the wrong shape, such as a list of values in place of an attribute map, raises `InvalidArgumentException` before the request.
- Arrays encode as JSON lists and associative arrays as JSON objects. Empty arrays in maps expected to be JSON objects (`custom_properties`, conversation `from`, form `fields`, event `properties`, translation maps and similar) are encoded as `{}`; explicit `null` values in request bodies are preserved.
- The SDK never mutates the arrays or nested values you pass; merges, forced fields and copies operate on copies. The SDK validates argument shapes and identifiers locally. The API validates resource-specific fields.

## Configuration

`Gist\Api\Client` takes the following arguments (named or positional):

| Option | Default | Description |
| --- | --- | --- |
| `accessToken` | required | API key or OAuth access token. Raw tokens and `"Bearer <token>"` are both accepted; the client always sends `Authorization: Bearer <token>`. |
| `baseUrl` | `'https://api.getgist.com'` | API base URL. Trailing slashes are stripped and a path prefix is preserved. Credentials, query strings, fragments and non-HTTP(S) URLs are rejected. |
| `openTimeout` | `5` | Connection open timeout in seconds; must be a positive finite number. |
| `readTimeout` | `30` | Response read timeout in seconds; must be a positive finite number. |
| `maxRetries` | `2` | Extra attempts for retryable failures. Set to `0` to disable retries; accepts only nonnegative integers. |

```php
<?php

use Gist\Api\Client;

$client = new Client(
    accessToken: 'your-token',
    baseUrl: 'https://api.getgist.com',
    openTimeout: 5,
    readTimeout: 30,
    maxRetries: 2,
);
```

Invalid options (blank or malformed token, non-HTTP base URL or one with credentials, query or fragment, non-positive timeouts, negative `maxRetries`, or wrong types) raise `InvalidArgumentException` or `TypeError` before any I/O. The normalized URL is available as `$client->baseUrl`; the token has no public reader. Redirects are not followed: a 3xx response raises an `ApiError` with the actual status.

## Authentication

Use an API key from the Gist dashboard: [Settings → API key](https://app.getgist.com/projects/_/settings/api-key). `ideaIssues->statusEvent` requires OAuth from the linked provider application. Workspace API keys receive HTTP 403 for that operation.

OAuth access tokens work only on the resources an app's scopes cover; elsewhere the API returns `401` (`Gist\Api\AuthenticationError`).

| Resource | OAuth token |
| --- | --- |
| `contacts`: `list`, `find`, `findBy`, `create`, `delete`, `deleteBy`, `batchCreate` | Yes |
| `contacts`: `batchStatus`, `companies`, `addCompany`, `removeCompany` | No: API key only |
| `conversations` (including `search`) | Yes |
| `events->list` | Yes (`events->track` is API key only) |
| `tags` | Yes |
| `teams`, `teammates` | Yes |
| `ticketTypes`, `ticketStates`, `tickets` (`list`, `find`, `search`, `messages`) | Yes, with the `read_tickets` scope |
| `tickets->create`, `tickets->update`, `tickets->addNote`, `tickets->assign`, `tickets->changeStatus`, `tickets->link`, `tickets->unlink`, `tickets->share`, `tickets->delete`, `conversations->convertToTicket` | Yes, with the `write_tickets` scope; customer creation and conversion also require `write_conversations` |
| `ideas` (`list`, `find`) | Yes, with the `read_ideas` scope |
| `ideas->create`, `ideas->update` | Yes, with the `write_ideas` scope |
| `ideas->statusPreview`, `ideas->changeStatus` | Yes, with the `publish_feedback` scope; also requires portal availability with posts ready |
| `ideaIssues` (`list`, `search`) | Yes, with the `read_ideas` scope; read-only keys may list and search |
| `ideaIssues->create`, `ideaIssues->refresh`, `ideaIssues->unlink` | Yes, with the `write_ideas` scope; read-only keys get `403` |
| `ideaIssues->update` | Yes, with the `publish_feedback` scope; read-only keys get `403` |
| `ideaIssues->statusEvent` | Yes, provider OAuth only: an OAuth token issued to the linked external provider application's Gist OAuth grant with the `write_ideas` scope; workspace API keys and other OAuth applications get `403` |
| `insights` (`list`, `find`) | Yes, with the `read_insights` scope; read-only keys may read |
| `insights->create`, `insights->update` | Yes, with the `write_insights` scope; read-only keys get `403` |
| `insights->extract`, `insights->extraction` | No: full workspace API key only; read-only keys get `403` and OAuth tokens get `401` |
| `boards` (`list`, `find`) | Yes, with the `read_ideas` scope; read-only keys may read |
| `roadmap` (`list`, `find`) | Yes, with the `read_ideas` scope; read-only keys may read |
| `posts` (`list`, `find`, `create`, `update`, `preview`, `publish`, `unpublish`, `statusPreview`, `changeStatus`) | Yes, with the `publish_feedback` scope; read-only keys get `403`, even on GET |
| `newsItems->shippingPreview` | No: full workspace API key with publish access only; read-only keys get `403` and OAuth tokens get `401` |
| `client->tokenInfo()` | Yes, with any valid token |
| Everything else: `events->track`, subscription types, segments, forms, campaigns, companies, company properties, contact notes, company notes, pipelines, stages, deals, articles, collections, help center contents, article redirects, assets, news centers, news items, ecommerce | No: API key only |

Read-only API keys can call GET requests and the allowlisted search POSTs (`conversations->search`, `tickets->search` and `ideaIssues->search`), subject to endpoint access and workspace checks, except that `posts` GETs require `publish_feedback` or a full workspace key and `insights->extraction` requires a full workspace key, so read-only keys get `Gist\Api\PermissionError` (`403`) on both; other writes raise `Gist\Api\PermissionError` (`403`). The API rate limit is 100 requests per 10 seconds per workspace. Requests over the limit return `429` (`Gist\Api\RateLimitError`); the client retries them as described under [Retries](#retries). Tokens are normalized once (`Bearer ` prefix trimmed, surrounding whitespace removed) and sent in a single `Authorization` header; the client keeps credentials out of URLs and debug output.

On PHP 8.2+, the SDK marks credential parameters as sensitive in exception traces. On PHP 8.1, set `zend.exception_ignore_args=On` in php.ini to keep arguments out of traces. Avoid logging request headers or passing tokens to application helpers that record their arguments.

## Contacts

```php
<?php

// List contacts (accepts query params such as page, per_page, order, order_by)
$contacts = $client->contacts->list(['per_page' => 50, 'page' => 1]);
foreach ($contacts as $contact) {
    echo $contact['email'], "\n";
}

// Find by id, email or userId
$client->contacts->find(42);
$client->contacts->findBy(email: 'ada@example.com');
$client->contacts->findBy(userId: 'user-123');

// Create or update (upsert) by id, email or user_id.
// contacts->create is the only contact upsert; there is no update or createOrUpdate alias.
$client->contacts->create(email: 'ada@example.com', name: 'Ada Lovelace');
$client->contacts->create(id: 42, name: 'Ada Byron');
$client->contacts->create(user_id: 'user-123', email: 'ada@example.com');

// Delete by id, email or userId
// Deletes run in the background: find can still return the contact for a few seconds
$client->contacts->delete(42);
$client->contacts->deleteBy(email: 'ada@example.com');
$client->contacts->deleteBy(userId: 'user-123');

// Batch create and check the import status
$batch = $client->contacts->batchCreate(contacts: [
    ['email' => 'ada@example.com'],
    ['email' => 'grace@example.com'],
]);
$client->contacts->batchStatus($batch['batch_id']);
```

`contacts->create` matches an existing contact by `id`, then `user_id`, then `email`, updating it; otherwise it creates one. `findBy` and `deleteBy` take exactly one of `email:` or `userId:` and raise `InvalidArgumentException` otherwise; a missing, blank or dot `id` also raises `InvalidArgumentException`. `contacts->list` does not filter by `email` or `user_id` (the API treats those as a single-contact lookup); use `contacts->findBy`.

Companies a contact belongs to:

```php
<?php

// List the companies a contact belongs to
$client->contacts->companies(42);
// Add a company by id (or external_id:)
$client->contacts->addCompany(42, id: 7);
$client->contacts->addCompany(42, external_id: 'acme-1');
// Remove a company from a contact
$client->contacts->removeCompany(42, 7);
```

`contacts->batchCreate` requires a list with consecutive keys starting at zero. Use `array_values($contacts)` after filtering. The server rejects empty arrays or invalid elements. `batchStatus` returns the whole response body, including import `errors` when present.

## Conversations

```php
<?php

// List conversations (status, order, order_by, page, per_page,
// updated_since, created_since, starting_after)
$client->conversations->list(['status' => 'open', 'per_page' => 20, 'page' => 1]);
$client->conversations->list([
    'order' => 'asc',
    'order_by' => 'updated_at',
    'updated_since' => 1_700_000_000,
]);
$client->conversations->list(['starting_after' => 'opaque-cursor']);

// Find, create and delete
$id = 101;
$client->conversations->find($id);
$client->conversations->create(from: ['email' => 'ada@example.com'], body: 'Hello');
$client->conversations->delete($id);

// Close, snooze and reopen a conversation
$client->conversations->update($id, state: 'closed', teammate_id: 9);
$client->conversations->update($id, state: 'snoozed', snooze_until: 1_800_000_000, teammate_id: 9);
$client->conversations->update($id, state: 'open', teammate_id: 9);

// Messages and replies (message_type "reply" or "note")
$client->conversations->messages($id, ['per_page' => 50]);
$client->conversations->messages($id, ['with_notes' => true]); // include notes
$client->conversations->reply(
    $id,
    message_type: 'reply',
    from: ['type' => 'teammate', 'teammate_id' => 9],
    body: 'Hi Ada!',
);
$client->conversations->reply(
    $id,
    message_type: 'note',
    from: ['type' => 'teammate', 'teammate_id' => 9],
    body: 'Follow up next week',
);

// Assignment and priority
$client->conversations->assign($id, teammate_id: 9, assignee_id: 9, assignee_type: 'teammate');
$client->conversations->unassign($id, teammate_id: 9); // sends assignee_id: null
$client->conversations->prioritize($id, teammate_id: 9, priority: 'priority');

// Conversation counts
$client->conversations->counts();
$client->conversations->teamCounts();
$client->conversations->teammateCounts();

// Tag and untag a message
$client->conversations->tag($id, message_id: 500, tags: 'vip, trial');
// Conversation tags are separate from contact tags: take tag_id from the
// conversation's "tags", not from tags->list()
$client->conversations->untag($id, message_id: 500, tag_id: 12);
```

`conversations->assign`/`unassign`/`prioritize` require an actor (`teammate_id`, `email` or bot `type`/`from`). `unassign` always sends `assignee_id: null`, overriding any caller value. `conversations->untag` is a DELETE request with a JSON body (`tag_id`, optional `message_id`).

### Search

```php
<?php

// Search conversations; list options (page, per_page, order, order_by, status,
// updated_since, created_since, starting_after) go in the query
$results = $client->conversations->search(
    [['criteria' => [['key' => 'state', 'operator' => '=', 'value' => 'open']]]],
    ['per_page' => 50],
);

// nextPage and autoPagingIter work and re-send the same filter_query body
$results->nextPage();
foreach ($results->autoPagingIter() as $conversation) {
    echo $conversation['id'], "\n";
}
```

The first argument is `filter_query`; see the API reference for [`filter_query`](https://developers.getgist.com/api/#search-conversations). Search is a POST whose page links re-POST the exact original JSON body (never GET); an empty result returns an empty page.

## Events

```php
<?php

// List events; event_type: "all" includes built-in events
$client->events->list(['event_type' => 'all', 'per_page' => 50]);

// Track an event
$client->events->track(
    event_name: 'Clicked Signup Button',
    email: 'ada@example.com',
    properties: ['plan' => 'pro'],
);
```

`events->list` returns events with `id` and `name` only; without `event_type: 'all'` it lists custom events only. `events->track` accepts an identifier (`id`, `user_id` or `email`) and optional `properties` and `occurred_at`.

## Tags

```php
<?php

// List, create and rename tags
$client->tags->list(['per_page' => 50]);
$tag = $client->tags->create(name: 'VIP');
$client->tags->update($tag['id'], name: 'VIP customers');

// Tag contacts (creates the tag if needed); pass id: to use an existing tag
$client->tags->tagContacts(name: 'VIP', contacts: [['email' => 'ada@example.com']]);
$client->tags->tagContacts(id: 727, name: 'VIP', contacts: [['id' => 42], ['user_id' => 'user-123']]);

// Remove a tag from contacts
$client->tags->untagContacts(name: 'VIP', contacts: [['email' => 'ada@example.com']]);
$client->tags->untagContacts(id: 727, name: 'VIP', contacts: [['id' => 42]]);

// Delete a tag
$client->tags->delete($tag['id']);
```

`tagContacts` and `untagContacts` require a nonblank `name` and a non-empty `contacts` array of contact-id maps; an omitted or `null` `id` is left out of the body. `untagContacts` adds `untag: true` to a copy of each contact, overriding any caller value and leaving the original arrays unchanged. `tags->create` sends only `name`; `tags->update` sends the positional `id` and `name`.

## Subscription types

```php
<?php

$client->subscriptionTypes->list();
$client->subscriptionTypes->find(43);

// Subscribe or unsubscribe a contact by email, user_id or contact_id
$client->subscriptionTypes->subscribe(43, email: 'ada@example.com');
$client->subscriptionTypes->subscribe(43, user_id: 'user-123');
$client->subscriptionTypes->subscribe(43, contact_id: 42);
$client->subscriptionTypes->unsubscribe(43, email: 'ada@example.com');
```

`subscribe` forces `subscribed_status: true` and `unsubscribe` forces `false`, overriding any caller value. Both return the whole response body (the contact payload) unchanged; they are API-key-only operations.

## Segments

```php
<?php

$client->segments->list(['page' => 1, 'per_page' => 20, 'include_count' => true]);
$client->segments->find(7, ['include_count' => true]);
```

## Forms

```php
<?php

$client->forms->list(['page' => 1, 'per_page' => 20]);
$client->forms->find(42161287);
$client->forms->submissions(42161287, [
    'page' => 1,
    'per_page' => 50,
    'subscription_state' => 'active',
]);
$client->forms->subscribe(
    42161287,
    fields: ['name' => 'Ada', 'email' => 'ada@example.com'],
);
```

`forms->find` looks up a form by query parameter (`GET /forms?form_id=...`); unknown or notification forms return `400 BadRequestError`. `forms->subscribe` returns the whole flat acknowledgement/redirect object (including `confirmation_pending`) unchanged; include `consent_to_process` when the form requires it. Form lists and submissions read pagination metadata from `page` (or `pages`).

## Campaigns

```php
<?php

$client->campaigns->list(['page' => 1, 'per_page' => 20]);
$client->campaigns->find(39);
$client->campaigns->subscribe(39, email: 'ada@example.com');
$client->campaigns->subscribe(39, user_id: 'user-123');
$client->campaigns->unsubscribe(3, email: 'jane@example.com');
```

`subscribe` and `unsubscribe` force `id` from the positional argument; `unsubscribe` also forces `unsubscribed: true`. Both return the whole response body (the server wraps it in `{"campaign": {...}}`) unchanged.

## Teams

```php
<?php

$client->teams->list();
$client->teams->find(814865);
```

## Teammates

```php
<?php

$client->teammates->list();
$client->teammates->find(9539);
$client->teammates->findBy(email: 'agent@example.com');
```

When no active teammate matches, `find` and `findBy` currently raise `Gist\Api\ServerError` (the API answers `500` instead of `404`) until the API is fixed.

## Companies

```php
<?php

// List companies (external_id and domain aren't filters: use findBy)
$client->companies->list(['page' => 1, 'per_page' => 20]);

// Find by id, externalId or domain
$client->companies->find(7);
$client->companies->findBy(externalId: 'acme-1');
$client->companies->findBy(domain: 'acme.com');

// Create or update: matches an existing company by external_id, then domain
$client->companies->create(external_id: 'acme-1', name: 'Acme', domain: 'acme.com');

// Update and delete
$client->companies->update(7, name: 'Acme Inc');
$client->companies->delete(7);

// List a company's contacts
$client->companies->contacts(7);

// Company properties (custom fields)
$client->companyProperties->list();
$client->companyProperties->create(
    name: 'Monthly Spend',
    data_type: 'number',
    description: 'MRR in USD',
);
```

`companies->list` rejects `external_id` and `domain` locally with an error pointing to `companies->findBy`; `findBy` requires exactly one nonblank `externalId` or `domain`. `companies->contacts` returns a page of contacts. Company properties are not paginated.

## Notes

```php
<?php

// Notes on a contact
$client->contactNotes->list(42, ['page' => 1]);

// Create a note; author_id is a teammate id
$client->contactNotes->create(42, content: 'Called about renewal', author_id: 9);

// Find, update and delete a note
$client->contactNotes->find(42, 5);
$client->contactNotes->update(42, 5, content: 'Updated note');
$client->contactNotes->delete(42, 5);
```

`$client->companyNotes` takes a company id the same way:

```php
<?php

$client->companyNotes->list(7);
$client->companyNotes->create(7, content: 'Renewal discussed', author_id: 9);
$client->companyNotes->find(7, 5);
$client->companyNotes->update(7, 5, content: 'Renewal confirmed');
$client->companyNotes->delete(7, 5);
```

`contactNotes` and `companyNotes` are separate resource instances of the same note class bound to contacts and companies respectively. Both accept optional query params arrays in `list` (for example `['page' => 1, 'order' => 'asc']`) and use `content` as the note text field.

## Pipelines and stages

```php
<?php

// Pipelines
$client->pipelines->list();
$client->pipelines->find(3);
$client->pipelines->create(
    name: 'Sales',
    stages: [
        ['name' => 'Lead', 'probability' => 10],
        ['name' => 'Won', 'probability' => 100],
    ],
);
$client->pipelines->update(3, name: 'Sales');
// Deleting a pipeline that still has deals raises Gist\Api\ApiError with status 409
$client->pipelines->delete(3);

// Stages belong to a pipeline
$client->stages->list(3);
$client->stages->find(3, 11);
$client->stages->create(3, name: 'Demo', probability: 50);
$client->stages->update(3, 11, name: 'Demo booked');
$client->stages->delete(3, 11);
```

Creating a pipeline without `stages` uses the server's default open stages plus closed won/lost stages. Only `name` and `is_default: true` are applied on pipeline update. Deleting a non-default pipeline that still has deals returns `409` as a plain `Gist\Api\ApiError`; default pipelines and stages with deals have server-enforced restrictions.

## Deals

```php
<?php

// List deals (external_id isn't a filter: use findBy)
$client->deals->list(['pipeline_id' => 3, 'status' => 'open']);

// Find by id or externalId
$client->deals->find(21);
$client->deals->findBy(externalId: 'crm-21');

// Create or update: matches an existing deal by external_id
$client->deals->create(
    external_id: 'crm-21',
    name: 'Acme renewal',
    stage_id: 11,
    amount: 4990,
);

// Update and delete
$client->deals->update(21, amount: 5000);
$client->deals->delete(21);
```

`deals->list` rejects `external_id` locally with an error pointing to `deals->findBy`. Creating a deal requires `name` and `stage_id` unless it matches an existing deal by `external_id`; `amount` defaults to `0` on create. `deals->update` replaces contact links when `contact_ids` is given and merges `custom_properties` (a `null` value deletes a key).

## Articles and collections

```php
<?php

// Ids are the slug_id from the API responses
$client->articles->list(['status' => 'published']);
$client->articles->find('how-to-reset');
$client->articles->search(['search_text' => 'refund']);
$client->articles->settings();

// Create, update and delete articles; parent_id is the collection's slug_id
$client->articles->create(
    parent_id: 'getting-started',
    translations: [
        'en' => [
            'title' => 'Refunds',
            'description' => 'How refunds work',
            'html_text' => '<p>...</p>',
            'status' => 'draft',
            'author_id' => 9,
        ],
    ],
);
$client->articles->update(
    'how-to-reset',
    translations: [
        'en' => [
            'title' => 'Refund policy',
            'html_text' => '<p>...</p>',
            'status' => 'published',
            'author_id' => 9,
        ],
    ],
);
$client->articles->delete('how-to-reset'); // removes every translation; => ['message' => ...]

// Collections
$client->collections->list();
$client->collections->find('getting-started');
$client->collections->create(
    translations: ['en' => ['name' => 'Billing']],
    parent_collection_id: 'getting-started',
);
// collections->update currently returns 500 from the API (fixed server-side separately)
$client->collections->update('getting-started', translations: ['en' => ['name' => 'Getting started']]);
$client->collections->delete('getting-started'); // => ['message' => ...]

// Collection and Help Center home contents (reads take language, page and per_page)
$contents = $client->collections->contents('42', ['language' => 'en', 'page' => 1, 'per_page' => 50]);
$home = $client->helpCenter->contents(['language' => 'en']);

// Updates accept exactly one of order, move or remove; position only with move
$client->collections->updateContents('42', move: ['article_7', ['type' => 'collection', 'id' => 8]], position: 1);
$client->collections->updateContents('42', order: ['article_7', 'collection_8']);
$client->collections->updateContents('42', remove: ['collection_8']);
$client->helpCenter->updateContents(order: ['collection_42', 'collection_57']);
$client->helpCenter->updateContents(remove: ['collection_57']);
```

Contents reads return a `Page` of `items` with `page` metadata. Updates accept exactly one of `order`, `move` or `remove`; `position` is allowed only with `move`, `order` must list every slot, `move`/`remove` take 1–100 unique entries, and home or `remove` accepts collections only. Entries are `article_N`/`collection_N` strings or objects with `type` (`article` or `collection`) and `id`, and are sent unchanged. Updates return `['success' => true]` or raise `Gist\Api\UnprocessableEntityError` for invalid combinations. These contents endpoints require a workspace API key; read-only keys can read but cannot update.

Until the API is fixed:

- The page links of `articles->search` drop `search_text`, so `nextPage()` returns unfiltered results. Pass `'page'` yourself on each `search` call with the original `'search_text'`.

## Article redirects

```php
<?php

// List redirects (filters: locale, q, page, per_page up to 100)
$redirects = $client->articleRedirects->list([
    'locale' => 'en',
    'q' => 'old',
    'page' => 1,
    'per_page' => 25,
]);
foreach ($redirects as $redirect) {
    echo $redirect['from_url'], "\n";
}

// Find, create, update and delete
$client->articleRedirects->find(8);
$client->articleRedirects->create(
    from_url: '/article/42-old.md?ref=email',
    locale: 'en',
    target_type: 'article',
    target_id: 71,
    anchor: '#tags',
);
// PATCH replaces the destination; omitting anchor clears it
$client->articleRedirects->update(8, target_type: 'collection', target_id: 99);
$client->articleRedirects->delete(8); // => ['id' => 8, 'deleted' => true]
```

These endpoints require a workspace API key; OAuth tokens are rejected. Read-only keys can list and find redirects but cannot create, update or delete them. `update` accepts only destination fields (`target_type`, `target_id`, `anchor`), and `delete` returns the whole `['id' => ..., 'deleted' => true]` body rather than a wrapped redirect.

## Tickets

```php
<?php

// Ticket definitions (single page; archived: true selects archived types)
$client->ticketTypes->list();
$client->ticketTypes->list(['archived' => true]);
$client->ticketTypes->find(7);
$client->ticketTypes->find(7, ['archived' => true]);
$client->ticketStates->list(); // includes archived states

// List and find tickets (kind: customer or internal)
$tickets = $client->tickets->list([
    'kind' => 'internal',
    'page' => 1,
    'per_page' => 50,
    'order_by' => 'updated_at',
    'order' => 'desc',
]);
foreach ($tickets as $ticket) {
    echo $ticket['title'], "\n";
}
$client->tickets->find(7);

// Search tickets with nested filter_query criteria; paging and time filters go in the query
$results = $client->tickets->search(
    [['criteria' => [['key' => 'kind', 'operator' => '=', 'value' => 'internal']]]],
    ['per_page' => 50, 'updated_since' => 1_735_000_100],
);
// nextPage() and autoPagingIter() re-POST the same original filter_query body
$results->nextPage();
foreach ($results->autoPagingIter() as $ticket) {
    echo $ticket['title'], "\n";
}

// Follow an opaque cursor (including ascending updated_at cursors with a .bound suffix)
$first = $client->tickets->list([
    'kind' => 'internal',
    'order_by' => 'updated_at',
    'order' => 'asc',
    'per_page' => 50,
]);
$next = $first->nextPage(); // follows pages.next, or returns null on the final page
// Or pass pages.starting_after to the next list call
$client->tickets->list([
    'kind' => 'internal',
    'order_by' => 'updated_at',
    'order' => 'asc',
    'per_page' => 50,
    'starting_after' => $first->pages['starting_after'],
]);

// Create a customer ticket with its first message and actor
$customerTicket = $client->tickets->create(
    ticket_type_id: 9,
    title: 'Refund',
    description: 'Charged twice',
    fields: ['14' => 'Size', '15' => true],
    skip_notifications: false,
    contact: ['email' => 'ada@example.com'],
    message: ['body' => 'I was charged twice', 'from' => ['type' => 'contact']],
    teammate_id: 5,
);

// Create an internal ticket; omit team_assigned_id to inherit the type default,
// or pass team_assigned_id: null explicitly to keep no team
$internalTicket = $client->tickets->create(
    ticket_type_id: 10,
    title: 'Stock',
    contact: ['id' => 42],
    conversation_id: 77,
    teammate_assigned_id: 5,
    from: ['type' => 'bot'],
);
$explicitNullTeam = $client->tickets->create(
    ticket_type_id: 10,
    title: 'Stock',
    contact: ['id' => 42],
    team_assigned_id: null,
    from: ['type' => 'bot'],
);

// Convert a conversation into a customer ticket; a duplicate returns a 409 ApiError with the existing ticket
$converted = $client->conversations->convertToTicket(
    42,
    ticket_type_id: 9,
    title: 'Charged twice',
    skip_notifications: false,
    teammate_id: 5,
);

// Patch ticket attributes; explicit null clears description/company, false skip_notifications is preserved
$updated = $client->tickets->update(
    7,
    title: 'Recount',
    description: null,
    company_id: 12,
    fields: ['14' => 'Billing', '15' => null, '16' => 3, '17' => false],
    skip_notifications: false,
    from: ['type' => 'teammate', 'teammate_id' => 5],
);

// Read private notes on an internal ticket with numbered-page or cursor filters
$notes = $client->tickets->messages(7, [
    'per_page' => 50,
    'order_by' => 'created_at',
    'order' => 'desc',
]);
foreach ($notes as $note) {
    echo $note['body'], "\n";
}

// Add a private note; message_type defaults to note and public replies are rejected
$note = $client->tickets->addNote(7, teammate_id: 5, body: 'Stock checked', message_type: 'note');
$botNote = $client->tickets->addNote(7, from: ['type' => 'bot'], body: 'Automated note');

// Assign a teammate or team, or clear the assignment with explicit null
$assigned = $client->tickets->assign(7, assignee_id: 5, from: ['type' => 'bot']);
$teamAssigned = $client->tickets->assign(7, assignee_id: 9, assignee_type: 'team');
$unassigned = $client->tickets->assign(7, assignee_id: null);

// Close or snooze an internal ticket; snooze_until is Unix seconds
$closed = $client->tickets->changeStatus(7, state: 'closed', from: ['type' => 'bot']);
$snoozed = $client->tickets->changeStatus(
    7,
    state: 'snoozed',
    snooze_until: time() + 3600,
    email: 'ada@example.com',
);

// Link or unlink an inbox conversation (conversation_id goes in the JSON body;
// unlink never sends it in the query string)
$linked = $client->tickets->link(7, conversation_id: 42, from: ['type' => 'bot']);
$unlinked = $client->tickets->unlink(7, conversation_id: 42, teammate_id: 5);

// Share a pre-linked internal ticket; sharing is permanent, so use a distinct
// ticket rather than one just unlinked (actor optional)
$shared = $client->tickets->share(8);
$sharedByEmail = $client->tickets->share(9, email: 'ada@example.com'); // alternative actor form

// Delete an internal ticket and return the deleted ticket (actor optional)
$deleted = $client->tickets->delete(10);
$deletedByBot = $client->tickets->delete(11, from: ['type' => 'bot']); // alternative actor form
```

`ticketTypes->list`, `ticketTypes->find`, `ticketStates->list`, `tickets->list`, `tickets->search`, `tickets->find` and `tickets->messages` require the `read_tickets` OAuth scope or a workspace API key; read-only keys are allowed because the API allowlists `POST /tickets/search` and GET notes. `tickets->create`, `tickets->update`, `tickets->addNote`, `tickets->assign`, `tickets->changeStatus`, `tickets->link`, `tickets->unlink`, `tickets->share`, `tickets->delete` and `conversations->convertToTicket` require `write_tickets` or a full workspace API key; customer creation and conversion also require `write_conversations` for OAuth tokens, and read-only keys get `403`. `tickets->create` and `convertToTicket` POST JSON with HTTP `201`, `tickets->update` PATCHes JSON with `200`, and all three unwrap the `ticket` envelope while preserving unknown ticket fields. `tickets->create` accepts a customer shape with `contact` and `message`, or an internal shape with `conversation_id`, `team_assigned_id` and `teammate_assigned_id`; omitting `team_assigned_id` inherits the type default while explicit `null` keeps no team. `convertToTicket` validates the conversation ID locally, puts it in the path, accepts `ticket_type_id` plus shared fields and actor, and never replays a lost conversion; a duplicate raises plain `Gist\Api\ApiError` with status `409` and the existing ticket under `ticket` in `$error->body` without a third request. `tickets->update` preserves `false` `skip_notifications`, explicit `null` and nested custom `fields`; the client sends attributes unchanged without new business validation, and writes are never retried after an uncertain delivery (read timeout, reset or 5xx). `ticketTypes` and `ticketStates` are single-page lists with no pagination metadata. `tickets->list` and `tickets->search` return a `Gist\Api\Page`; an empty result comes back as `{"tickets":{}}` and an empty page. `tickets->search` sends the `filter_query` array as JSON (always including `[]` when omitted) and puts paging plus `created_since`/`updated_since` Unix-second filters in the query; page links re-POST the original JSON body snapshot, never GET, and a repeated next link stops `autoPagingIter()`. `tickets->messages` returns a `Gist\Api\Page` of private notes on an internal ticket (newest first by default) with the same paging, sort/order and opaque cursor options, preserving ascending `updated_at` `.bound` cursor suffixes; an empty result returns `{"messages":[],"pages":{}}`. `per_page` defaults to 50 and is capped at 150; `sort` or `order_by` accepts `updated_at` or `created_at` and `order` accepts `asc` or `desc`. Cursor pages return `pages['starting_after']` and `pages['next']`; `nextPage()` and `autoPagingIter()` follow `pages['next']` and preserve cursor suffixes and filters. `tickets->addNote` POSTs to `/tickets/{ticket_id}/messages` and unwraps the `message` envelope, preserving the actor (`teammate_id`, `email` or `from` bot/teammate) and `body`; the client sends attributes unchanged, so a public `message_type: 'reply'` surfaces the server's `422` `internal_ticket_notes_only` error without starting a conversation call. `tickets->assign` PATCHes `/tickets/{ticket_id}/assign` and unwraps the updated `ticket`; `assignee_type: 'team'` assigns a team and an explicit `assignee_id: null` clears teammate and team assignment. `tickets->changeStatus` PATCHes `/tickets/{ticket_id}/status`, unwraps the updated `ticket`, preserves `snoozed_until` timestamps and surfaces the customer-ticket `422` `use_conversation` refusal without attempting a conversation call. All three private writes validate `ticket_id` locally before I/O, send JSON with `Content-Type: application/json` and are never retried after an uncertain delivery. `tickets->link`, `tickets->unlink`, `tickets->share` and `tickets->delete` also act on internal tickets only and accept optional actor fields (`teammate_id`, `email` or `from`). `tickets->link` sends `conversation_id` in the POST body and surfaces server refusals such as `other_contact`, `already_linked` and `shared`; `tickets->unlink` sends `conversation_id` in the DELETE JSON body (never the query string; a missing or non-JSON value returns `400` `invalid_parameters`) and surfaces the server's `422` `shared` refusal (`A shared ticket cannot be unlinked or moved.`). `tickets->share` sends an empty JSON object when attrs are omitted and surfaces refusals such as `already_shared`; `tickets->delete` omits the body and `Content-Type` when attrs are omitted and returns the deleted ticket from its `200` `ticket` envelope. All four validate their ticket ID locally before I/O and send a JSON body with `Content-Type: application/json` only when a body is present; like the private writes they are never retried after an uncertain delivery (read timeout, reset or 5xx). When tickets are unavailable or missing for the workspace, these reads and writes return `404` (`Gist\Api\NotFoundError`).

## Ideas

```php
<?php

// List ideas with q and status filters; page links retain the filters
$ideas = $client->ideas->list([
    'q' => 'export report',
    'status' => 'open',
    'page' => 1,
    'per_page' => 20,
]);
foreach ($ideas as $idea) {
    echo $idea['title'], "\n";
}
$ideas->nextPage();

// Find by idea ID (42), never the linked post ID (7)
$idea = $client->ideas->find(42);

// Create with flat attributes; description is optional
$created = $client->ideas->create(
    title: 'Export reports as CSV',
    description: 'Download the filtered report.',
);

// Update with flat attributes; explicit null description clears it,
// while omitting description preserves the existing value
$updated = $client->ideas->update(
    42,
    title: 'Export filtered reports as CSV',
    description: null,
);
$renamed = $client->ideas->update(42, ['title' => 'Export filtered reports as CSV']);

// Show the proposal without displaying the review token.
$preview = $client->ideas->statusPreview(42, status: 'in_progress', update_both: false);
print_r(array_diff_key($preview, ['review' => true]));
echo "Apply this status change? [y/N] ";
if (strtolower(trim((string) fgets(STDIN))) === 'y') {
    $changed = $client->ideas->changeStatus(
        42,
        status: 'in_progress',
        update_both: false,
        review: $preview['review'],
    );
}
```

`ideas->list` and `ideas->find` require OAuth scope `read_ideas` or a workspace API key (read-only keys may read). `ideas->create` and `ideas->update` require `write_ideas` or a full workspace API key; `ideas->statusPreview` and `ideas->changeStatus` require `publish_feedback` or a full workspace API key plus portal availability with posts ready. `ideas->list` returns a `Gist\Api\Page` with `pages`; `q` and `status` filters are retained across `nextPage()` and `autoPagingIter()`, and a blank page (an empty `ideas` array with `{}` pages) ends iteration. `ideas->find` validates the idea ID locally and unwraps the `idea` envelope; idea IDs are separate from linked post IDs. `ideas->create` and `ideas->update` send flat JSON attributes (`title` and/or `description`) unchanged; explicit `description: null` clears it, omission preserves it, and writes are never retried after an uncertain delivery, read timeout, reset or 5xx. `ideas->statusPreview` returns the unwrapped `preview` object with `review`, makes one request and writes nothing; an explicit `update_both: false` is preserved and no `version` or post ID is injected. `ideas->changeStatus` repeats `status` and optional `update_both` with the caller-supplied `review` and unwraps the updated `idea`; a stale review returns a `409` `Gist\Api\ApiError` (`not_valid`, field `post`) without refreshing the preview or resubmitting. Missing, hidden, foreign or unavailable ideas return `404` (`Gist\Api\NotFoundError`); read-only keys get `403` on writes and status changes.

## Idea issues

```php
<?php

// List every linked issue for idea 42 and the complete response body (no page wrapper)
$issues = $client->ideaIssues->list(42);
foreach ($issues['issues'] as $issue) {
    echo $issue['provider'], ' ', $issue['identifier'], "\n";
}
$providers = $issues['providers'] ?? [];
$githubDestination = $issues['github_destination'] ?? null;

// Search one enabled external provider; read-only API keys are allowed
$matches = $client->ideaIssues->search(42, provider: 'app-27', query: 'Export report');

// Link an existing Linear issue (provider defaults to linear)
$linearLinked = $client->ideaIssues->create(42, identifier: 'ENG-7');

// Alternative: create a Linear issue. Pass confirm: true and request_id only
// with the caller's explicit approval; the SDK never generates or infers either.
$linearCreated = $client->ideaIssues->create(
    42,
    title: 'Export reports',
    request_id: 'create-1', // caller-owned idempotency key
    confirm: true, // caller explicitly approved creating a new issue
    destination: 'linear-destination-v1', // current Linear destination digest
    projects_developer_app_id: 9,
);

// Alternative: link a GitHub issue, then create one from the returned destination
$githubLinked = $client->ideaIssues->create(
    42,
    provider: 'github',
    identifier: '#8',
    github_revision: 'gh-r1',
);
if ($githubDestination !== null) {
    $githubCreated = $client->ideaIssues->create(
        42,
        provider: 'github',
        title: 'Export reports',
        request_id: 'gh-1',
        confirm: true,
        repository: $githubDestination['repository'],
        repository_id: $githubDestination['repository_id'],
        visibility: $githubDestination['visibility'],
    );
}

// Alternative: link or create a Jira issue; confirm and revision are required
$jiraLinked = $client->ideaIssues->create(
    42,
    provider: 'jira',
    identifier: 'ENG-7',
    jira_revision: 'jira-r1',
    confirm: true,
);
$jiraCreated = $client->ideaIssues->create(
    42,
    provider: 'jira',
    title: 'Export reports',
    request_id: 'jira-1',
    confirm: true,
    jira_revision: 'jira-r1',
    fields: ['priority' => '3', 'customfield_1' => 2.5],
);

// Alternative: link or create an issue on an external app-N provider
$externalLinked = $client->ideaIssues->create(
    42,
    provider: 'app-27',
    provider_revision: 'r1',
    identifier: 'stable-id',
    confirm: true,
);
$externalCreated = $client->ideaIssues->create(
    42,
    provider: 'app-27',
    provider_revision: 'r1',
    title: 'Export reports',
    request_id: 'app-1',
    confirm: true,
);

// Disable sync on a linked issue with explicit confirmation
$updated = $client->ideaIssues->update(42, 7, sync: false, confirm: true);

// Re-read the provider; refresh takes no attributes and sends no body
$refreshed = $client->ideaIssues->refresh(42, 7);

// Unlink issue 7; confirmation goes in the DELETE JSON body
$unlinked = $client->ideaIssues->unlink(42, 7, confirm: true);

// Link 8 belongs to the external provider. Use its application's OAuth grant.
// Supply a unique UUID for each delivery and reuse the payload on retries.
$providerClient = new Client(accessToken: $providerOAuthToken);
$payload = [
    'delivery_id' => $deliveryUuid,
    'timestamp' => time(), // Send within 300 seconds.
    'external_id' => 'ext-7',
    'state_type' => 'completed',
];
$event = $providerClient->ideaIssues->statusEvent(42, 8, $payload);
echo $event['accepted'] ? 'accepted' : 'not accepted', "\n";
```

`ideaIssues->list` and `ideaIssues->search` require OAuth scope `read_ideas` or a workspace API key; read-only keys may list and search. `ideaIssues->create`, `ideaIssues->refresh` and `ideaIssues->unlink` require `write_ideas` or a full workspace API key, while `ideaIssues->update` requires `publish_feedback` or a full workspace API key; read-only keys get `403`. `ideaIssues->statusEvent` requires provider OAuth: a separate OAuth client authorized with the linked external provider application's Gist OAuth grant and `write_ideas`; workspace API keys and other OAuth applications get `403`. Refresh, status event and unlink also require `publish_feedback` when the link controls sync. All seven validate `idea_id` then `issue_id` locally, send no query parameters, and return the complete JSON object unchanged after checking the `issues` marker (`accepted` for `statusEvent`), preserving `providers`, `github_destination`, `jira_destination` and unknown top-level keys. `ideaIssues->list` returns a plain associative array, not a `Gist\Api\Page`, with no paging or `nextPage()`. `ideaIssues->search` sends the exact JSON attributes (`provider` as an external `app-N` and `query`) in one POST with no paging or link following. `ideaIssues->create` links an existing issue or creates a new one in one POST and returns the updated list result; the SDK sends attributes unchanged without new business validation, never generates `request_id`, never infers `confirm`, and never retries after an uncertain delivery (read timeout, reset or 5xx). Callers must pass explicit confirmation for Jira and external links and every creation, caller-owned `request_id` values, current revisions, destination selectors, GitHub destination fields and Jira scalar `fields`. `ideaIssues->update` sends one `PATCH` with the caller's exact attributes (`sync` and explicit `confirm`); the SDK never toggles sync or infers confirmation and does not validate sync, confirm, event UUIDs, timestamps or state types locally. `ideaIssues->refresh` sends a bodyless `POST` with no attributes, body or `Content-Type`, and surfaces a provider `503` after one attempt. `ideaIssues->unlink` sends `DELETE` with a JSON body carrying the caller's exact attributes (`confirm: true`, or `{}` when omitted) and never moves confirmation into the query string. `ideaIssues->statusEvent` sends the caller's `delivery_id`, `timestamp`, `external_id` and `state_type` unchanged, never regenerates them, and returns the whole accepted object including duplicate deliveries. A stale revision, changed destination or connection, or reused `request_id` with a different payload raises plain `Gist\Api\ApiError` with status `409` (`not_valid`, field `issue`) without replaying the request. Missing or hidden ideas and providers return `404` (`Gist\Api\NotFoundError`, message `Couldn't find Idea_issue`); validation failures return `422` (`Gist\Api\UnprocessableEntityError`); provider failures return `503` (`Gist\Api\ServerError`); Jira creation also requires a destination with `create_enabled`. POST, PATCH and DELETE writes are never replayed after uncertain delivery, read timeout, reset or 5xx; `429` follows the shared retry rules with identical bodies.

## Boards

```php
<?php

// List boards with paging only (page, per_page); total_count stays on the wire
$page = $client->boards->list(['page' => 2, 'per_page' => 20]);
foreach ($page as $board) {
    echo $board['id'], ' ', $board['name'], "\n";
}
$next = $page->nextPage();

// Fetch one board and remove the board envelope
$board = $client->boards->find(3);
```

`boards->list` and `boards->find` require OAuth scope `read_ideas` or a workspace API key (read-only keys may read) and Feedback availability; missing or unavailable workspaces, boards or portals return `404` (`Gist\Api\NotFoundError`, message `Couldn't find Public_roadmap`). `boards->list` takes only paging (`page`, `per_page`; default page 1, per_page 50, max 60) and sends any other filter such as `board_id` or `q` unchanged for the server to reject with `422` (`Gist\Api\UnprocessableEntityError`, code `invalid_record`, message `Invalid Feedback parameters`). It returns a `Gist\Api\Page` with `boards` records and `pages`; `total_count` stays on the wire outside the page, callers page lazily through `nextPage()` and `autoPagingIter()` without prefetching, and next links resolve only against the configured `baseUrl` and stop when a link repeats. `boards->find` validates `id` locally before any request (`InvalidArgumentException`, `id is required` or `id is invalid`), percent-encodes the path segment once, sends no query or body, and unwraps the `board` envelope preserving every server field including unknown fields. Malformed paging or IDs return `422`; permission and scope denials return `403` (`Gist\Api\PermissionError`). All four operations are GETs and follow shared GET retry rules; no local business validation or draft fallback occurs.

## Roadmap

```php
<?php

// Filter live roadmap rows by board and status; paging is lazy
$page = $client->roadmap->list([
    'board_id' => 3,
    'status' => 'planned',
    'page' => 1,
    'per_page' => 20,
]);
foreach ($page as $post) {
    echo $post['id'], ' ', $post['title'], ' ', $post['status'], "\n";
}
$next = $page->nextPage();

// Fetch one live post by public post ID (not idea ID), removing the post envelope
$post = $client->roadmap->find(7);
```

`roadmap->list` and `roadmap->find` require OAuth scope `read_ideas` or a workspace API key (read-only keys may read) and Feedback availability; missing, hidden or out-of-window resources return `404` (`Gist\Api\NotFoundError`, message `Couldn't find Public_roadmap`). `roadmap->list` accepts optional `board_id` and `status` plus paging (`page`, `per_page`; default page 1, per_page 50, max 60) and returns a `Gist\Api\Page` with `roadmap` records and `pages`; `total_count` stays on the wire outside the page, filters are preserved across lazy `nextPage()` and `autoPagingIter()` links without prefetching, next links resolve only against the configured `baseUrl` and iteration stops on repeated links. Malformed `board_id`, invalid `status`, unknown filters and malformed paging are sent unchanged and rejected by the server with `422` (`Gist\Api\UnprocessableEntityError`, code `invalid_record`, message `Invalid Feedback parameters`); an unknown board returns an empty page. Live rows carry `id` (public post ID), `title`, `body_html`, `board_id`, `status`, `votes` and `published_at`. `roadmap->find` validates `post_id` locally before any request (`InvalidArgumentException`, `post_id is required` or `post_id is invalid`), percent-encodes the path segment once, sends GET with no query or body, and unwraps the `post` envelope preserving every server field including unknown fields; unpublished, draft, missing or out-of-window posts return `404` without any draft lookup or fallback to private post routes. Permission and scope denials return `403` (`Gist\Api\PermissionError`). All four operations are GETs and follow shared GET retry rules; no local business validation occurs.

## Posts

```php
<?php

// List private posts filtered by state and idea; total_count stays on the wire
$page = $client->posts->list(['state' => 'draft', 'idea_id' => 42, 'page' => 1, 'per_page' => 20]);
foreach ($page as $post) {
    echo $post['id'], ' ', $post['state'], ' ', $post['draft']['title'], "\n";
}
$next = $page->nextPage();

// Fetch one private post; both draft and live payloads are preserved
$post = $client->posts->find(7);

// Create a draft from an idea (only idea_id is sent; duplicate ideas return 409)
$draft = $client->posts->create(idea_id: 42);

// Replace the complete versioned draft; explicit null clears board_id or assignee_id
$updated = $client->posts->update(
    7,
    title: 'Export filtered reports',
    body_html: '<p>Download the selected rows.</p>',
    board_id: null,
    assignee_id: null,
    version: $post['version'],
);

// Preview version 2 and inspect the proposed publication without displaying the review token
$publishPreview = $client->posts->preview(7, version: 2, status: 'planned');
print_r(array_diff_key($publishPreview, ['review' => true]));
echo "Publish this version? [y/N] ";
if (strtolower(trim((string) fgets(STDIN))) === 'y') {
    $published = $client->posts->publish(
        7,
        version: 2,
        status: 'planned',
        review: $publishPreview['review'],
    );
}

// Unpublish a different post by its version only, after its own explicit approval
echo "Unpublish post 9 at version 6? [y/N] ";
if (strtolower(trim((string) fgets(STDIN))) === 'y') {
    $unpublished = $client->posts->unpublish(9, version: 6);
}

// Preview a status change with explicit update_both false; inspect before approving
$statusPreview = $client->posts->statusPreview(
    8,
    version: 4,
    status: 'planned',
    update_both: false,
);
print_r(array_diff_key($statusPreview, ['review' => true]));
echo "Change this status? [y/N] ";
if (strtolower(trim((string) fgets(STDIN))) === 'y') {
    $changed = $client->posts->changeStatus(
        8,
        version: 4,
        status: 'planned',
        update_both: false,
        review: $statusPreview['review'],
    );
}
```

`posts->list`, `posts->find`, `posts->create`, `posts->update`, `posts->preview`, `posts->publish`, `posts->unpublish`, `posts->statusPreview` and `posts->changeStatus` require OAuth scope `publish_feedback` or a full workspace API key; read-only keys get `403` even on `GET` (`Feedback access denied` from the controller, while blocked writes use `This API key is read only`), and OAuth tokens without `publish_feedback` get `403`. Every operation requires Feedback availability and a portal with posts ready; missing, hidden or unavailable posts, ideas and portals return `404` (`Gist\Api\NotFoundError`, message `Couldn't find Post`). `posts->list` takes optional `state` (`draft`, `published` or `unpublished`), `idea_id` and paging (`page`, `per_page`; default page 1, per_page 50, max 60) and returns a `Gist\Api\Page` with `posts` records and `pages`; `total_count` stays on the wire outside the page, filters are preserved across lazy `nextPage()` and `autoPagingIter()` links without prefetching, and next links resolve only against the configured `baseUrl` and stop on repeated links. Unknown filters, invalid `state` or `idea_id`, and malformed paging are sent unchanged and rejected by the server with `422` (`Gist\Api\UnprocessableEntityError`, code `invalid_record`, message `Invalid Feedback parameters`); an unknown positive `idea_id` returns an empty page. Every post keeps `id`, `idea_id`, `state`, integer `version`, `status`, separate `draft` and `live` objects with `title`, `body_html`, `board_id` and `assignee_id` (`live` is null while unpublished), `votes` and any unknown fields. `posts->find` validates `id` locally before any request (`InvalidArgumentException`, `id is required` or `id is invalid`), percent-encodes the path segment once, sends GET with no query or body, and unwraps the `post` envelope. `posts->create` sends one POST with the caller's flat attributes and no query; the server creates a draft from `idea_id`, and a duplicate current post returns plain `Gist\Api\ApiError` with status `409` (`not_valid`, field `post`, message `Feedback changed or already exists`) without updating the existing post. `posts->update` sends one PATCH with the caller's full draft (`title`, `body_html`, `board_id`, `assignee_id`, integer `version`) and no query, preserving explicit JSON `null` for `board_id` and `assignee_id`; a stale or mismatched version returns `409` (`not_valid`) without previewing or publishing, and missing or extra keys, invalid fields and query parameters are server validation errors (`422`). `posts->preview` sends exact integer `version` and `status` attributes and returns the unwrapped `preview` object with its `review`, warning fields and draft snapshot without writing. `posts->publish` sends exact `version`, `status` and the caller-supplied `review` from the matching approved preview; a stale or mismatched review or version raises plain `Gist\Api\ApiError` with status `409` (`not_valid`, field `post`, message `Feedback changed or already exists`) without writing or refreshing the preview, and success returns the published `post` envelope with `live` copied from the reviewed draft and the incremented `version`. `posts->unpublish` is an independent action that sends only integer `version` and returns the `post` envelope with `state` `unpublished`; a stale version or a post that is not published returns `409`. `posts->statusPreview` requires `version` and `status` plus optional strict boolean `update_both` (explicit `false` is preserved in the JSON body and never omitted or defaulted; `true` requires a live post with sync disabled), writes nothing, and unwraps the `preview` envelope with `topic_id`, `idea`, `next_idea`, `post`, `next_post`, `state`, `live_title`, `can_update_both`, `notification`, `review`, `stops_release` and `shared_release`. `posts->changeStatus` sends the same `version`, `status` and `update_both` with the explicit `review` from the matching status preview; a stale or mismatched review or version and an `update_both` conflict return `409` without refreshing the preview or writing, and success returns the updated `post` envelope. The client adds no local business validation and never infers approval, review, status, `update_both` or version, never chains preview to publish or status preview to change status, and percent-encodes path segments once. Neither write strips unknown keys or mutates your arrays. `posts->list` and `posts->find` follow shared GET retry rules; `posts->create`, `posts->update`, `posts->preview`, `posts->publish`, `posts->unpublish`, `posts->statusPreview` and `posts->changeStatus` retry `429` and pre-connection failures only and are never retried after an uncertain delivery, read timeout, reset or `5xx`.

## Insights

```php
<?php

// List insights with filters and paging; total_count stays on the response wire
$page = $client->insights->list([
    'q' => 'Export report',
    'origin' => 'external',
    'source_name' => 'Support call',
    'kind' => 'asked',
    'idea_id' => 7,
    'from' => '2026-01-01',
    'to' => '2026-02-01',
    'page' => 1,
    'per_page' => 20,
]);
foreach ($page as $insight) {
    echo $insight['id'], ' ', $insight['quote'], "\n";
}
$next = $page->nextPage();

// Fetch one insight and remove the insight envelope
$insight = $client->insights->find(42);

// Capture external evidence; request_id is caller-owned and sent verbatim
$external = $client->insights->create([
    'origin' => 'external',
    'kind' => 'asked',
    'quote' => 'Export all results',
    'said_at' => '2026-12-01T09:00:00Z',
    'source_name' => 'Requests',
    'source_url' => 'https://example.org/cases/12',
    'external_id' => 'case-12',
    'idea_id' => 7,
    'contact_id' => 9,
    'request_id' => 'case-12',
]);

// Or capture a Gist quote; quote_start 0 and quote_length are integer offsets
$native = $client->insights->create(
    origin: 'gist',
    conversation_id: 42,
    message_id: 7,
    quote: 'Export',
    quote_start: 0,
    quote_length: 6,
    kind: 'asked',
    idea_id: 7,
    request_id: 'gist-1',
);

// Explicit null clears the idea link and source URL; omission preserves fields
$cleared = $client->insights->update(42, [
    'idea_id' => null,
    'source_url' => null,
]);

// Submit a confirmed transcript; caller owns request_id and confirmation
$submitted = $client->insights->extract([
    'request_id' => 'interview-42',
    'confirm' => true,
    'messages' => [
        ['from' => 'teammate', 'text' => 'We export every Friday.'],
        ['from' => 'customer', 'text' => 'Need a calendar for me@example.org'],
        ['from' => 'assistant', 'text' => 'I can share a sample.'],
    ],
]);

// Retrieve explicitly later with the same full workspace key; never polls
$extraction = $client->insights->extraction('interview-42');
```

`insights->list` and `insights->find` require OAuth scope `read_insights` or a workspace API key (read-only keys may read). `insights->create` and `insights->update` require `write_insights` or a full workspace API key; read-only keys get `403`. `insights->list` returns a `Gist\Api\Page` with `pages`; `q`, `origin`, `source_name`, `kind`, `idea_id`, `from` and `to` (`YYYY-MM-DD` dates) plus `page` and `per_page` are retained across `nextPage()` and `autoPagingIter()`, and `total_count` stays on the wire outside the page. `insights->find`, `insights->create` and `insights->update` unwrap the `insight` envelope, preserving every server field including explicit nulls. `find` validates the ID locally. `create` and `update` send flat JSON attributes unchanged without new business validation: explicit `idea_id: null` and `source_url: null` clear links instead of being omitted, zero `quote_start` stays integer `0`, and Gist evidence uses `conversation_id`, `message_id`, `quote`, `quote_start` and `quote_length`. Caller-owned `request_id` is sent verbatim and omitted from the response; a reused key with a different payload returns plain `Gist\Api\ApiError` status `409` (`not_unique`, field `request_id`, message `Request already used`) without replaying. Disabled external capture, missing or hidden insights, and foreign targets return `404` (`Gist\Api\NotFoundError`); validation failures return `422` (`Gist\Api\UnprocessableEntityError`); permission and scope denials return `403` (`Gist\Api\PermissionError`). GET calls follow shared retry rules; writes are never retried after uncertain delivery, read timeout, reset or `5xx`, while `429` and pre-connection retries apply.

`insights->extract` and `insights->extraction` require a full workspace API key for the same workspace. Read-only keys get `403` (`Gist\Api\PermissionError`), OAuth tokens get `401` (`Gist\Api\AuthenticationError`), and another full key in the same workspace gets `404` (`Gist\Api\NotFoundError`, message `Couldn't find Insight_extraction`) for an existing request ID because results are stored under an opaque key derived from the credential and `request_id`. `insights->extract` sends the exact JSON attributes unchanged without business validation, never generates a `request_id`, never infers `confirm`, and never polls or fetches automatically: callers pass a string `request_id`, explicit `confirm: true` and ordered `messages` objects with `from` and `text` (`customer`, `teammate`, `assistant` or `bot`, at least one `customer`). It unwraps the `extraction` envelope in any state (including `queued`, `running`, `completed` and `failed`), preserving server fields. Repeating the same payload with the same key and `request_id` replays the server's existing extraction without resubmission, while changing messages for that `request_id` returns plain `Gist\Api\ApiError` status `409` (`not_unique`, field `request_id`, message `Request already used`). Stored extractions expire one hour after creation or their last state replacement; after expiry `insights->extraction` returns `404` (`Gist\Api\NotFoundError`, message `Couldn't find Insight_extraction`) and resubmitting `insights->extract` with the same `request_id` can queue new work. Missing/false confirmation, a missing ID or other validation failures surface `422` (`Gist\Api\UnprocessableEntityError`). `insights->extraction` validates `request_id` locally like an ID, percent-encodes the opaque value once as one path segment, sends GET without query or body, and unwraps the `extraction` envelope in any state without polling, resubmitting or calling `extract`. The same full key must be reused for retrieval. POST writes are never retried after uncertain delivery, read timeout, reset or `5xx`; `429` and pre-connection retries apply, while GET lookup follows shared GET retry rules. Error messages and client/resource debug output do not echo transcript text or credentials; avoid logging raw request attributes or headers.

## Assets

```php
<?php

// Upload a file by path; the result has url, content_type and size
$client->assets->upload('cover.png');

// Or pass an open stream and contentType
$file = fopen('cover.png', 'rb');
if ($file === false) {
    throw new RuntimeException('Unable to open cover.png');
}
try {
    $client->assets->upload($file, contentType: 'image/png');
} finally {
    fclose($file);
}
```

The API accepts JPEG, PNG, GIF and WebP files up to 5 MB. `assets->upload` accepts a path string, `SplFileInfo`, or readable stream, reads it once into memory, and sends a single sanitized `multipart/form-data` `file` part. The SDK closes paths it opens itself and never closes or rewinds a stream you pass. Optional `filename:` and `contentType:` override the defaults (basename of the path/stream path or `upload`, and `application/octet-stream`). Uploads are POSTs: a 503 or other server error is not retried; safe retries (429 or pre-connection failures) reuse the identical multipart bytes.

## News

```php
<?php

// News centers
$client->newsCenters->list();
$client->newsCenters->find(1);

// News items in a news center
$client->newsItems->list(1, ['status' => 'live']);
$client->newsItems->find(1, 4);
// cover_image_url can be an assets->upload URL
$client->newsItems->create(
    1,
    author_id: 9,
    status: 'draft',
    translations: ['en' => ['title' => 'New reports', 'content' => '<p>...</p>']],
);
$client->newsItems->update(1, 4, translations: ['en' => ['title' => 'Updated reports']]);
$client->newsItems->delete(1, 4);

// Preview shipping ideas 42 and 57 in news center 3 without publishing.
// The request takes the news center slug ID only (never a news item ID).
$shippingPreview = $client->newsItems->shippingPreview(
    3,
    idea_ids: [42, 57],
    ship_posts_on_publish: false,
);
// Inspect the proposed changes without logging the review token
print_r($shippingPreview['changes']);
```

News item translations map locale codes to `title`, optional `content`/`excerpt`; `labels` are matched against existing news center labels and never created. Deletes return `['message' => ...]`.

`newsItems->shippingPreview` requires a full workspace API key with publish access: OAuth tokens get `401` and read-only keys get `403`. Pass the news center slug ID and ordered `idea_ids` plus optional `ship_posts_on_publish`; explicit `false` is preserved and omission stays omitted. `idea_ids` must contain 1–20 distinct positive IDs, and server validation (including duplicates) returns `422` (`Invalid News shipping parameters`). The call returns the unwrapped `preview` with `review`, ordered `changes` and unknown fields, never publishes or creates a news item, and makes no follow-up request. The client rejects missing/blank/`.`/`..` center IDs, non-associative attributes and any `shipping_review` key locally before I/O, never sending `shipping_review`. The POST retries only `429` and pre-connection failures and is never retried after an uncertain delivery, read timeout, reset or `5xx`.

## Ecommerce

```php
<?php

// $client->ecommerce groups the ecommerce resources. Stores are identified by
// the store_id the API returns; customers, products, variants, categories and
// orders by the ids you send when you create them. Only stores can be listed,
// and only carts can be deleted.
$store = $client->ecommerce->stores->create(
    name: 'Acme Store',
    domain: 'https://shop.acme.com',
    currency_code: 'USD',
);
$storeId = $store['store_id'];
$client->ecommerce->stores->list();
$client->ecommerce->stores->find($storeId);
$client->ecommerce->stores->update($storeId, name: 'Acme');

$client->ecommerce->customers->create(
    $storeId,
    customer_id: 'c1',
    email_address: 'ada@example.com',
    first_name: 'Ada',
);
$client->ecommerce->customers->find($storeId, 'c1');
$client->ecommerce->customers->update($storeId, 'c1', last_name: 'Lovelace');

$client->ecommerce->categories->create($storeId, category_id: 'cat1', name: 'Widgets');
$client->ecommerce->categories->find($storeId, 'cat1');
$client->ecommerce->categories->update($storeId, 'cat1', name: 'Widgets and gadgets');

$client->ecommerce->products->create($storeId, product_id: 'p1', title: 'Widget', price: 1000);
$client->ecommerce->products->find($storeId, 'p1');
$client->ecommerce->products->update($storeId, 'p1', price: 1200);

$client->ecommerce->variants->create(
    $storeId,
    'p1',
    product_variant_id: 'v1',
    title: 'Large widget',
    price: 1200,
);
$client->ecommerce->variants->find($storeId, 'p1', 'v1');
$client->ecommerce->variants->update($storeId, 'p1', 'v1', price: 1300);

$lineItems = [
    ['product_id' => 'p1', 'product_variant_id' => 'v1', 'quantity' => 1, 'price' => 1200],
];

// Create or replace the customer's active cart, then remove it
$client->ecommerce->carts->create(
    $storeId,
    'c1',
    currency_code: 'USD',
    order_total: 1200,
    line_items: $lineItems,
    checkout_url: 'https://shop.acme.com/cart',
);
$client->ecommerce->carts->delete($storeId, 'c1');

// Orders need processed_at; updates must send line_items too
$client->ecommerce->orders->create(
    $storeId,
    order_id: 'o1',
    customer_id: 'c1',
    currency_code: 'USD',
    order_total: 1200,
    financial_status: 'pending',
    processed_at: '2026-12-18T10:00:00',
    line_items: $lineItems,
);
$client->ecommerce->orders->update(
    $storeId,
    'o1',
    financial_status: 'paid',
    line_items: $lineItems,
);
```

Stores are matched by domain (creating a store for an existing domain updates it). Customer `create` upserts by `customer_id`; `billing_address` and `shipping_address` are unrestricted maps. Categories and products validate `category_id` and `product_id` references; `orders->update` still requires `line_items`. All ecommerce operations are API-key-only.

## Workspace

```php
<?php

$client->tokenInfo();
// => ['workspace_id' => 'abcd1234', 'token_type' => 'api_key', 'expires_in' => 0]
```

`tokenInfo()` returns the whole `GET /token/info` object, including `workspace_id`; a 200 errors body without `workspace_id` raises `Gist\Api\UnprocessableEntityError`.

## Pagination

List methods return a `Gist\Api\Page`, which wraps the records from **one page**. `Page` implements `Countable` and `IteratorAggregate` (`foreach`, `count()`, `iterator_to_array()`) and exposes public readonly `records` and `pages` arrays plus `size()`, `isEmpty()`, `toArray()`, `hasNextPage()`, `nextPage()` and `autoPagingIter()`. Pagination metadata is read from `pages` and falls back to `page` when present; ordinary iteration, `count()` and reading `pages` never make a request.

```php
<?php

$page = $client->contacts->list(['per_page' => 2]);

foreach ($page as $contact) {
    echo $contact['email'], "\n";
}
$page->size();
$page->hasNextPage(); // => true or false
$nextPage = $page->nextPage(); // => another Gist\Api\Page, or null

// Iterate over every page (follows pages['next'] until there is no next page)
foreach ($page->autoPagingIter() as $contact) {
    echo $contact['email'], "\n";
}

// Materialise all records; autoPagingIter() is a lazy Generator
$allContacts = iterator_to_array($page->autoPagingIter(), false);
```

`nextPage()` returns `null` when there is no usable `next` link or fetches exactly one page and returns a new `Page` with the same records key and request method/body. `autoPagingIter()` is lazy, starts with the current page's records, keeps the request method and original JSON body (so `conversations->search` and `tickets->search` re-POST rather than using GET) and stops when a next link repeats a link already followed. Followed links use only their path and query against the configured `baseUrl` origin (preserving any base path prefix once); malformed or unsupported schemes are rejected with `Gist\Api\GistError` before any request, so the token is never sent to a foreign host. Unpaginated list endpoints still return a `Page` with empty pagination metadata and `hasNextPage()` false.

### Conversations cursor

`conversations->list` accepts `starting_after` for cursor pagination. Send the same `order` and `order_by` with every request; cursors only work with `order_by` `updated_at` or `created_at`. When more rows exist, `pages` contains `starting_after` (and a `next` link):

```php
<?php

$params = ['order' => 'asc', 'order_by' => 'updated_at', 'updated_since' => 1_700_000_000];
while (true) {
    $conversations = $client->conversations->list($params);
    foreach ($conversations as $conversation) {
        echo $conversation['id'], "\n";
    }

    $cursor = $conversations->pages['starting_after'] ?? null;
    if (!is_string($cursor) || $cursor === '') {
        break;
    }

    $params['starting_after'] = $cursor;
}
```

`nextPage()` and `autoPagingIter()` also work for conversations because they follow the `pages['next']` link, which already carries the cursor. Invalid or mismatched cursor queries return `400 BadRequestError`.

## Errors

All SDK errors inherit from `Gist\Api\GistError` (which extends `\Exception`).

| Class | HTTP status | Notes |
| --- | --- | --- |
| `Gist\Api\GistError` | — | Base class for all SDK errors. |
| `Gist\Api\ApiError` | any non-2xx, or 2xx invalid JSON/errors body | Base API error class; other statuses raise it directly. Exposes `status`, `headers` (lowercase keys), `body`, `errors`, `apiCode` and `getMessage()`. |
| `Gist\Api\BadRequestError` | 400 | |
| `Gist\Api\AuthenticationError` | 401 | Invalid token, or an OAuth token on a resource it cannot access. |
| `Gist\Api\PermissionError` | 403 | |
| `Gist\Api\NotFoundError` | 404 | |
| `Gist\Api\UnprocessableEntityError` | 422, or 2xx with `errors` | Also raised when the API answers HTTP 200 (or another 2xx) with an `errors` body instead of the expected record; `status` retains the actual 2xx status. |
| `Gist\Api\RateLimitError` | 429 | Adds `limit` and `resetAt` (from `X-RateLimit-Limit` and `X-RateLimit-Reset`; `resetAt` is a `DateTimeImmutable` or `null`). |
| `Gist\Api\ServerError` | 5xx | |
| `Gist\Api\ConnectionError` | — | Timeouts, refused connections, DNS and TLS failures; the original exception is available as `cause` (and `getPrevious()`). |

The API error code is exposed as `$e->apiCode`, separate from PHP's integer exception code (`$e->getCode()`). Error message extraction prefers structured `errors` entries, then string `errors`, `message` and `error` fields, falling back to `HTTP <status>` (or `The API returned errors with HTTP <status>` for 2xx error bodies). Error bodies that are not JSON are kept raw in `body`; non-object error bodies have no structured fields.

Some API failures come back as HTTP 200 with a body like `{"errors": ["Something went wrong. Please try again later."]}`. When a method expects a record (or a list) and gets that instead, it raises `Gist\Api\UnprocessableEntityError` with the first error message, or `The API returned errors with HTTP 200` when the body has none. Whole-body methods (`contacts->batchStatus`, `subscriptionTypes->subscribe`/`unsubscribe`, `forms->subscribe`, `campaigns->subscribe`/`unsubscribe`) return such a body unchanged. A 2xx response with invalid JSON raises `Gist\Api\ApiError`; an empty 2xx response returns `null`.

Misuse raises `InvalidArgumentException` (invalid values such as a missing or blank `id`, a dot path id, `findBy` with zero or two identifiers, or invalid client options) or `TypeError` (wrong types); these are not `Gist\Api\GistError` exceptions.

```php
<?php

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\NotFoundError;
use Gist\Api\RateLimitError;

try {
    $client->contacts->find(42);
} catch (NotFoundError $e) {
    echo "Contact not found (HTTP {$e->status}): {$e->getMessage()}\n";
} catch (RateLimitError $e) {
    $resetAt = $e->resetAt?->format(DATE_ATOM) ?? 'unknown';
    echo "Rate limited; limit=" . ($e->limit ?? 'unknown') . " reset_at={$resetAt}\n";
} catch (ApiError $e) {
    $code = is_scalar($e->apiCode) ? (string) $e->apiCode : 'none';
    echo "API error (HTTP {$e->status}): {$e->getMessage()} code={$code}\n";
} catch (ConnectionError $e) {
    $cause = $e->cause !== null ? $e->cause::class : 'none';
    echo "Could not reach Gist: {$e->getMessage()} (caused by {$cause})\n";
}
```

## Retries

The client makes up to `maxRetries` extra attempts (default `2`; `0` disables retries), sharing one attempt budget across all retry reasons:

- **429 on any method** waits until the `X-RateLimit-Reset` timestamp (at most 10 seconds) when it is in the future; without that header, or when the timestamp is in the past, it uses the exponential fallback (1 second, 2 seconds, and so on, capped at 10 seconds). Rate-limited requests do not execute, so writes are safe to retry.
- **Connection never established** (open timeout, refused connection, DNS failure, unreachable host) on any method retries with backoff `0.5 s × 2^attempt` plus up to 25% jitter, capped at 10 seconds.
- **GET only** retries failures after the connection is open (read timeouts, connection resets, malformed or truncated responses, TLS errors after connect) and `502`, `503` or `504` responses.
- **TLS failures while connecting** (for example a certificate that fails verification) are never retried.
- **POST, PATCH and DELETE are never retried** after the request may have reached the server. `500` and other `4xx` responses are never retried (except `429`). A `503` on POST/PATCH/DELETE (including conversation and ticket search and uploads) makes exactly one request. 2xx invalid JSON, 2xx error bodies and 3xx responses are never retried.
- Hidden transport retries are disabled: each attempt uses a fresh cURL handle with redirects disabled and TLS verification enabled. Timeouts use the configured `openTimeout` and `readTimeout`. Safe retries reuse the exact request bytes, including multipart upload bodies.

After the last attempt the final error is raised (`Gist\Api\ApiError` subclass, or `Gist\Api\ConnectionError` with its `cause`).

## Thread safety

Reuse a `Gist\Api\Client` within a worker. In a multi-worker application, create one client per worker. Resource objects are built once per client and returned as the same instances, and they hold no per-request mutable state. Each request creates its own cURL handle and a fresh connection; there is no connection pooling or shared request state. Tokens and configuration are isolated per client instance.

## PHP versions

PHP 8.1 and later with `ext-curl`, with CI configured for PHP 8.1 and 8.6. PHP 8.1 is supported even though upstream has reached end of life. The package has no runtime Composer dependencies and uses cURL directly (`ext-curl`); development tooling is PHPUnit `^10.5` and PHPStan `^2.4` at maximum level.

## Upgrading

There is no earlier PHP package to migrate from. Version 1.0.0 is the first release of `gistplatform/gist-api` (namespace `Gist\Api`). The client follows the conventions of the 1.x Ruby and Python clients, using camelCase resource and method names, parent-first positional IDs, named lookup arguments and associative arrays for fields and results.

## Development

Run from the SDK checkout with PHP, `ext-curl` and Composer:

```sh
composer install
composer validate --strict
vendor/bin/phpunit --log-junit build/junit.xml
vendor/bin/phpstan analyse
php scripts/parity.php /path/to/contract.md
composer archive --format=zip --dir=/tmp
```

- `vendor/bin/phpunit --log-junit build/junit.xml` runs the offline PHPUnit tests and writes the JUnit report to `build/junit.xml`. Automated tests never call the live API.
- `php scripts/parity.php` checks callable PHP operations and executed PHPUnit cases against the coverage manifest (`scripts/parity/manifest.json`). It reads `build/junit.xml` by default; pass `--junit=PATH` to use another report. When given the path to the shared SDK contract, it also verifies the manifest against the contract; without it, CI verifies the manifest and executed PHPUnit report alone. The manifest covers 189 operations and 560 named cases.
- `composer archive --format=zip --dir=/tmp` builds the distribution archive. Inspect it before release: it should contain only `composer.json`, `LICENSE`, `README.md`, `CHANGELOG.md` and `src/*.php` (development files, tests, scripts and dotfiles are export-ignored). Install the archive in a clean Composer consumer project with `ext-curl` and no development dependencies to verify autoloading, package identity, MIT license and version.
- CI runs Composer validation, PHPUnit with the JUnit report, PHPStan at maximum level, the parity check and an archive contents check on PHP 8.1 and the latest stable PHP.

`scripts/smoke.php` is a manual smoke test against a live API, for the authorized demo workspace only. It creates, updates and deletes records across most resources (contacts, conversations, tags, companies, deals, pipelines, notes, draft articles and news items) and adds ecommerce records and an uploaded image that the API cannot delete, so it writes live data: never run it in CI and never use an internal production key. Supply the authorized demo credential through the GIST_API_KEY environment variable for that process only and never print secrets or log raw payloads:

```sh
php scripts/smoke.php
```

Before any writes, the script must verify the credential against `tokenInfo()` and confirm the workspace is the authorized demo workspace; abort if the workspace does not match.

## Releasing

Do not push, merge, tag or publish without explicit owner authorization.

1. Check the archive contents and confirm the version in `Transport::USER_AGENT`, its tests and [CHANGELOG.md](CHANGELOG.md) matches the intended tag. Before tagging, date the changelog entry and remove pre-release wording from this README and the changelog. Packagist derives the version from Git tags, so leave the version field out of `composer.json`.
2. Obtain owner approval before pushing changes. After CI passes, obtain approval to merge into `main`.
3. Check the Packagist connection for `gistplatform/gist-api`. Packagist imports tags automatically. Obtain explicit publication approval before pushing the matching version tag.
4. Verify the tagged release notes match `CHANGELOG.md` and that Packagist serves the expected archive (`composer.json`, `LICENSE`, `README.md`, `CHANGELOG.md`, `src/*.php`). Keep credentials, `vendor/`, archives and build output untracked.

## License

MIT. See [LICENSE](LICENSE).
