<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\RateLimitError;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\Harness;
use Gist\Api\Tests\Support\ScriptedHttpClient;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TransportCoreTest extends TestCase
{
    private const ERROR_FIXTURE = '{"errors":["Something went wrong. Please try again later."]}';

    public function testCORE_023_contacts_create_raises_on_http_200_errors_body_with_first_message(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->contacts->create(email: 'a@example.com');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
            self::assertSame([], $error->errors);
            self::assertSame(self::ERROR_FIXTURE, $error->body);
            self::assertSame([], $client->pauses);
            self::assertSame(1, $http->requestCount());
            $request = $http->lastRequest();
            self::assertSame('POST', $request->method);
            self::assertSame('https://api.getgist.com/contacts', $request->url);
            self::assertSame('{"email":"a@example.com"}', $request->body);
        }
    }

    public function testCORE_024_contacts_batch_create_raises_on_http_200_errors_body(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        $this->expectException(UnprocessableEntityError::class);
        $this->expectExceptionMessage('Something went wrong. Please try again later.');

        try {
            $client->contacts->batchCreate(contacts: [['email' => 'a@example.com']]);
        } finally {
            self::assertSame(1, $http->requestCount());
            self::assertSame('{"contacts":[{"email":"a@example.com"}]}', $http->lastRequest()->body);
        }
    }

    public function testCORE_025_conversations_tag_raises_generic_message_for_bare_number_errors(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '{"errors":[422]}');
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->conversations->tag(7, tags: 'a,b', message_id: 1);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('The API returned errors with HTTP 200', $error->getMessage());
        }
    }

    public function testCORE_026_http_200_structured_errors_keep_entries_and_extract_code_and_message(): void
    {
        $body = '{"errors":[{"code":"invalid","message":"Name is invalid"}]}';
        $http = new ScriptedHttpClient();
        $http->raw(200, $body);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->conversations->create(body: 'hi');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('Name is invalid', $error->getMessage());
            self::assertSame('invalid', $error->apiCode);
            self::assertSame([['code' => 'invalid', 'message' => 'Name is invalid']], $error->errors);
        }
    }

    public function testCORE_027_present_envelope_wins_over_errors_key_on_http_200(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '{"contact":{"id":5},"errors":["ignored"]}');
        $client = new TestClient('tok', http: $http);

        $result = $client->contacts->find(5);

        self::assertSame(['id' => 5], $result);
    }

    public function testCORE_028_empty_errors_list_does_not_raise_on_http_200(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '{"errors":[]}');
        $client = new TestClient('tok', http: $http);

        $result = $client->contacts->find(5);

        self::assertSame(['errors' => []], $result);
    }

    public function testCORE_029_methods_without_expected_key_leave_errors_alone_batch_status(): void
    {
        $body = ['status' => 'completed', 'errors' => [['email' => 'bad', 'message' => 'Invalid email']]];
        $http = new ScriptedHttpClient();
        $http->json(200, $body);
        $client = new TestClient('tok', http: $http);

        $result = $client->contacts->batchStatus('b1');

        self::assertSame($body, $result);
    }

    public function testCORE_030_subscribe_calls_leave_errors_alone(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, ['errors' => ['x']]);
        $client = new TestClient('tok', http: $http);

        $result = $client->campaigns->subscribe(3, email: 'a@example.com');

        self::assertSame(['errors' => ['x']], $result);
        self::assertSame('{"email":"a@example.com","id":3}', $http->lastRequest()->body);
    }

    public function testCORE_031_list_call_raises_when_records_key_is_missing_and_http_200_has_errors(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', http: $http);

        $this->expectException(UnprocessableEntityError::class);

        $client->contacts->list();
    }

    public function testCORE_032_following_next_page_link_that_returns_http_200_errors_raises(): void
    {
        $http = new ScriptedHttpClient();
        $http->json(200, [
            'contacts' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/contacts?page=2'],
        ]);
        $http->raw(200, self::ERROR_FIXTURE);
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', http: $http);
        $page = $client->contacts->list();

        try {
            $page->nextPage();
            self::fail('Expected UnprocessableEntityError from nextPage');
        } catch (UnprocessableEntityError) {
            self::addToAssertionCount(1);
        }

        try {
            iterator_to_array($page->autoPagingIter(), false);
            self::fail('Expected UnprocessableEntityError from automatic iteration');
        } catch (UnprocessableEntityError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(3, $http->requestCount());
    }

    public function testCORE_033_http_200_errors_are_not_retried_even_on_get(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->contacts->find(5);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError) {
            self::assertSame(1, $http->requestCount());
            self::assertSame([], $client->pauses);
        }
    }

    public function testCORE_034_patch_and_delete_helpers_raise_on_http_200_errors(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->conversations->update(7, state: 'closed');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError) {
            self::addToAssertionCount(1);
        }
        try {
            $client->tags->delete(3);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError) {
            self::addToAssertionCount(1);
        }
        self::assertSame(2, $http->requestCount());
    }

    public function testCORE_035_top_level_string_errors_value_raises_with_that_string_as_message(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '{"errors":"Invalid email"}');
        $client = new TestClient('tok', http: $http);

        try {
            $client->contacts->find(5);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('Invalid email', $error->getMessage());
        }
    }

    public function testCORE_036_non_empty_errors_object_raises_with_generic_http_200_message(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '{"errors":{"email":["is invalid"]}}');
        $client = new TestClient('tok', http: $http);

        try {
            $client->contacts->find(5);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('The API returned errors with HTTP 200', $error->getMessage());
            self::assertSame([], $error->errors);
        }
    }

    public function testCORE_037_non_triggering_errors_values_are_returned_unchanged(): void
    {
        foreach ([0, true, ' '] as $value) {
            $http = new ScriptedHttpClient();
            $http->json(200, ['errors' => $value]);
            $client = new TestClient('tok', http: $http);

            $result = $client->contacts->find(5);

            self::assertSame(['errors' => $value], $result);
        }
    }

    public function testCORE_038_non_object_http_200_bodies_are_returned_unchanged(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, '[1]');
        $client = new TestClient('tok', http: $http);

        $result = $client->contacts->find(5);

        self::assertSame([1], $result);
    }

    public function testCORE_039_http_200_errors_are_not_retried_on_post(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->contacts->create(email: 'a@example.com');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError) {
            self::assertSame(1, $http->requestCount());
            self::assertSame([], $client->pauses);
        }
    }

    public function testCORE_040_http_200_errors_error_is_an_api_error(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(200, self::ERROR_FIXTURE);
        $client = new TestClient('tok', http: $http);

        try {
            $client->contacts->find(5);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertInstanceOf(UnprocessableEntityError::class, $error);
        }
    }

    public function testCORE_092_transport_representation_hides_access_token(): void
    {
        $harness = new Harness(accessToken: 'tok');
        $string = (string) $harness->transport;
        $dump = print_r($harness->transport, true);

        self::assertStringContainsString('https://api.getgist.com', $string);
        self::assertStringNotContainsString('tok', $string);
        self::assertStringContainsString('https://api.getgist.com', $dump);
        self::assertStringNotContainsString('tok', $dump);
    }

    public function testCORE_093_transport_request_sends_standard_headers_and_no_content_type_on_get(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['teams' => []]);

        $result = $harness->transport->request('GET', '/teams');

        self::assertSame(['teams' => []], $result);
        self::assertSame(1, $harness->http->requestCount());
        $request = $harness->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertSame('gist-api-php/1.0.0 php/' . PHP_VERSION, $request->headers['User-Agent'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
        self::assertStringNotContainsString('tok', print_r($request, true));
    }

    public function testCORE_094_transport_request_drops_null_query_values(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '{}');

        $result = $harness->transport->request('GET', '/contacts', [
            'page' => 2,
            'per_page' => 10,
            'skip' => null,
        ]);

        self::assertSame([], $result);
        self::assertSame(1, $harness->http->requestCount());
        self::assertSame(
            'https://api.getgist.com/contacts?page=2&per_page=10',
            $harness->http->lastRequest()->url,
        );
    }

    public function testCORE_095_transport_request_form_encodes_special_query_characters(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '{}');

        $result = $harness->transport->request('GET', '/contacts', ['email' => 'a+b@example.com']);

        self::assertSame([], $result);
        self::assertSame(
            'https://api.getgist.com/contacts?email=a%2Bb%40example.com',
            $harness->http->lastRequest()->url,
        );
    }

    public function testCORE_096_transport_request_merges_new_query_parameters_with_query_in_path(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '{}');

        $result = $harness->transport->request(
            'GET',
            '/contacts?status=active',
            ['page' => 2, 'q' => null],
        );

        self::assertSame([], $result);
        self::assertSame(
            'https://api.getgist.com/contacts?status=active&page=2',
            $harness->http->lastRequest()->url,
        );
    }

    public function testCORE_097_transport_request_sends_json_body_with_content_type_on_post(): void
    {
        $harness = new Harness();
        $harness->http->json(201, ['contact' => ['id' => 7]]);

        $result = $harness->transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);

        self::assertSame(['contact' => ['id' => 7]], $result);
        self::assertSame(1, $harness->http->requestCount());
        $request = $harness->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('{"email":"a@example.com"}', $request->body);
    }

    public function testCORE_098_transport_request_sends_json_body_on_patch(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['contact' => ['id' => 7]]);

        $result = $harness->transport->request('PATCH', '/contacts/7', body: ['name' => 'Ada']);

        self::assertSame(['contact' => ['id' => 7]], $result);
        $request = $harness->http->lastRequest();
        self::assertSame('PATCH', $request->method);
        self::assertSame('{"name":"Ada"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testCORE_099_transport_request_sends_json_body_on_delete_and_returns_null_for_empty_response(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '');

        $result = $harness->transport->request('DELETE', '/contacts', body: ['ids' => [1, 2]]);

        self::assertNull($result);
        $request = $harness->http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('{"ids":[1,2]}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testCORE_100_transport_request_returns_null_for_empty_or_whitespace_only_2xx_bodies(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '');
        $harness->http->raw(204, " \n ");

        self::assertNull($harness->transport->request('GET', '/empty'));
        self::assertNull($harness->transport->request('GET', '/blank'));
    }

    public function testCORE_101_transport_request_raises_api_error_for_invalid_json_in_2xx_response(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->http->raw(200, '<html>', ['X-Trace' => 'abc']);

        try {
            $harness->transport->request('GET', '/html');
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame('Invalid JSON in response (HTTP 200)', $error->getMessage());
            self::assertSame(200, $error->status);
            self::assertSame(['x-trace' => 'abc'], $error->headers);
            self::assertSame('<html>', $error->body);
            self::assertSame([], $error->errors);
            self::assertNull($error->apiCode);
            self::assertSame(1, $harness->http->requestCount());
            self::assertSame([], $harness->pauses);
        }
    }

    public function testCORE_102_transport_request_raises_mapped_error_for_non_2xx_response(): void
    {
        $harness = new Harness();
        $harness->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'message' => 'Team not found',
                'field' => null,
                'value' => null,
            ]],
        ]);

        try {
            $harness->transport->request('GET', '/teams/9');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame('Team not found', $error->getMessage());
            self::assertSame([[
                'code' => 'not_found',
                'message' => 'Team not found',
                'field' => null,
                'value' => null,
            ]], $error->errors);
            self::assertSame([], $harness->pauses);
        }
    }

    public function testCORE_103_get_link_requests_foreign_host_link_against_base_url_only(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['teams' => [['id' => 2]]]);

        $result = $harness->transport->getLink('https://evil.example/teams?page=2');

        self::assertSame(['teams' => [['id' => 2]]], $result);
        self::assertSame(1, $harness->http->requestCount());
        self::assertSame('https://api.getgist.com/teams?page=2', $harness->http->lastRequest()->url);
    }

    public function testCORE_104_get_link_strips_base_url_path_prefix_from_link_path(): void
    {
        $harness = new Harness(baseUrl: 'https://x.test/api');
        $harness->http->json(200, ['teams' => [['id' => 2]]]);

        $result = $harness->transport->getLink('https://x.test/api/teams?page=2');

        self::assertSame(['teams' => [['id' => 2]]], $result);
        self::assertSame(1, $harness->http->requestCount());
        self::assertSame('https://x.test/api/teams?page=2', $harness->http->lastRequest()->url);
    }

    public function testCORE_105_page_request_sends_json_body_with_post(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, '{"conversations":[]}');

        $result = $harness->transport->followLink(
            'https://api.getgist.com/conversations/search?page=2',
            'POST',
            ['filter_query' => []],
            'conversations',
        );

        self::assertSame(['conversations' => []], $result);
        self::assertSame(1, $harness->http->requestCount());
        $request = $harness->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/conversations/search?page=2', $request->url);
        self::assertSame('{"filter_query":[]}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testCORE_106_post_retries_a_429_after_one_pause(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->http->raw(429, '{"message":"Slow down"}');
        $harness->http->raw(200, '{"ok":true}');

        $result = $harness->transport->request('POST', '/contacts', body: ['email' => 'a@example.com']);

        self::assertSame(['ok' => true], $result);
        self::assertSame([1.0], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('{"email":"a@example.com"}', $harness->http->requests()[0]->body);
        self::assertSame($harness->http->requests()[0]->body, $harness->http->requests()[1]->body);
    }

    public function testCORE_107_429_with_reset_header_waits_until_reset_at(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->now = 1_800_000_000.0;
        $harness->http->raw(429, '{"message":"Slow down"}', ['X-RateLimit-Reset' => '1800000005']);
        $harness->http->raw(200, '{}');

        $harness->transport->request('GET', '/contacts');

        self::assertCount(1, $harness->pauses);
        self::assertSame(5.0, $harness->pauses[0]);
    }

    public function testCORE_108_429_reset_wait_is_clamped_to_at_most_10_seconds(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->now = 1_800_000_000.0;
        $harness->http->raw(429, '{"message":"Slow down"}', ['X-RateLimit-Reset' => '1800000060']);
        $harness->http->raw(200, '{}');

        $harness->transport->request('GET', '/contacts');

        self::assertSame([10.0], $harness->pauses);
    }

    public function testCORE_109_429_reset_in_past_uses_headerless_fallback(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->now = 1_800_000_000.0;
        $harness->http->raw(429, '{"message":"Slow down"}', ['X-RateLimit-Reset' => '1799999970']);
        $harness->http->raw(200, '{}');

        $harness->transport->request('GET', '/contacts');

        self::assertSame([1.0], $harness->pauses);
    }

    public function testCORE_110_connection_backoff_is_capped_at_10_seconds(): void
    {
        $http = new ScriptedHttpClient();
        for ($i = 0; $i < 7; $i++) {
            $http->failWith('connect', 'connect_timeout', new RuntimeException('connection timeout'));
        }
        $client = new TestClient('tok', maxRetries: 6, http: $http);
        $client->jitterFraction = 1.0;

        try {
            $client->teams->list();
            self::fail('Expected ConnectionError');
        } catch (ConnectionError) {
            self::assertSame([0.625, 1.25, 2.5, 5.0, 10.0, 10.0], $client->pauses);
            self::assertCount(6, $client->pauses);
            foreach ($client->pauses as $pause) {
                self::assertLessThanOrEqual(10.0, $pause);
            }
            self::assertSame(10.0, $client->pauses[5]);
            self::assertSame(7, $http->requestCount());
        }
    }

    public function testCORE_111_429_without_reset_uses_exponential_backoff(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->http->raw(429, '{"message":"Slow down"}');
        $harness->http->raw(429, '{"message":"Slow down"}');
        $harness->http->raw(200, '{}');

        $harness->transport->request('GET', '/contacts');

        self::assertSame([1.0, 2.0], $harness->pauses);
        self::assertSame(3, $harness->http->requestCount());
    }

    public function testCORE_112_get_retries_503_and_succeeds(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $harness->http->raw(503, '{"status":"error","errors":"Unavailable"}');
        $harness->http->raw(200, '{"teams":[]}');

        $result = $harness->transport->request('GET', '/teams');

        self::assertSame(['teams' => []], $result);
        self::assertSame([0.625], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
    }

    public function testCORE_113_get_retries_502_503_and_504_with_same_backoff(): void
    {
        $pauses = [];
        foreach ([502, 503, 504] as $status) {
            $harness = new Harness(maxRetries: 2);
            $harness->jitterFraction = 1.0;
            $harness->http->raw($status, '');
            $harness->http->raw(200, '{}');

            self::assertSame([], $harness->transport->request('GET', '/retry-' . $status));
            self::assertSame([0.625], $harness->pauses);
            $pauses[] = $harness->pauses[0];
        }
        self::assertSame([0.625, 0.625, 0.625], $pauses);
    }

    public function testCORE_114_post_does_not_retry_503(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->http->raw(503, '{"status":"error","errors":"Unavailable"}');

        try {
            $harness->transport->request('POST', '/contacts', body: []);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_115_get_retries_read_timeout_and_succeeds(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $cause = new RuntimeException('read timeout');
        $harness->http->fail(TransportFailure::readTimeout($cause));
        $harness->http->json(200, ['teams' => []]);

        $result = $harness->transport->request('GET', '/teams');

        self::assertSame(['teams' => []], $result);
        self::assertSame([0.625], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
    }

    public function testCORE_116_post_raises_connection_error_immediately_for_read_timeout(): void
    {
        $harness = new Harness(maxRetries: 2);
        $cause = new RuntimeException('read timed out');
        $harness->http->fail(TransportFailure::readTimeout($cause));

        try {
            $harness->transport->request('POST', '/contacts', body: []);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertSame($cause, $error->cause);
            self::assertSame('read timeout: read timed out', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_117_post_retries_connection_timeout_during_connect(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $harness->http->failWith('connect', 'connect_timeout', new RuntimeException('connect timeout'));
        $harness->http->json(200, ['ok' => true]);

        $result = $harness->transport->request('POST', '/contacts', body: []);

        self::assertSame(['ok' => true], $result);
        self::assertSame([0.625], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('{}', $harness->http->requests()[0]->body);
        self::assertSame('{}', $harness->http->requests()[1]->body);
    }

    public function testCORE_118_ssl_certificate_verification_failure_during_connect_is_not_retried(): void
    {
        $harness = new Harness(maxRetries: 2);
        $cause = new RuntimeException('certificate verify failed');
        $harness->http->fail(TransportFailure::tls($cause, 'connect'));

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertSame('TLS error: certificate verify failed', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_119_post_retries_connect_phase_host_unreachable_error(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $harness->http->failWith('connect', 'host_unreachable', new RuntimeException('host unreachable error'));
        $harness->http->json(200, ['ok' => true]);

        $result = $harness->transport->request('POST', '/contacts', body: []);

        self::assertSame(['ok' => true], $result);
        self::assertSame([0.625], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
    }

    public function testCORE_120_post_raises_connection_error_immediately_for_request_phase_host_unreachable(): void
    {
        $harness = new Harness(maxRetries: 2);
        $cause = new RuntimeException('host unreachable error');
        $harness->http->fail(TransportFailure::hostUnreachable($cause, 'request'));

        try {
            $harness->transport->request('POST', '/contacts', body: []);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertSame('host unreachable error: host unreachable error', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_121_malformed_http_response_error_during_request_is_wrapped_as_connection_error(): void
    {
        $harness = new Harness(maxRetries: 2);
        $cause = new RuntimeException('bad response');
        $harness->http->failWith('request', 'transport', $cause);

        try {
            $harness->transport->request('POST', '/contacts', body: []);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertStringContainsString('bad response', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_122_decompression_error_during_request_is_wrapped_as_connection_error(): void
    {
        $harness = new Harness(maxRetries: 2);
        $cause = new RuntimeException('data error');
        $harness->http->failWith('request', 'transport', $cause);

        try {
            $harness->transport->request('POST', '/contacts', body: []);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertStringContainsString('data error', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_123_binary_2xx_body_with_invalid_utf8_bytes_is_scrubbed(): void
    {
        $harness = new Harness();
        $harness->http->raw(200, "{\"teams\":[{\"name\":\"a\xffb\"}]}");

        $result = $harness->transport->request('GET', '/teams');

        self::assertIsArray($result);
        $teams = $result['teams'] ?? null;
        self::assertIsArray($teams);
        self::assertIsArray($teams[0] ?? null);
        $name = $teams[0]['name'] ?? null;
        self::assertIsString($name);
        self::assertSame(1, preg_match('//u', $name));
    }

    public function testCORE_125_get_retries_tls_error_during_request(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $harness->http->fail(TransportFailure::tls(new RuntimeException('unexpected eof'), 'request'));
        $harness->http->json(200, ['teams' => []]);

        $result = $harness->transport->request('GET', '/teams');

        self::assertSame(['teams' => []], $result);
        self::assertSame([0.625], $harness->pauses);
        self::assertSame(2, $harness->http->requestCount());
    }

    public function testCORE_126_max_retries_0_never_pauses_or_retries(): void
    {
        $harness = new Harness(maxRetries: 0);
        $harness->http->raw(503, '');

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ServerError');
        } catch (ServerError) {
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_127_exhausted_retries_raise_last_error_after_max_retries_plus_one_requests(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        for ($i = 0; $i < 3; $i++) {
            $harness->http->raw(503, '{"status":"error","errors":"Still unavailable"}');
        }

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame('Still unavailable', $error->getMessage());
            self::assertSame([0.625, 1.25], $harness->pauses);
            self::assertSame(3, $harness->http->requestCount());
        }
    }

    public function testCORE_128_exhausted_retries_wrap_last_network_error(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $causes = [
            new RuntimeException('timeout 1'),
            new RuntimeException('timeout 2'),
            new RuntimeException('timeout 3'),
        ];
        foreach ($causes as $cause) {
            $harness->http->fail(TransportFailure::readTimeout($cause));
        }

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($causes[2], $error->getPrevious());
            self::assertSame('read timeout: timeout 3', $error->getMessage());
            self::assertSame([0.625, 1.25], $harness->pauses);
            self::assertSame(3, $harness->http->requestCount());
        }
    }

    public function testCORE_129_get_does_not_retry_500(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->http->raw(500, '{"error":"Something went wrong"}');

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame('Something went wrong', $error->getMessage());
            self::assertSame([], $harness->pauses);
            self::assertSame(1, $harness->http->requestCount());
        }
    }

    public function testCORE_130_timeout_is_wrapped_as_connection_error_with_cause(): void
    {
        $harness = new Harness(maxRetries: 2);
        $harness->jitterFraction = 1.0;
        $causes = [];
        for ($i = 0; $i < 3; $i++) {
            $cause = new RuntimeException('connection timeout');
            $causes[] = $cause;
            $harness->http->fail(TransportFailure::connectTimeout($cause));
        }

        try {
            $harness->transport->request('GET', '/teams');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($causes[2], $error->getPrevious());
            self::assertSame([0.625, 1.25], $harness->pauses);
            self::assertSame(3, $harness->http->requestCount());
        }
    }

    public function testExhausted429RetriesRaiseLastError(): void
    {
        $http = new ScriptedHttpClient();
        $http->raw(429, '{"message":"first rate limit"}');
        $http->raw(429, '{"message":"second rate limit"}');
        $http->raw(429, '{"message":"last rate limit"}');
        $client = new TestClient('tok', maxRetries: 2, http: $http);

        try {
            $client->contacts->list();
            self::fail('Expected RateLimitError');
        } catch (RateLimitError $error) {
            self::assertSame(429, $error->status);
            self::assertSame('last rate limit', $error->getMessage());
            self::assertSame([1.0, 2.0], $client->pauses);
            self::assertSame(3, $http->requestCount());
        }
    }

    public function testPatchAndDeleteDoNotRetry503Or504(): void
    {
        foreach ([503, 504] as $status) {
            $http = new ScriptedHttpClient();
            for ($i = 0; $i < 3; $i++) {
                $http->raw($status, '{"status":"error","errors":"Unavailable"}');
            }
            $client = new TestClient('tok', maxRetries: 2, http: $http);

            try {
                $client->conversations->update(7, state: 'closed');
                self::fail('Expected ServerError for PATCH ' . $status);
            } catch (ServerError $error) {
                self::assertSame($status, $error->status);
                self::assertSame('Unavailable', $error->getMessage());
            }
            self::assertSame([], $client->pauses);
            self::assertSame(1, $http->requestCount());
            $request = $http->lastRequest();
            self::assertSame('PATCH', $request->method);
            self::assertSame('https://api.getgist.com/conversations/7', $request->url);
            self::assertSame('{"state":"closed"}', $request->body);

            $http = new ScriptedHttpClient();
            for ($i = 0; $i < 3; $i++) {
                $http->raw($status, '{"status":"error","errors":"Unavailable"}');
            }
            $client = new TestClient('tok', maxRetries: 2, http: $http);

            try {
                $client->tags->delete(3);
                self::fail('Expected ServerError for DELETE ' . $status);
            } catch (ServerError $error) {
                self::assertSame($status, $error->status);
                self::assertSame('Unavailable', $error->getMessage());
            }
            self::assertSame([], $client->pauses);
            self::assertSame(1, $http->requestCount());
            $request = $http->lastRequest();
            self::assertSame('DELETE', $request->method);
            self::assertSame('https://api.getgist.com/tags/3', $request->url);
            self::assertNull($request->body);
        }
    }
}
