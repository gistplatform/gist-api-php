<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\Insights;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class InsightsTest extends TestCase
{
    public function testRES_389_insights_list_sends_filters_and_paging_and_returns_an_insights_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/insights?q=Export+report&origin=external'
            . '&source_name=Support+call&kind=asked&idea_id=7&page=2&per_page=20';
        $pages = ['first' => $url, 'last' => $url];
        $insight = $this->externalInsight();
        $client->http->json(200, [
            'insights' => [$insight],
            'total_count' => 1,
            'pages' => $pages,
        ]);

        $page = $client->insights->list([
            'q' => 'Export report',
            'origin' => 'external',
            'source_name' => 'Support call',
            'kind' => 'asked',
            'idea_id' => 7,
            'page' => 2,
            'per_page' => 20,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$insight], $page->toArray());
        self::assertSame($pages, $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertFalse(property_exists($page, 'total_count'));
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_390_insights_list_applies_date_filters_across_next_page_and_keeps_total_count_on_wire(): void
    {
        $client = new TestClient();
        $firstUrl = 'https://api.getgist.com/insights?from=2026-01-01&to=2026-02-01&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/insights?from=2026-01-01&to=2026-02-01&page=2&per_page=1';
        $insight = $this->externalInsight();
        $second = $this->secondInsight();
        $pages = ['first' => $firstUrl, 'next' => $nextUrl, 'last' => $nextUrl];
        $client->http->json(200, [
            'insights' => [$insight],
            'total_count' => 2,
            'pages' => $pages,
        ]);
        $client->http->json(200, [
            'insights' => [$second],
            'total_count' => 2,
            'pages' => (object) [],
        ]);

        $firstPage = $client->insights->list([
            'from' => '2026-01-01',
            'to' => '2026-02-01',
            'page' => 1,
            'per_page' => 1,
        ]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$insight], $firstPage->toArray());
        self::assertSame($pages, $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertFalse(property_exists($firstPage, 'total_count'));
        self::assertSame(1, $client->http->requestCount());

        $lastPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([$second], $lastPage->toArray());
        self::assertSame([], $lastPage->pages);
        self::assertFalse($lastPage->hasNextPage());
        self::assertNull($lastPage->nextPage());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($firstUrl, $requests[0]->url);
        self::assertSame($nextUrl, $requests[1]->url);
        foreach ($requests as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
    }

    public function testRES_391_insights_find_fetches_an_insight_by_id_and_unwraps_the_insight_envelope(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $client->http->json(200, ['insight' => $insight, 'extra' => 'ignored']);

        $result = $client->insights->find(42);

        self::assertSame($insight, $result);
        self::assertSame(7, $result['idea_id']);
        self::assertSame(9, $result['contact_id']);
        self::assertFalse($result['found_by_ai']);
        self::assertSame('https://example.org/cases/12', $result['source_url']);
        foreach (['conversation_id', 'message_id', 'quote_start', 'quote_length'] as $field) {
            self::assertArrayHasKey($field, $result);
            self::assertNull($result[$field]);
        }
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/insights/42',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_392_insights_find_allows_read_only_keys_and_surfaces_permission_denial(): void
    {
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-insights');
        $insight = $this->externalInsight();
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $readonly->http->json(200, ['insight' => $insight]);
        $oauth->http->json(403, $forbidden);

        self::assertSame($insight, $readonly->insights->find(42));
        try {
            $oauth->insights->find(43);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
        }

        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        $readonlyRequest = $this->assertSingleRequest(
            $readonly,
            'GET',
            'https://api.getgist.com/insights/42',
            null,
            'Bearer sk-gist-read-only',
        );
        self::assertSame('Bearer sk-gist-read-only', $readonlyRequest->headers['Authorization'] ?? null);
        $oauthRequest = $this->assertSingleRequest(
            $oauth,
            'GET',
            'https://api.getgist.com/insights/43',
            null,
            'Bearer oauth-no-insights',
        );
        self::assertSame('Bearer oauth-no-insights', $oauthRequest->headers['Authorization'] ?? null);
    }

    public function testRES_393_insights_create_captures_external_evidence_and_unwraps_the_insight_envelope(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $client->http->json(200, ['insight' => $insight]);
        $attrs = [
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
        ];
        $original = $attrs;

        $result = $client->insights->create($attrs);

        self::assertSame($insight, $result);
        self::assertSame($original, $attrs);
        $body = '{"origin":"external","kind":"asked","quote":"Export all results",'
            . '"said_at":"2026-12-01T09:00:00Z","source_name":"Requests",'
            . '"source_url":"https://example.org/cases/12","external_id":"case-12",'
            . '"idea_id":7,"contact_id":9,"request_id":"case-12"}';
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/insights',
            $body,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_394_insights_create_captures_gist_quote_with_zero_offsets_and_surfaces_disabled_capture_and_conflicts(): void
    {
        $client = new TestClient();
        $retrying = new TestClient(maxRetries: 2);
        $native = $this->gistInsight();
        $gistAttrs = [
            'origin' => 'gist',
            'conversation_id' => 42,
            'message_id' => 7,
            'quote' => 'Export',
            'quote_start' => 0,
            'quote_length' => 6,
            'kind' => 'asked',
            'idea_id' => 7,
            'request_id' => 'gist-1',
        ];
        $conflictAttrs = array_merge($gistAttrs, ['kind' => 'struggled']);
        $disabledAttrs = [
            'origin' => 'external',
            'kind' => 'asked',
            'quote' => 'Export',
            'said_at' => '2026-12-01T09:00:00Z',
            'request_id' => 'disabled-1',
        ];
        $gistOriginal = $gistAttrs;
        $conflictOriginal = $conflictAttrs;
        $disabledOriginal = $disabledAttrs;
        $conflict = [
            'errors' => [[
                'code' => 'not_unique',
                'field' => 'request_id',
                'value' => null,
                'message' => 'Request already used',
            ]],
        ];
        $disabled = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Insight",
            ]],
        ];
        $client->http->json(200, ['insight' => $native]);
        $client->http->json(404, $disabled);
        $retrying->http->json(409, $conflict);

        $result = $client->insights->create($gistAttrs);

        self::assertSame($native, $result);
        self::assertSame('Export', $result['quote']);
        self::assertSame(0, $result['quote_start']);
        self::assertSame(6, $result['quote_length']);
        self::assertArrayNotHasKey('request_id', $result);
        self::assertSame($gistOriginal, $gistAttrs);
        $gistBody = '{"origin":"gist","conversation_id":42,"message_id":7,"quote":"Export",'
            . '"quote_start":0,"quote_length":6,"kind":"asked","idea_id":7,"request_id":"gist-1"}';
        $gistRequest = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/insights',
            $gistBody,
        );
        self::assertSame('Bearer tok', $gistRequest->headers['Authorization'] ?? null);
        self::assertSame('application/json', $gistRequest->headers['Content-Type'] ?? null);

        try {
            $retrying->insights->create($conflictAttrs);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_unique', $error->apiCode);
            self::assertSame('Request already used', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
        }
        self::assertSame($conflictOriginal, $conflictAttrs);
        $conflictBody = '{"origin":"gist","conversation_id":42,"message_id":7,"quote":"Export",'
            . '"quote_start":0,"quote_length":6,"kind":"struggled","idea_id":7,"request_id":"gist-1"}';
        $conflictRequest = $this->assertSingleRequest(
            $retrying,
            'POST',
            'https://api.getgist.com/insights',
            $conflictBody,
        );
        self::assertSame('Bearer tok', $conflictRequest->headers['Authorization'] ?? null);
        self::assertSame('application/json', $conflictRequest->headers['Content-Type'] ?? null);

        try {
            $client->insights->create($disabledAttrs);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Insight", $error->getMessage());
            self::assertSame($disabled['errors'], $error->errors);
        }
        self::assertSame($disabledOriginal, $disabledAttrs);
        $requests = $client->http->requests();
        self::assertCount(2, $requests);
        $disabledBody = '{"origin":"external","kind":"asked","quote":"Export",'
            . '"said_at":"2026-12-01T09:00:00Z","request_id":"disabled-1"}';
        $this->assertRequest(
            $requests[1],
            'POST',
            'https://api.getgist.com/insights',
            $disabledBody,
            'Bearer tok',
        );
        foreach (array_merge($requests, $retrying->http->requests()) as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('?', $request->url);
        }
        self::assertSame([], $client->pauses);
        self::assertSame([], $retrying->pauses);
    }

    public function testRES_395_insights_update_patches_external_insight_fields_and_unwraps_the_insight_envelope(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $attrs = [
            'kind' => 'struggled',
            'quote' => 'Export all rows',
            'said_at' => '2026-12-02T10:00:00Z',
            'source_name' => 'Support call',
            'source_url' => 'https://example.org/cases/13',
            'external_id' => 'case-13',
            'contact_id' => 9,
            'idea_id' => 8,
        ];
        $original = $attrs;
        $updated = array_merge($insight, [
            'kind' => 'struggled',
            'quote' => 'Export all rows',
            'said_at' => '2026-12-02T10:00:00.000Z',
            'source_name' => 'Support call',
            'source_url' => 'https://example.org/cases/13',
            'external_id' => 'case-13',
            'contact_id' => 9,
            'idea_id' => 8,
        ]);
        $client->http->json(200, ['insight' => $updated]);

        $result = $client->insights->update(42, $attrs);

        self::assertSame($updated, $result);
        self::assertSame($original, $attrs);
        $body = '{"kind":"struggled","quote":"Export all rows","said_at":"2026-12-02T10:00:00Z",'
            . '"source_name":"Support call","source_url":"https://example.org/cases/13",'
            . '"external_id":"case-13","contact_id":9,"idea_id":8}';
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/insights/42',
            $body,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_396_insights_update_preserves_explicit_null_idea_and_source_url(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $attrs = ['idea_id' => null, 'source_url' => null];
        $original = $attrs;
        $cleared = array_merge($insight, ['idea_id' => null, 'source_url' => null]);
        $client->http->json(200, ['insight' => $cleared]);

        $result = $client->insights->update(42, $attrs);

        self::assertSame($cleared, $result);
        self::assertArrayHasKey('idea_id', $result);
        self::assertArrayHasKey('source_url', $result);
        self::assertNull($result['idea_id']);
        self::assertNull($result['source_url']);
        self::assertSame($original, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/insights/42',
            '{"idea_id":null,"source_url":null}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testInsightsExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(Insights::class, $client->insights);
        self::assertSame($client->insights, $client->insights);
        self::assertStringNotContainsString('tok', (string) $client->insights);
        self::assertStringNotContainsString('tok', var_export($client->insights, true));
        self::assertStringNotContainsString('tok', print_r($client->insights, true));
        self::assertSame(0, $client->http->requestCount());
    }

    public function testInsightsRejectInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->insights->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->insights->update($invalid, ['kind' => 'asked']),
                $message,
            );
        }
        $this->assertTypeError(
            fn () => $client->insights->create('bad'),
            'attributes must be an associative array',
        );
        $this->assertTypeError(
            fn () => $client->insights->update(42, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->insights->update(42, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->insights->update('.', 'bad'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testInsightsPercentEncodeInsightPathSegmentsOnce(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $url = 'https://api.getgist.com/insights/a%2Fb%20%2B%40';
        $client->http->json(200, ['insight' => $insight]);
        $client->http->json(200, ['insight' => $insight]);

        self::assertSame($insight, $client->insights->find('a/b +@'));
        self::assertSame($insight, $client->insights->update('a/b +@', kind: 'asked'));

        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        $this->assertRequest($requests[0], 'GET', $url, null);
        $this->assertRequest($requests[1], 'PATCH', $url, '{"kind":"asked"}');
    }

    public function testInsightsMergeAttributesWithKeywordOverridesWithoutMutatingCallerMaps(): void
    {
        $client = new TestClient();
        $insight = $this->externalInsight();
        $createAttrs = [
            'quote' => 'Old',
            'origin' => 'external',
            'kind' => 'asked',
            'said_at' => '2026-12-01T09:00:00Z',
            'source_url' => 'https://example.org/old',
        ];
        $updateAttrs = ['kind' => 'asked', 'idea_id' => 7];
        $createOriginal = $createAttrs;
        $updateOriginal = $updateAttrs;
        $client->http->json(200, ['insight' => $insight]);
        $client->http->json(200, ['insight' => $insight]);

        self::assertSame(
            $insight,
            $client->insights->create($createAttrs, quote: 'New', source_url: null),
        );
        self::assertSame(
            $insight,
            $client->insights->update(42, $updateAttrs, kind: 'struggled', idea_id: null),
        );

        self::assertSame($createOriginal, $createAttrs);
        self::assertSame($updateOriginal, $updateAttrs);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        $this->assertRequest(
            $requests[0],
            'POST',
            'https://api.getgist.com/insights',
            '{"quote":"New","origin":"external","kind":"asked","said_at":"2026-12-01T09:00:00Z",'
            . '"source_url":null}',
        );
        $this->assertRequest(
            $requests[1],
            'PATCH',
            'https://api.getgist.com/insights/42',
            '{"kind":"struggled","idea_id":null}',
        );
    }

    public function testInsightsMapAuthenticationReadOnlyPermissionValidationNotFoundAndHttp200Errors(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-read-ideas');
        $authError = [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ];
        $readOnlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $notFound = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Insight",
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $sharedErrors = ['errors' => ['Something went wrong. Please try again later.']];
        $createPayload = [
            'origin' => 'external',
            'kind' => 'asked',
            'quote' => 'Export',
            'said_at' => '2026-12-01T09:00:00Z',
        ];
        $nestedPayload = array_merge($createPayload, ['metadata' => ['private' => true]]);
        $nestedOriginal = $nestedPayload;
        $updatePayload = ['source_url' => null];
        $invalidUpdatePayload = ['origin' => 'gist'];

        $client->http->json(401, $authError);
        $readonly->http->json(403, $readOnlyError);
        $readonly->http->json(403, $readOnlyError);
        $oauth->http->json(403, $forbidden);
        $client->http->json(404, $notFound);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(200, $sharedErrors);
        $client->http->json(200, $sharedErrors);

        try {
            $client->insights->list();
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $readonly->insights->create($createPayload);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $readonly->insights->update(42, $updatePayload);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $oauth->insights->find(43);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->insights->find(44);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Insight", $error->getMessage());
        }
        try {
            $client->insights->list(['page' => 0]);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->insights->create($nestedPayload);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        self::assertSame($nestedOriginal, $nestedPayload);
        try {
            $client->insights->update(45, $invalidUpdatePayload);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->insights->list(['q' => 'error200']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }
        try {
            $client->insights->find(46);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        $readonlyRequests = $readonly->http->requests();
        self::assertCount(2, $readonlyRequests);
        $this->assertRequest(
            $readonlyRequests[0],
            'POST',
            'https://api.getgist.com/insights',
            '{"origin":"external","kind":"asked","quote":"Export","said_at":"2026-12-01T09:00:00Z"}',
            'Bearer sk-gist-read-only',
        );
        $this->assertRequest(
            $readonlyRequests[1],
            'PATCH',
            'https://api.getgist.com/insights/42',
            '{"source_url":null}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'GET',
            'https://api.getgist.com/insights/43',
            null,
            'Bearer oauth-read-ideas',
        );
        $requests = $client->http->requests();
        self::assertCount(7, $requests);
        $expected = [
            ['GET', 'https://api.getgist.com/insights', null],
            ['GET', 'https://api.getgist.com/insights/44', null],
            ['GET', 'https://api.getgist.com/insights?page=0', null],
            [
                'POST',
                'https://api.getgist.com/insights',
                '{"origin":"external","kind":"asked","quote":"Export",'
                . '"said_at":"2026-12-01T09:00:00Z","metadata":{"private":true}}',
            ],
            ['PATCH', 'https://api.getgist.com/insights/45', '{"origin":"gist"}'],
            ['GET', 'https://api.getgist.com/insights?q=error200', null],
            ['GET', 'https://api.getgist.com/insights/46', null],
        ];
        self::assertCount(7, $expected);
        foreach ($expected as $index => [$method, $url, $body]) {
            $this->assertRequest($requests[$index], $method, $url, $body);
        }
    }

    public function testInsightsRetryGetAnd429WritesWithoutReplayingAmbiguousWrites(): void
    {
        $client = new TestClient(maxRetries: 2);
        $insight = $this->externalInsight();
        $rateLimit = ['message' => 'Too many requests'];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $retryCreatePayload = [
            'origin' => 'external',
            'kind' => 'asked',
            'quote' => 'Export',
            'said_at' => '2026-12-01T09:00:00Z',
            'request_id' => 'retry-1',
        ];
        $failedCreatePayload = array_merge($retryCreatePayload, [
            'request_id' => 'fail-1',
            'quote' => 'Lost',
        ]);
        $updatePayload = ['idea_id' => null, 'source_url' => null];
        $timeoutPayload = ['kind' => 'struggled'];
        $cleared = array_merge($insight, ['idea_id' => null, 'source_url' => null]);
        $cause = new RuntimeException('read timed out');

        $client->http->json(503, $unavailable);
        $client->http->json(200, [
            'insights' => [$insight],
            'total_count' => 1,
            'pages' => (object) [],
        ]);
        $client->http->json(429, $rateLimit);
        $client->http->json(200, ['insight' => $insight]);
        $client->http->json(429, $rateLimit);
        $client->http->json(200, ['insight' => $cleared]);
        $client->http->json(503, $unavailable);
        $client->http->fail(TransportFailure::readTimeout($cause));

        self::assertSame([$insight], $client->insights->list(['q' => 'retry'])->toArray());
        self::assertSame($insight, $client->insights->create($retryCreatePayload));
        self::assertSame($cleared, $client->insights->update(42, $updatePayload));
        try {
            $client->insights->create($failedCreatePayload);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $client->insights->update(43, $timeoutPayload);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        self::assertSame([0.5, 1.0, 1.0], $client->pauses);
        $requests = $client->http->requests();
        self::assertCount(8, $requests);
        $expected = [
            ['GET', 'https://api.getgist.com/insights?q=retry', null],
            ['GET', 'https://api.getgist.com/insights?q=retry', null],
            [
                'POST',
                'https://api.getgist.com/insights',
                '{"origin":"external","kind":"asked","quote":"Export",'
                . '"said_at":"2026-12-01T09:00:00Z","request_id":"retry-1"}',
            ],
            [
                'POST',
                'https://api.getgist.com/insights',
                '{"origin":"external","kind":"asked","quote":"Export",'
                . '"said_at":"2026-12-01T09:00:00Z","request_id":"retry-1"}',
            ],
            ['PATCH', 'https://api.getgist.com/insights/42', '{"idea_id":null,"source_url":null}'],
            ['PATCH', 'https://api.getgist.com/insights/42', '{"idea_id":null,"source_url":null}'],
            [
                'POST',
                'https://api.getgist.com/insights',
                '{"origin":"external","kind":"asked","quote":"Lost",'
                . '"said_at":"2026-12-01T09:00:00Z","request_id":"fail-1"}',
            ],
            ['PATCH', 'https://api.getgist.com/insights/43', '{"kind":"struggled"}'],
        ];
        self::assertCount(8, $expected);
        foreach ($expected as $index => [$method, $url, $body]) {
            $this->assertRequest($requests[$index], $method, $url, $body);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function externalInsight(): array
    {
        return [
            'id' => 42,
            'origin' => 'external',
            'quote' => 'Export all results',
            'kind' => 'asked',
            'said_at' => '2026-12-01T09:00:00.000Z',
            'source_name' => 'Requests',
            'source_url' => 'https://example.org/cases/12',
            'external_id' => 'case-12',
            'conversation_id' => null,
            'message_id' => null,
            'quote_start' => null,
            'quote_length' => null,
            'idea_id' => 7,
            'contact_id' => 9,
            'found_by_ai' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function gistInsight(): array
    {
        return [
            'id' => 43,
            'origin' => 'gist',
            'quote' => 'Export',
            'kind' => 'asked',
            'said_at' => '2026-12-02T10:00:00.000Z',
            'source_name' => null,
            'source_url' => null,
            'external_id' => null,
            'conversation_id' => 42,
            'message_id' => 7,
            'quote_start' => 0,
            'quote_length' => 6,
            'idea_id' => 7,
            'contact_id' => 9,
            'found_by_ai' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondInsight(): array
    {
        return array_merge($this->externalInsight(), [
            'id' => 44,
            'quote' => 'Export selected rows',
        ]);
    }

    private function assertSingleRequest(
        TestClient $client,
        string $method,
        string $url,
        ?string $body,
        string $authorization = 'Bearer tok',
    ): HttpRequest {
        self::assertSame(1, $client->http->requestCount());
        $request = $client->http->lastRequest();

        return $this->assertRequest($request, $method, $url, $body, $authorization);
    }

    private function assertRequest(
        HttpRequest $request,
        string $method,
        string $url,
        ?string $body,
        string $authorization = 'Bearer tok',
    ): HttpRequest {
        self::assertSame($method, $request->method);
        self::assertSame($url, $request->url);
        self::assertSame($body, $request->body);
        self::assertSame($authorization, $request->headers['Authorization'] ?? null);
        if ($body === null) {
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }

        return $request;
    }

    private function assertInvalidArgument(callable $call, string $message): void
    {
        try {
            $call();
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
        }
    }

    private function assertTypeError(callable $call, string $message): void
    {
        try {
            $call();
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame($message, $exception->getMessage());
        }
    }
}
