<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class DealsTest extends TestCase
{
    public function testRES_135_deals_list_rejects_external_id_lookup_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->deals->list(['external_id' => 'ext-1', 'status' => 'open']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'external_id looks up one record; use deals.find_by',
                $exception->getMessage(),
            );
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_136_deals_list_requests_filter_params_and_returns_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'deals' => [['id' => 1, 'name' => 'Acme']],
            'pages' => (object) [],
        ]);

        $page = $client->deals->list([
            'pipeline_id' => 3,
            'stage_id' => 7,
            'status' => 'open',
            'contact_id' => 5,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Acme']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame(
            'https://api.getgist.com/deals?pipeline_id=3&stage_id=7&status=open&contact_id=5',
            $request->url,
        );
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_137_deals_find_fetches_by_id_and_unwraps_deal_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11, 'name' => 'Acme']]);

        $result = $client->deals->find(11);

        self::assertSame(['id' => 11, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/deals/11', $request->url);
    }

    public function testRES_138_deals_find_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->deals->find(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->deals->find('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_139_deals_find_by_raises_not_found_when_no_deal_matches(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(404, [
            'errors' => [['code' => 'not_found', 'message' => "Couldn't find Deal"]],
        ]);

        try {
            $client->deals->findBy(externalId: 'missing');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $exception) {
            self::assertSame("Couldn't find Deal", $exception->getMessage());
            self::assertSame(404, $exception->status);
            self::assertSame('not_found', $exception->apiCode);
        }

        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/deals?external_id=missing', $request->url);
    }

    public function testRES_140_deals_find_by_fetches_by_external_id_and_unwraps_deal_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11, 'external_id' => 'ext-1']]);

        $result = $client->deals->findBy(externalId: 'ext-1');

        self::assertSame(['id' => 11, 'external_id' => 'ext-1'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/deals?external_id=ext-1', $request->url);
    }

    public function testRES_141_deals_find_by_rejects_blank_external_id_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach (['', ' '] as $externalId) {
            try {
                $client->deals->findBy(externalId: $externalId);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('external_id must not be blank', $exception->getMessage());
            }
        }

        try {
            $client->deals->findBy();
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('external_id must not be blank', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_142_deals_create_posts_attributes_and_unwraps_deal_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['deal' => ['id' => 11, 'name' => 'Acme']]);

        $result = $client->deals->create(name: 'Acme', pipeline_id: 3);

        self::assertSame(['id' => 11, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/deals', $request->url);
        self::assertSame('{"name":"Acme","pipeline_id":3}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_143_deals_update_patches_attributes_and_unwraps_deal_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11, 'status' => 'won']]);

        $result = $client->deals->update(11, status: 'won');

        self::assertSame(['id' => 11, 'status' => 'won'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/deals/11', $request->url);
        self::assertSame('{"status":"won"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_144_deals_update_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->deals->update(null, status: 'won');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->deals->update('.', status: 'won');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_145_deals_delete_deletes_by_id_and_unwraps_deal_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11, 'deleted' => true]]);

        $result = $client->deals->delete(11);

        self::assertSame(['id' => 11, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/deals/11', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_146_deals_delete_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->deals->delete(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->deals->delete('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_147_deals_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->deals->create(name: 'Acme');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testOP_deals_list_follows_next_page_and_keeps_deals_key(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'deals' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/deals?page=2&status=open'],
        ]);
        $http->json(200, ['deals' => [['id' => 2]], 'pages' => (object) []]);

        $page = $client->deals->list(['page' => 1, 'status' => 'open']);

        self::assertTrue($page->hasNextPage());
        $next = $page->nextPage();
        self::assertNotNull($next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $http->requestCount());
        self::assertSame('GET', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/deals?page=2&status=open', $http->lastRequest()->url);
    }

    public function testOP_deals_create_merges_attributes_kwargs_and_preserves_shapes(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['deal' => ['id' => 11]]);
        $attrs = [
            'name' => 'Original',
            'external_id' => 'ext-1',
            'custom_properties' => [],
            'contact_ids' => [1, '2'],
            'owner_id' => null,
        ];

        $result = $client->deals->create($attrs, name: 'Acme');

        self::assertSame(['id' => 11], $result);
        self::assertSame(
            '{"name":"Acme","external_id":"ext-1","custom_properties":{},"contact_ids":[1,"2"],"owner_id":null}',
            $http->lastRequest()->body,
        );
        self::assertSame([
            'name' => 'Original',
            'external_id' => 'ext-1',
            'custom_properties' => [],
            'contact_ids' => [1, '2'],
            'owner_id' => null,
        ], $attrs);
    }

    public function testOP_deals_update_merges_attributes_and_kwargs_with_nested_map(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11]]);
        $attrs = ['status' => 'open', 'custom_properties' => ['tier' => 'gold']];

        $result = $client->deals->update(11, $attrs, status: 'won');

        self::assertSame(['id' => 11], $result);
        self::assertSame(
            '{"status":"won","custom_properties":{"tier":"gold"}}',
            $http->lastRequest()->body,
        );
        self::assertSame(['status' => 'open', 'custom_properties' => ['tier' => 'gold']], $attrs);
        self::assertSame('PATCH', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/deals/11', $http->lastRequest()->url);
    }

    public function testOP_deals_findBy_accepts_integer_external_id_and_rejects_wrong_types(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['deal' => ['id' => 11, 'external_id' => '42']]);

        $result = $client->deals->findBy(42);

        self::assertSame(['id' => 11, 'external_id' => '42'], $result);
        self::assertSame('https://api.getgist.com/deals?external_id=42', $http->lastRequest()->url);

        try {
            $client->deals->findBy(externalId: []);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }

        self::assertSame(1, $http->requestCount());
    }
}
