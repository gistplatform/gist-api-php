<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class ContactsTest extends TestCase
{
    public function testRES_068_contacts_list_requests_query_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'contacts' => [['id' => 1, 'email' => 'a@example.com']],
            'pages' => (object) [],
        ]);

        $page = $client->contacts->list(['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'email' => 'a@example.com']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts?page=2&per_page=10', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_069_contacts_find_fetches_by_id_and_unwraps_contact_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 5, 'email' => 'a@example.com']]);

        $result = $client->contacts->find(5);

        self::assertSame(['id' => 5, 'email' => 'a@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_070_contacts_find_rejects_null_and_blank_ids_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        foreach ([null, ''] as $id) {
            try {
                $client->contacts->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_071_contacts_find_raises_not_found_error_on_404(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(404, ['errors' => [['code' => 'not_found', 'message' => 'Contact not found']]]);

        try {
            $client->contacts->find(404);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $exception) {
            self::assertSame(404, $exception->status);
            self::assertSame('Contact not found', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/contacts/404', $http->lastRequest()->url);
    }

    public function testRES_072_contacts_find_percent_encodes_spaces_in_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 'a b']]);

        $result = $client->contacts->find('a b');

        self::assertSame(['id' => 'a b'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/contacts/a%20b', $http->lastRequest()->url);
    }

    public function testRES_073_contacts_find_percent_encodes_slashes_in_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 'a/b']]);

        $result = $client->contacts->find('a/b');

        self::assertSame(['id' => 'a/b'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/contacts/a%2Fb', $http->lastRequest()->url);
    }

    public function testRES_074_contacts_find_by_finds_by_email_with_percent_encoded_query(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 7, 'email' => 'a+b@example.com']]);

        $result = $client->contacts->findBy(email: 'a+b@example.com');

        self::assertSame(['id' => 7, 'email' => 'a+b@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts?email=a%2Bb%40example.com', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_075_contacts_find_by_finds_by_user_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 7, 'user_id' => '42']]);

        $result = $client->contacts->findBy(userId: 42);

        self::assertSame(['id' => 7, 'user_id' => '42'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts?user_id=42', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_076_contacts_find_by_requires_exactly_one_of_email_or_user_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'none' => fn () => $client->contacts->findBy(),
            'both' => fn () => $client->contacts->findBy(email: 'a@example.com', userId: 42),
        ];

        foreach ($cases as $label => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('pass exactly one of email or user_id', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_077_contacts_find_by_rejects_present_but_blank_identifiers(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'blank email' => [fn () => $client->contacts->findBy(email: ''), 'email must not be blank'],
            'blank email with user' => [
                fn () => $client->contacts->findBy(email: '', userId: 7),
                'email must not be blank',
            ],
            'blank user id' => [fn () => $client->contacts->findBy(userId: '  '), 'user_id must not be blank'],
        ];

        foreach ($cases as $label => [$call, $message]) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage(), $label);
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_078_contacts_create_posts_keyword_attributes_and_unwraps_contact_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['contact' => ['id' => 9, 'email' => 'x@example.com']]);

        $result = $client->contacts->create(email: 'x@example.com');

        self::assertSame(['id' => 9, 'email' => 'x@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts', $request->url);
        self::assertSame('{"email":"x@example.com"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_079_contacts_create_sends_same_body_for_positional_string_keyed_map(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['contact' => ['id' => 9, 'email' => 'x@example.com']]);

        $result = $client->contacts->create(['email' => 'x@example.com']);

        self::assertSame(['id' => 9, 'email' => 'x@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts', $request->url);
        self::assertSame('{"email":"x@example.com"}', $request->body);
    }

    public function testRES_080_contacts_create_lets_keyword_attributes_override_positional_map_values(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['contact' => ['id' => 9, 'name' => 'B']]);

        $result = $client->contacts->create(['name' => 'A'], name: 'B');

        self::assertSame(['id' => 9, 'name' => 'B'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts', $request->url);
        self::assertSame('{"name":"B"}', $request->body);
    }

    public function testRES_081_contacts_delete_deletes_by_id_and_unwraps_contact_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 5, 'deleted' => true]]);

        $result = $client->contacts->delete(5);

        self::assertSame(['id' => 5, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_082_contacts_delete_rejects_null_id_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->contacts->delete(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_083_contacts_delete_rejects_dot_path_ids_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        foreach (['..', '.'] as $id) {
            try {
                $client->contacts->delete($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_084_contacts_delete_by_deletes_by_email_with_no_body_and_unwraps_contact_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 7, 'email' => 'a+b@example.com']]);

        $result = $client->contacts->deleteBy(email: 'a+b@example.com');

        self::assertSame(['id' => 7, 'email' => 'a+b@example.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/contacts?email=a%2Bb%40example.com', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_085_contacts_delete_by_deletes_by_user_id_and_unwraps_contact_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['contact' => ['id' => 7, 'user_id' => '42']]);

        $result = $client->contacts->deleteBy(userId: 42);

        self::assertSame(['id' => 7, 'user_id' => '42'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/contacts?user_id=42', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_086_contacts_delete_by_requires_exactly_one_of_email_or_user_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'none' => fn () => $client->contacts->deleteBy(),
            'both' => fn () => $client->contacts->deleteBy(email: 'a@example.com', userId: 42),
        ];

        foreach ($cases as $label => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('pass exactly one of email or user_id', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_087_contacts_delete_by_rejects_present_but_blank_identifiers(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'blank email' => [fn () => $client->contacts->deleteBy(email: ''), 'email must not be blank'],
            'blank email with user' => [
                fn () => $client->contacts->deleteBy(userId: 7, email: ' '),
                'email must not be blank',
            ],
            'blank user id' => [fn () => $client->contacts->deleteBy(userId: ' '), 'user_id must not be blank'],
        ];

        foreach ($cases as $label => [$call, $message]) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage(), $label);
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_088_contacts_batch_create_posts_contacts_array_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['batch_id' => 'batch-1', 'status' => 'queued']);

        $result = $client->contacts->batchCreate(contacts: [
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com'],
        ]);

        self::assertSame(['batch_id' => 'batch-1', 'status' => 'queued'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts/batch', $request->url);
        self::assertSame(
            '{"contacts":[{"email":"a@example.com"},{"email":"b@example.com"}]}',
            $request->body,
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_089_contacts_batch_create_rejects_non_array_contacts_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->contacts->batchCreate(contacts: 'x');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contacts must be an array', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_090_contacts_batch_status_fetches_batch_status_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['batch_id' => 'batch-1', 'status' => 'complete']);

        $result = $client->contacts->batchStatus('batch-1');

        self::assertSame(['batch_id' => 'batch-1', 'status' => 'complete'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts/batch/batch-1', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_091_contacts_batch_status_rejects_missing_batch_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->contacts->batchStatus(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('batch_id is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_092_contacts_companies_fetches_contact_companies_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'companies' => [['id' => 21, 'name' => 'Acme']],
            'pages' => (object) [],
        ]);

        $page = $client->contacts->companies(5);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 21, 'name' => 'Acme']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/companies', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_093_contacts_companies_rejects_null_blank_and_dot_contact_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach ([null, ''] as $id) {
            try {
                $client->contacts->companies($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('contact_id is required', $exception->getMessage());
            }
        }
        try {
            $client->contacts->companies('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is invalid', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_094_contacts_add_company_posts_company_id_and_unwraps_company_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['company' => ['id' => 21, 'name' => 'Acme']]);

        $result = $client->contacts->addCompany(5, id: 21);

        self::assertSame(['id' => 21, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/companies', $request->url);
        self::assertSame('{"id":21}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_095_contacts_add_company_posts_external_id_attribute(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['company' => ['id' => 21, 'external_id' => 'ext-1']]);

        $result = $client->contacts->addCompany(5, external_id: 'ext-1');

        self::assertSame(['id' => 21, 'external_id' => 'ext-1'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/companies', $request->url);
        self::assertSame('{"external_id":"ext-1"}', $request->body);
    }

    public function testRES_096_contacts_add_company_rejects_null_blank_and_dot_contact_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach ([null, ''] as $id) {
            try {
                $client->contacts->addCompany($id, id: 21);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('contact_id is required', $exception->getMessage());
            }
        }
        try {
            $client->contacts->addCompany('.', id: 21);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is invalid', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_097_contacts_add_company_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->contacts->addCompany(5, id: 21);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('{"id":21}', $http->lastRequest()->body);
    }

    public function testRES_098_contacts_remove_company_deletes_link_and_unwraps_company_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['company' => ['id' => 21, 'deleted' => true]]);

        $result = $client->contacts->removeCompany(5, 21);

        self::assertSame(['id' => 21, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/contacts/5/companies/21', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_099_contacts_remove_company_rejects_invalid_contact_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach ([null, ''] as $id) {
            try {
                $client->contacts->removeCompany($id, 21);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('contact_id is required', $exception->getMessage());
            }
        }
        try {
            $client->contacts->removeCompany('.', 21);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is invalid', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_100_contacts_remove_company_rejects_invalid_company_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        foreach ([null, ''] as $id) {
            try {
                $client->contacts->removeCompany(5, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('company_id is required', $exception->getMessage());
            }
        }
        try {
            $client->contacts->removeCompany(5, '.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('company_id is invalid', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_contacts_list_filters_pagination_and_next_page(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'contacts' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/contacts?page=2'],
        ]);
        $http->json(200, ['contacts' => [['id' => 2]], 'pages' => (object) []]);

        $page = $client->contacts->list([
            'page' => 2,
            'per_page' => 10,
            'order' => 'asc',
            'order_by' => 'updated_at',
            'status' => 'active',
            'created_since' => 7,
            'tag_id' => 3,
            'segment_id' => 4,
            'form_id' => 5,
            'campaign_id' => 6,
            'email_like' => 'alice',
            'search_user_id' => 'u1',
            'search_email' => 'a@example.com',
            'skip' => null,
        ]);

        self::assertSame(['id' => 1], $page->records[0]);
        self::assertTrue($page->hasNextPage());
        self::assertSame(
            'https://api.getgist.com/contacts?page=2&per_page=10&order=asc&order_by=updated_at&status=active&created_since=7&tag_id=3&segment_id=4&form_id=5&campaign_id=6&email_like=alice&search_user_id=u1&search_email=a%40example.com',
            $http->requests()[0]->url,
        );
        $next = $page->nextPage();
        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame('https://api.getgist.com/contacts?page=2', $http->requests()[1]->url);
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_contacts_create_preserves_unknown_fields_nulls_and_empty_object_map_without_mutating_inputs(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['contact' => ['id' => 9]]);
        $attrs = [
            'email' => 'x@example.com',
            'custom_properties' => [],
            'name' => null,
            'unknown' => ['nested' => true],
            'tags' => ['a', 'b'],
        ];

        $result = $client->contacts->create($attrs);

        self::assertSame(['id' => 9], $result);
        self::assertSame(
            '{"email":"x@example.com","custom_properties":{},"name":null,"unknown":{"nested":true},"tags":["a","b"]}',
            $http->lastRequest()->body,
        );
        self::assertSame([], $attrs['custom_properties']);
        self::assertSame(['email' => 'x@example.com', 'custom_properties' => [], 'name' => null, 'unknown' => ['nested' => true], 'tags' => ['a', 'b']], $attrs);
    }

    public function testOP_contacts_create_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->contacts->create(email: 'a@example.com');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('Something went wrong. Please try again later.', $exception->getMessage());
            self::assertSame([], $exception->errors);
            self::assertSame('{"errors":["Something went wrong. Please try again later."]}', $exception->body);
        }
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_contacts_batch_create_does_not_mutate_inputs_and_raises_http_200_errors(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['batch_id' => 'b1', 'status' => 'queued']);
        $http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);
        $contacts = [
            ['email' => 'a@example.com', 'custom_properties' => ['tier' => 'gold']],
            ['email' => 'b@example.com', 'custom_properties' => []],
        ];

        self::assertSame(['batch_id' => 'b1', 'status' => 'queued'], $client->contacts->batchCreate($contacts));
        self::assertSame(
            '{"contacts":[{"email":"a@example.com","custom_properties":{"tier":"gold"}},{"email":"b@example.com","custom_properties":{}}]}',
            $http->lastRequest()->body,
        );
        try {
            $client->contacts->batchCreate($contacts);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('Something went wrong. Please try again later.', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
        self::assertSame([
            ['email' => 'a@example.com', 'custom_properties' => ['tier' => 'gold']],
            ['email' => 'b@example.com', 'custom_properties' => []],
        ], $contacts);
    }

    public function testOP_contacts_batch_status_returns_errors_body_unchanged(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $body = ['status' => 'completed', 'errors' => [['email' => 'bad', 'message' => 'Invalid email']]];
        $http->json(200, $body);

        $result = $client->contacts->batchStatus('b1');

        self::assertSame($body, $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('https://api.getgist.com/contacts/batch/b1', $http->lastRequest()->url);
    }

    public function testOP_contacts_find_by_rejects_wrong_types_and_dot_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        try {
            $client->contacts->findBy(email: 123);
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('email must be a string', $exception->getMessage());
        }
        try {
            $client->contacts->findBy(userId: 1.5);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }
        foreach (['.', '..'] as $id) {
            try {
                $client->contacts->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_contacts_companies_and_remove_company_validate_order_and_paths(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['companies' => [['id' => 21]]]);
        $http->json(200, ['company' => ['id' => 21, 'deleted' => true]]);

        $page = $client->contacts->companies(5);
        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 21]], $page->toArray());
        self::assertSame([], $page->pages);

        $result = $client->contacts->removeCompany('a/b', 'c d');
        self::assertSame(['id' => 21, 'deleted' => true], $result);
        self::assertSame('https://api.getgist.com/contacts/a%2Fb/companies/c%20d', $http->requests()[1]->url);

        try {
            $client->contacts->removeCompany(null, null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contact_id is required', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_contacts_add_company_requires_company_marker_and_preserves_body_attrs(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['company' => ['id' => 21]]);
        $attrs = ['id' => 21, 'unknown' => ['a' => 1]];

        self::assertSame(['id' => 21], $client->contacts->addCompany(5, $attrs));
        self::assertSame('{"id":21,"unknown":{"a":1}}', $http->lastRequest()->body);
        self::assertSame(['id' => 21, 'unknown' => ['a' => 1]], $attrs);
    }

    public function testBatchRequiresAListBeforeDispatch(): void
    {
        $client = new TestClient();
        foreach ([['email' => 'a@example.com'], [0 => ['id' => 1], 2 => ['id' => 2]]] as $invalid) {
            try {
                $client->contacts->batchCreate($invalid);
                self::fail('Expected a list validation error');
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $client->http->requestCount());
            }
        }
    }
}
