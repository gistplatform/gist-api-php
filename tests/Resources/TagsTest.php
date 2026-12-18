<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class TagsTest extends TestCase
{
    public function testRES_280_tags_list_requests_query_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'tags' => [['id' => 1, 'name' => 'VIP']],
            'pages' => (object) [],
        ]);

        $page = $client->tags->list(['page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'VIP']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/tags?page=2', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_281_tags_create_posts_name_and_unwraps_tag_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['tag' => ['id' => 4, 'name' => 'VIP']]);

        $result = $client->tags->create(name: 'VIP');

        self::assertSame(['id' => 4, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame('{"name":"VIP"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_282_tags_create_rejects_blank_name_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->create(name: ' ');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('name is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_283_tags_update_posts_id_and_name_and_unwraps_tag_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);

        $result = $client->tags->update(5, name: 'VIP');

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame('{"id":5,"name":"VIP"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_284_tags_update_rejects_null_id_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->update(null, name: 'VIP');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_285_tags_update_rejects_blank_name_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->update(5, name: ' ');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('name is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_286_tags_tag_contacts_posts_name_contacts_and_optional_id_and_unwraps_tag_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);

        $result = $client->tags->tagContacts(
            name: 'VIP',
            contacts: [['email' => 'a@x.com']],
            id: 5,
        );

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame('{"name":"VIP","contacts":[{"email":"a@x.com"}],"id":5}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_287_tags_tag_contacts_omits_id_when_null(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);

        $result = $client->tags->tagContacts(
            name: 'VIP',
            contacts: [['email' => 'a@x.com']],
        );

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame('{"name":"VIP","contacts":[{"email":"a@x.com"}]}', $request->body);
    }

    public function testRES_288_tags_tag_contacts_rejects_empty_contacts_array_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->tagContacts(name: 'a', contacts: []);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contacts must be a non-empty array', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_289_tags_tag_contacts_rejects_non_map_contact_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->tagContacts(name: 'VIP', contacts: ['a@x.com']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('each contact must be a map', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_290_tags_tag_contacts_rejects_blank_name_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->tagContacts(name: ' ', contacts: [['email' => 'a@x.com']]);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('name is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_291_tags_untag_contacts_posts_contacts_with_string_keys_and_untag_true_and_unwraps_tag_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);

        $result = $client->tags->untagContacts(
            name: 'VIP',
            contacts: [['email' => 'a@x.com']],
            id: 5,
        );

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame(
            '{"name":"VIP","contacts":[{"email":"a@x.com","untag":true}],"id":5}',
            $request->body,
        );
    }

    public function testRES_292_tags_untag_contacts_adds_untag_true_to_every_contact(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);

        $result = $client->tags->untagContacts(
            name: 'VIP',
            contacts: [
                ['email' => 'a@x.com'],
                ['email' => 'b@x.com'],
            ],
        );

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame(
            '{"name":"VIP","contacts":[{"email":"a@x.com","untag":true},{"email":"b@x.com","untag":true}]}',
            $request->body,
        );
    }

    public function testRES_293_tags_untag_contacts_rejects_non_array_contacts_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->untagContacts(name: 'a', contacts: 'x');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('contacts must be a non-empty array', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_294_tags_untag_contacts_rejects_non_map_contact_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->untagContacts(name: 'VIP', contacts: ['a@x.com']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('each contact must be a map', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_295_tags_delete_deletes_by_id_and_unwraps_tag_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'deleted' => true]]);

        $result = $client->tags->delete(5);

        self::assertSame(['id' => 5, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/tags/5', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_296_tags_delete_rejects_blank_id_before_io(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        try {
            $client->tags->delete('');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_tags_create_accepts_positional_map_sends_only_name_and_raises_http_200_errors(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(201, ['tag' => ['id' => 4, 'name' => 'VIP']]);

        $attrs = ['name' => 'VIP', 'id' => 99, 'color' => 'red'];
        self::assertSame(['id' => 4, 'name' => 'VIP'], $client->tags->create($attrs));
        self::assertSame(['name' => 'VIP', 'id' => 99, 'color' => 'red'], $attrs);
        self::assertSame('{"name":"VIP"}', $http->lastRequest()->body);

        $http->json(200, ['errors' => ['x']]);
        try {
            $client->tags->create(name: 'VIP');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_tags_create_requires_name_and_rejects_non_string_names(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        foreach ([[], ['name' => null]] as $attrs) {
            try {
                $client->tags->create($attrs);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('name is required', $exception->getMessage());
            }
        }
        try {
            $client->tags->create(name: 123);
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('name must be a string', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_tags_update_forces_fields_last_and_preserves_callers(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);
        $attrs = ['name' => 'Old', 'id' => 999, 'color' => 'blue'];

        $result = $client->tags->update(5, $attrs, name: 'VIP');

        self::assertSame(['id' => 5, 'name' => 'VIP'], $result);
        self::assertSame(['name' => 'Old', 'id' => 999, 'color' => 'blue'], $attrs);
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/tags', $request->url);
        self::assertSame('{"id":5,"name":"VIP"}', $request->body);
    }

    public function testOP_tags_tag_and_untag_contacts_omit_null_id_and_do_not_mutate_contacts(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);
        $http->json(200, ['tag' => ['id' => 5, 'name' => 'VIP']]);
        $contacts = [['email' => 'a@x.com', 'untag' => false]];

        $client->tags->tagContacts(name: 'VIP', contacts: $contacts, id: null);
        self::assertSame(
            '{"name":"VIP","contacts":[{"email":"a@x.com","untag":false}]}',
            $http->requests()[0]->body,
        );
        $client->tags->untagContacts(name: 'VIP', contacts: $contacts, id: null);
        self::assertSame(
            '{"name":"VIP","contacts":[{"email":"a@x.com","untag":true}]}',
            $http->requests()[1]->body,
        );
        self::assertSame([['email' => 'a@x.com', 'untag' => false]], $contacts);
    }

    public function testTagWritesExcludeUnrelatedRecipientFields(): void
    {
        $client = new TestClient();
        foreach (['tagContacts', 'untagContacts'] as $method) {
            $client->http->json(200, ['tag' => ['id' => 2]]);
            $client->tags->{$method}(name: 'VIP', contacts: [['id' => 1]], users: [['id' => 2]], leads: [['id' => 3]]);
            $body = json_decode($client->http->lastRequest()->body, true);
            self::assertSame(['name', 'contacts'], array_keys($body));
        }
    }
}
