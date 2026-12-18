<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use PHPUnit\Framework\TestCase;

final class CompanyPropertiesTest extends TestCase
{
    public function testRES_064_company_properties_list_requests_properties_and_returns_a_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'company_properties' => [['id' => 1, 'name' => 'Industry']],
            'pages' => (object) [],
        ]);

        $page = $client->companyProperties->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Industry']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/company_properties', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_065_company_properties_create_posts_keyword_attributes_and_unwraps_company_property_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company_property' => ['id' => 9, 'name' => 'Industry']]);

        $result = $client->companyProperties->create(name: 'Industry');

        self::assertSame(['id' => 9, 'name' => 'Industry'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/company_properties', $request->url);
        self::assertSame('{"name":"Industry"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_066_company_properties_create_sends_same_body_for_positional_string_keyed_map(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company_property' => ['id' => 9, 'name' => 'Industry']]);

        $result = $client->companyProperties->create(['name' => 'Industry']);

        self::assertSame(['id' => 9, 'name' => 'Industry'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/company_properties', $http->lastRequest()->url);
        self::assertSame('{"name":"Industry"}', $http->lastRequest()->body);
    }

    public function testRES_067_company_properties_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->companyProperties->create(name: 'Industry');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testOP_company_properties_create_merges_attributes_kwargs_and_preserves_inputs(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company_property' => ['id' => 9, 'name' => 'Industry']]);
        $attrs = ['name' => 'Original', 'data_type' => 'string', 'description' => null];

        $result = $client->companyProperties->create($attrs, name: 'Industry');

        self::assertSame(['id' => 9, 'name' => 'Industry'], $result);
        self::assertSame(
            '{"name":"Industry","data_type":"string","description":null}',
            $http->lastRequest()->body,
        );
        self::assertSame(
            ['name' => 'Original', 'data_type' => 'string', 'description' => null],
            $attrs,
        );
    }

    public function testOP_company_properties_list_handles_missing_metadata_and_extra_body_keys(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'company_properties' => [['id' => 2, 'name' => 'Employees']],
            'total_count' => 1,
            'extra' => ['ignored' => true],
        ]);

        $page = $client->companyProperties->list();

        self::assertSame([['id' => 2, 'name' => 'Employees']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame('GET', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/company_properties', $http->lastRequest()->url);
    }

    public function testOP_company_properties_create_raises_validation_error_with_field_details(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(422, [
            'errors' => [['code' => 'field_error', 'message' => 'data_type is invalid', 'field' => 'data_type']],
        ]);

        try {
            $client->companyProperties->create(name: 'Industry', data_type: 'invalid');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('data_type is invalid', $exception->getMessage());
            self::assertSame(422, $exception->status);
            self::assertSame('field_error', $exception->apiCode);
            self::assertSame('data_type', $exception->errors[0]['field'] ?? null);
        }

        self::assertSame(1, $http->requestCount());
    }
}
