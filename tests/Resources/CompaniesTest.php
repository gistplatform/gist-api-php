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

final class CompaniesTest extends TestCase
{
    public function testRES_045_companies_list_rejects_single_record_lookup_fields_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->companies->list(['external_id' => 'ext-1']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'external_id looks up one record; use companies.find_by',
                $exception->getMessage(),
            );
        }

        try {
            $client->companies->list(['domain' => 'acme.com', 'page' => 2]);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'domain looks up one record; use companies.find_by',
                $exception->getMessage(),
            );
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_046_companies_list_requests_query_params_and_returns_a_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'companies' => [['id' => 1, 'name' => 'Acme']],
            'pages' => (object) [],
        ]);

        $page = $client->companies->list(['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Acme']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies?page=2&per_page=10', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_047_companies_find_fetches_by_id_and_unwraps_company_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 5, 'name' => 'Acme']]);

        $result = $client->companies->find(5);

        self::assertSame(['id' => 5, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies/5', $request->url);
    }

    public function testRES_048_companies_find_rejects_null_and_blank_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach ([null, ''] as $id) {
            try {
                $client->companies->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_049_companies_find_rejects_dot_path_ids_before_io(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach (['.', '..'] as $id) {
            try {
                $client->companies->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_050_companies_find_by_raises_not_found_when_no_company_matches(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(404, [
            'errors' => [['code' => 'not_found', 'message' => "Couldn't find Company"]],
        ]);

        try {
            $client->companies->findBy(externalId: 'missing');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $exception) {
            self::assertSame("Couldn't find Company", $exception->getMessage());
            self::assertSame(404, $exception->status);
            self::assertSame('not_found', $exception->apiCode);
        }

        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies?external_id=missing', $request->url);
    }

    public function testRES_051_companies_find_by_finds_company_by_external_id(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 7, 'external_id' => 'ext-1']]);

        $result = $client->companies->findBy(externalId: 'ext-1');

        self::assertSame(['id' => 7, 'external_id' => 'ext-1'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies?external_id=ext-1', $request->url);
    }

    public function testRES_052_companies_find_by_finds_company_by_percent_encoded_domain(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 7, 'domain' => 'acme+test.com']]);

        $result = $client->companies->findBy(domain: 'acme+test.com');

        self::assertSame(['id' => 7, 'domain' => 'acme+test.com'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame(
            'https://api.getgist.com/companies?domain=acme%2Btest.com',
            $http->lastRequest()->url,
        );
    }

    public function testRES_053_companies_find_by_requires_exactly_one_of_external_id_or_domain(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        try {
            $client->companies->findBy();
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pass exactly one of external_id or domain', $exception->getMessage());
        }

        try {
            $client->companies->findBy(externalId: 'ext-1', domain: 'acme.com');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pass exactly one of external_id or domain', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_054_companies_find_by_rejects_present_but_blank_identifiers(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        $cases = [
            [['externalId' => ''], 'external_id must not be blank'],
            [['externalId' => ' ', 'domain' => 'acme.com'], 'external_id must not be blank'],
            [['domain' => '  '], 'domain must not be blank'],
            [['externalId' => 'ext-1', 'domain' => ''], 'domain must not be blank'],
        ];
        foreach ($cases as [$arguments, $message]) {
            try {
                $client->companies->findBy(...$arguments);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_055_companies_create_posts_keyword_attributes_and_unwraps_company_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company' => ['id' => 9, 'name' => 'Acme']]);

        $result = $client->companies->create(name: 'Acme');

        self::assertSame(['id' => 9, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/companies', $request->url);
        self::assertSame('{"name":"Acme"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_056_companies_create_sends_same_body_for_positional_string_keyed_map(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company' => ['id' => 9, 'name' => 'Acme']]);

        $result = $client->companies->create(['name' => 'Acme']);

        self::assertSame(['id' => 9, 'name' => 'Acme'], $result);
        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/companies', $http->lastRequest()->url);
        self::assertSame('{"name":"Acme"}', $http->lastRequest()->body);
    }

    public function testRES_057_companies_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['errors' => ['x']]);

        try {
            $client->companies->create(name: 'Acme');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame('x', $exception->getMessage());
            self::assertSame(200, $exception->status);
        }

        self::assertSame(1, $http->requestCount());
        self::assertSame('POST', $http->lastRequest()->method);
    }

    public function testRES_058_companies_update_patches_json_attributes_and_unwraps_company_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 5, 'name' => 'Renamed']]);

        $result = $client->companies->update(5, name: 'Renamed');

        self::assertSame(['id' => 5, 'name' => 'Renamed'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/companies/5', $request->url);
        self::assertSame('{"name":"Renamed"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_059_companies_update_rejects_null_blank_and_dot_path_ids(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach ([null, ''] as $id) {
            try {
                $client->companies->update($id, name: 'A');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }
        try {
            $client->companies->update('.', name: 'A');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_060_companies_delete_deletes_company_by_id_and_unwraps_company_envelope(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 5, 'deleted' => true]]);

        $result = $client->companies->delete(5);

        self::assertSame(['id' => 5, 'deleted' => true], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('https://api.getgist.com/companies/5', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_061_companies_delete_rejects_null_blank_and_dot_path_ids(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach ([null, ''] as $id) {
            try {
                $client->companies->delete($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }
        try {
            $client->companies->delete('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testRES_062_companies_contacts_fetches_company_contacts_with_query_params_as_list(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'contacts' => [['id' => 11, 'email' => 'a@example.com']],
            'pages' => (object) [],
        ]);

        $page = $client->companies->contacts(5, ['page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 11, 'email' => 'a@example.com']], $page->toArray());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/companies/5/contacts?page=2', $request->url);
    }

    public function testRES_063_companies_contacts_rejects_null_blank_and_dot_company_ids(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);

        foreach ([null, ''] as $id) {
            try {
                $client->companies->contacts($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage());
            }
        }
        try {
            $client->companies->contacts('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }

        self::assertSame(0, $http->requestCount());
    }

    public function testOP_companies_create_merges_positional_and_named_attributes_preserving_shapes(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(201, ['company' => ['id' => 1]]);
        $attrs = [
            'name' => 'A',
            'custom_properties' => [],
            'unknown' => ['nested' => true],
            'owner_id' => null,
        ];

        $result = $client->companies->create($attrs, name: 'Acme');

        self::assertSame(['id' => 1], $result);
        self::assertSame(
            '{"name":"Acme","custom_properties":{},"unknown":{"nested":true},"owner_id":null}',
            $http->lastRequest()->body,
        );
        self::assertSame([
            'name' => 'A',
            'custom_properties' => [],
            'unknown' => ['nested' => true],
            'owner_id' => null,
        ], $attrs);
    }

    public function testOP_companies_update_sends_patch_and_preserves_nested_maps(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'company' => ['id' => 5, 'custom_properties' => ['industry' => 'Tech']],
        ]);
        $attrs = ['custom_properties' => ['industry' => 'Tech']];

        $result = $client->companies->update(5, $attrs, name: 'Renamed');

        self::assertSame(['id' => 5, 'custom_properties' => ['industry' => 'Tech']], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('https://api.getgist.com/companies/5', $request->url);
        self::assertSame(
            '{"custom_properties":{"industry":"Tech"},"name":"Renamed"}',
            $request->body,
        );
        self::assertSame(['custom_properties' => ['industry' => 'Tech']], $attrs);
    }

    public function testOP_companies_findBy_accepts_positional_identifiers_and_rejects_wrong_types(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, ['company' => ['id' => 7, 'external_id' => 'ext-1']]);

        $result = $client->companies->findBy('ext-1');

        self::assertSame(['id' => 7, 'external_id' => 'ext-1'], $result);
        self::assertSame('https://api.getgist.com/companies?external_id=ext-1', $http->lastRequest()->url);

        try {
            $client->companies->findBy(externalId: true);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(1, $http->requestCount());
    }

    public function testOP_companies_list_follows_next_page_and_keeps_records_key(): void
    {
        $http = new ScriptedHttpClient();
        $client = new TestClient('tok', http: $http);
        $http->json(200, [
            'companies' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/companies?page=2'],
        ]);
        $http->json(200, ['companies' => [['id' => 2]], 'pages' => (object) []]);

        $page = $client->companies->list(['page' => 1]);

        self::assertTrue($page->hasNextPage());
        $next = $page->nextPage();
        self::assertNotNull($next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $http->requestCount());
        self::assertSame('GET', $http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/companies?page=2', $http->lastRequest()->url);
    }

    public function testNumericDomainIsRejectedLocally(): void
    {
        $client = new TestClient();
        $this->expectException(TypeError::class);
        try {
            $client->companies->findBy(domain: 5);
        } finally {
            self::assertSame(0, $client->http->requestCount());
        }
    }
}
