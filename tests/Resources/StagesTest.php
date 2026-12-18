<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class StagesTest extends TestCase
{
    public function testRES_261_stages_list_requests_pipeline_stages_and_returns_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'stages' => [['id' => 1, 'name' => 'Qualified']],
            'pages' => (object) [],
        ]);

        $page = $client->stages->list(3);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Qualified']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_262_stages_list_rejects_null_and_dot_pipeline_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->stages->list(null);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pipeline_id is required', $exception->getMessage());
        }
        try {
            $client->stages->list('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pipeline_id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_263_stages_find_fetches_stage_by_id_and_unwraps_stage_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['stage' => ['id' => 7, 'name' => 'Qualified']]);

        $result = $client->stages->find(3, 7);

        self::assertSame(['id' => 7, 'name' => 'Qualified'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages/7', $request->url);
    }

    public function testRES_264_stages_find_rejects_null_and_dot_pipeline_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [[null, 7], 'pipeline_id is required'],
            [['.', 7], 'pipeline_id is invalid'],
            [[3, null], 'id is required'],
            [[3, '.'], 'id is invalid'],
        ];
        foreach ($cases as [$arguments, $message]) {
            try {
                $client->stages->find(...$arguments);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_265_stages_create_posts_attributes_under_pipeline_and_unwraps_stage_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['stage' => ['id' => 7, 'name' => 'Qualified']]);

        $result = $client->stages->create(3, name: 'Qualified');

        self::assertSame(['id' => 7, 'name' => 'Qualified'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages', $request->url);
        self::assertSame('{"name":"Qualified"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_266_stages_create_rejects_null_and_dot_pipeline_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->stages->create(null, name: 'Qualified');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pipeline_id is required', $exception->getMessage());
        }
        try {
            $client->stages->create('.', name: 'Qualified');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pipeline_id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_267_stages_update_patches_attributes_and_unwraps_stage_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['stage' => ['id' => 7, 'name' => 'Won']]);

        $result = $client->stages->update(3, 7, name: 'Won');

        self::assertSame(['id' => 7, 'name' => 'Won'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages/7', $request->url);
        self::assertSame('{"name":"Won"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_268_stages_update_rejects_null_and_dot_pipeline_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [null, 7, 'pipeline_id is required'],
            ['.', 7, 'pipeline_id is invalid'],
            [3, null, 'id is required'],
            [3, '.', 'id is invalid'],
        ];
        foreach ($cases as [$pipelineId, $id, $message]) {
            try {
                $client->stages->update($pipelineId, $id, name: 'Won');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_269_stages_delete_deletes_stage_by_id_and_unwraps_stage_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['stage' => ['id' => 7, 'deleted' => true]]);

        $result = $client->stages->delete(3, 7);

        self::assertSame(['id' => 7, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages/7', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_270_stages_delete_rejects_null_and_dot_pipeline_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [null, 7, 'pipeline_id is required'],
            ['.', 7, 'pipeline_id is invalid'],
            [3, null, 'id is required'],
            [3, '.', 'id is invalid'],
        ];
        foreach ($cases as [$pipelineId, $id, $message]) {
            try {
                $client->stages->delete($pipelineId, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_271_stages_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->stages->create(3, name: 'Qualified');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testOP_stages_create_merges_positional_and_named_attributes_without_mutating_input(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['stage' => ['id' => 7]]);
        $attrs = ['name' => 'Qualified', 'probability' => 50];

        $result = $client->stages->create(3, $attrs, probability: 75, position: 2);

        self::assertSame(['id' => 7], $result);
        self::assertSame(
            '{"name":"Qualified","probability":75,"position":2}',
            $http->lastRequest()->body,
        );
        self::assertSame(['name' => 'Qualified', 'probability' => 50], $attrs);
        self::assertSame('POST', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/pipelines/3/stages', $http->lastRequest()->url);
    }

    public function testOP_stages_find_percent_encodes_ids_in_paths(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['stage' => ['id' => '7 2']]);
        $http->json(200, ['stage' => ['id' => '7 2']]);
        $http->json(200, ['stage' => ['id' => '7 2']]);

        $client->stages->find('p/1', '7 2');
        self::assertSame('https://api.getgist.com/pipelines/p%2F1/stages/7%202', $http->lastRequest()->url);

        $client->stages->update('3', 's.2', name: 'Won');
        self::assertSame('https://api.getgist.com/pipelines/3/stages/s%2E2', $http->lastRequest()->url);

        $client->stages->delete('3', '7 2');
        self::assertSame('https://api.getgist.com/pipelines/3/stages/7%202', $http->lastRequest()->url);
        self::assertSame(3, $http->requestCount());
    }

    public function testOP_stages_update_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ["can't be changed on a won or lost stage"]]);

        try {
            $client->stages->update(3, 7, probability: 10);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame("can't be changed on a won or lost stage", $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
    }

    public function testSuccessfulStatusWithMissingMarkerRaisesForEveryOperation(): void
    {
        $client = new TestClient();
        foreach (['stages'] as $resource) {
            foreach (['list', 'find', 'create', 'update', 'delete'] as $method) {
                $args = [7];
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
