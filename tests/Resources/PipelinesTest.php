<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PipelinesTest extends TestCase
{
    public function testRES_247_pipelines_list_requests_pipelines_and_returns_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'pipelines' => [['id' => 1, 'name' => 'Sales']],
            'pages' => (object) [],
        ]);

        $page = $client->pipelines->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Sales']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/pipelines', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_248_pipelines_find_fetches_by_id_and_unwraps_pipeline_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['pipeline' => ['id' => 3, 'name' => 'Sales']]);

        $result = $client->pipelines->find(3);

        self::assertSame(['id' => 3, 'name' => 'Sales'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3', $request->url);
    }

    public function testRES_249_pipelines_find_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->pipelines->find(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->pipelines->find('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_250_pipelines_create_posts_attributes_and_unwraps_pipeline_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['pipeline' => ['id' => 3, 'name' => 'Sales']]);

        $result = $client->pipelines->create(name: 'Sales');

        self::assertSame(['id' => 3, 'name' => 'Sales'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/pipelines', $request->url);
        self::assertSame('{"name":"Sales"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_251_pipelines_update_patches_attributes_and_unwraps_pipeline_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['pipeline' => ['id' => 3, 'name' => 'Renamed']]);

        $result = $client->pipelines->update(3, name: 'Renamed');

        self::assertSame(['id' => 3, 'name' => 'Renamed'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3', $request->url);
        self::assertSame('{"name":"Renamed"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_252_pipelines_update_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->pipelines->update(null, name: 'Renamed');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->pipelines->update('.', name: 'Renamed');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_253_pipelines_delete_deletes_by_id_and_unwraps_pipeline_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['pipeline' => ['id' => 3, 'deleted' => true]]);

        $result = $client->pipelines->delete(3);

        self::assertSame(['id' => 3, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_254_pipelines_delete_rejects_null_and_dot_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->pipelines->delete(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is required', $exception->getMessage());
        }
        try {
            $client->pipelines->delete('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_255_pipelines_delete_raises_plain_api_error_with_conflict_message_on_409(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(409, [
            'errors' => [['code' => 'conflict', 'message' => 'Pipeline has deals']],
        ]);

        try {
            $client->pipelines->delete(3);
            self::fail('Expected ApiError');
        } catch (ApiError $exception) {
            self::assertSame(ApiError::class, $exception::class);
            self::assertSame(409, $exception->status);
            self::assertSame('Pipeline has deals', $exception->getMessage());
            self::assertSame('conflict', $exception->apiCode);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('DELETE', $http->lastRequest()->method);
    }

    public function testRES_256_pipelines_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->pipelines->create(name: 'Sales');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testOP_pipelines_create_merges_attributes_kwargs_and_preserves_stage_shapes(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['pipeline' => ['id' => 3]]);
        $attrs = [
            'name' => 'Original',
            'stages' => [
                ['name' => 'Qualified', 'probability' => 20],
                [],
            ],
            'is_default' => null,
        ];

        $result = $client->pipelines->create($attrs, name: 'Sales');

        self::assertSame(['id' => 3], $result);
        self::assertSame(
            '{"name":"Sales","stages":[{"name":"Qualified","probability":20},{}],"is_default":null}',
            $http->lastRequest()->body,
        );
        self::assertSame([
            'name' => 'Original',
            'stages' => [
                ['name' => 'Qualified', 'probability' => 20],
                [],
            ],
            'is_default' => null,
        ], $attrs);
    }

    public function testOP_pipelines_create_keeps_empty_stages_as_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['pipeline' => ['id' => 3]]);

        $result = $client->pipelines->create(name: 'Sales', stages: []);

        self::assertSame(['id' => 3], $result);
        self::assertSame('{"name":"Sales","stages":[]}', $http->lastRequest()->body);
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_pipelines_update_merges_attributes_and_kwargs_without_mutating_input(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['pipeline' => ['id' => 3]]);
        $attrs = ['name' => 'Old', 'is_default' => true];

        $result = $client->pipelines->update(3, $attrs, name: 'New');

        self::assertSame(['id' => 3], $result);
        self::assertSame('{"name":"New","is_default":true}', $http->lastRequest()->body);
        self::assertSame(['name' => 'Old', 'is_default' => true], $attrs);
        self::assertSame('PATCH', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/pipelines/3', $http->lastRequest()->url);
    }

    public function testOP_pipelines_delete_raises_validation_error_on_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['Default pipeline cannot be deleted']]);

        try {
            $client->pipelines->delete(3);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('Default pipeline cannot be deleted', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
    }

    public function testSuccessfulStatusWithMissingMarkerRaisesForEveryOperation(): void
    {
        $client = new TestClient();
        foreach (['pipelines'] as $resource) {
            foreach (['list', 'find', 'create', 'update', 'delete'] as $method) {
                $args = [];
                if (in_array($method, ['find', 'update', 'delete'], true)) {
                    $args[] = 2;
                }
                $client->http->json(200, ['errors' => ['invalid']]);
                try {
                    $client->{$resource}->{$method}(...$args);
                    self::fail("Missing error check for $resource $method");
                } catch (\Gist\Api\UnprocessableEntityError $error) {
                    self::assertSame(200, $error->status);
                    self::assertSame('invalid', $error->getMessage());
                }
            }
        }
    }
}
