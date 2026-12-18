<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EcommerceCategoriesTest extends TestCase
{
    public function testRES_189_ecommerce_categories_find_fetches_category_and_unwraps_ecommerce_category_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_category' => ['id' => 2, 'name' => 'Sale']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 2, 'name' => 'Sale'], $client->ecommerce->categories->find(1, 2));
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/categories/2', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_190_ecommerce_categories_find_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $categories = $client->ecommerce->categories;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $categories->find($storeId, $id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_191_ecommerce_categories_find_percent_encodes_slashes_in_id(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_category' => ['id' => 'c/2']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 'c/2'], $client->ecommerce->categories->find(1, 'c/2'));
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/1/categories/c%2F2',
            $http->lastRequest()->url,
        );
    }

    public function testRES_192_ecommerce_categories_create_posts_attributes_and_unwraps_ecommerce_category_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_category' => ['id' => 2, 'name' => 'Sale']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->categories->create(1, name: 'Sale');

        self::assertSame(['id' => 2, 'name' => 'Sale'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/categories', $request->url);
        self::assertSame('{"name":"Sale"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_193_ecommerce_categories_create_rejects_null_and_dot_store_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $categories = $client->ecommerce->categories;

        $cases = [
            [null, 'store_id is required'],
            ['.', 'store_id is invalid'],
        ];
        foreach ($cases as [$value, $message]) {
            try {
                $categories->create($value, name: 'Sale');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testRES_194_ecommerce_categories_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        try {
            $client->ecommerce->categories->create(1, name: 'Sale');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('x', $exception->getMessage());
        }
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_195_ecommerce_categories_update_patches_attributes_and_unwraps_ecommerce_category_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_category' => ['id' => 2, 'name' => 'Clearance']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->ecommerce->categories->update(1, 2, name: 'Clearance');

        self::assertSame(['id' => 2, 'name' => 'Clearance'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/ecommerce/stores/1/categories/2', $request->url);
        self::assertSame('{"name":"Clearance"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_196_ecommerce_categories_update_rejects_null_and_dot_store_id_or_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $categories = $client->ecommerce->categories;

        $cases = [
            [null, 2, 'store_id is required'],
            ['.', 2, 'store_id is invalid'],
            [1, null, 'id is required'],
            [1, '.', 'id is invalid'],
        ];
        foreach ($cases as [$storeId, $id, $message]) {
            try {
                $categories->update($storeId, $id, name: 'Clearance');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_ecommerce_categories_find(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_category' => ['id' => 5], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['missing marker']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(['id' => 5], $client->ecommerce->categories->find('s.1', 'c.2'));
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2E1/categories/c%2E2',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->categories->find(1, 2);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('missing marker', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testOP_ecommerce_categories_create(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(201, ['ecommerce_category' => ['id' => 2], 'errors' => ['ignored']]);
        $client = new TestClient('tok', http: $http);
        $attrs = ['category_id' => 'c-1', 'name' => 'Sale'];

        self::assertSame(
            ['id' => 2],
            $client->ecommerce->categories->create('s/1', $attrs, name: 'Clearance'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/categories',
            $http->lastRequest()->url,
        );
        self::assertSame('{"category_id":"c-1","name":"Clearance"}', $http->lastRequest()->body);
        self::assertSame(['category_id' => 'c-1', 'name' => 'Sale'], $attrs);
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_ecommerce_categories_update(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['ecommerce_category' => ['id' => 'c/2'], 'errors' => ['ignored']]);
        $http->json(200, ['errors' => ['bad']]);
        $client = new TestClient('tok', http: $http);

        self::assertSame(
            ['id' => 'c/2'],
            $client->ecommerce->categories->update('s/1', 'c/2', name: 'Clearance'),
        );
        self::assertSame(
            'https://api.getgist.com/ecommerce/stores/s%2F1/categories/c%2F2',
            $http->lastRequest()->url,
        );
        try {
            $client->ecommerce->categories->update(1, 2, name: 'Clearance');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('bad', $exception->getMessage());
        }
        self::assertSame(2, $http->requestCount());
    }
}
