<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\BadRequestError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class IdeasTest extends TestCase
{
    public function testRES_363_ideas_list_sends_filters_and_paging_and_returns_an_ideas_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/ideas?q=export+report&status=open&page=2&per_page=20';
        $pages = ['first' => $url, 'last' => $url];
        $idea = $this->idea();
        $client->http->json(200, [
            'ideas' => [$idea],
            'total_count' => 1,
            'pages' => $pages,
        ]);

        $page = $client->ideas->list([
            'q' => 'export report',
            'status' => 'open',
            'page' => 2,
            'per_page' => 20,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$idea], $page->toArray());
        self::assertSame($pages, $page->pages);
        self::assertFalse($page->hasNextPage());
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_364_ideas_list_retains_filters_across_next_page_and_stops_at_a_blank_ideas_page(): void
    {
        $client = new TestClient();
        $firstUrl = 'https://api.getgist.com/ideas?q=export+report&status=open&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/ideas?q=export+report&status=open&page=2&per_page=1';
        $idea = $this->idea();
        $client->http->json(200, [
            'ideas' => [$idea],
            'total_count' => 1,
            'pages' => ['first' => $firstUrl, 'next' => $nextUrl],
        ]);
        $client->http->json(200, [
            'ideas' => [],
            'total_count' => 1,
            'pages' => (object) [],
        ]);

        $firstPage = $client->ideas->list([
            'q' => 'export report',
            'status' => 'open',
            'page' => 1,
            'per_page' => 1,
        ]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$idea], $firstPage->toArray());
        self::assertSame(['first' => $firstUrl, 'next' => $nextUrl], $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $lastPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([], $lastPage->toArray());
        self::assertTrue($lastPage->isEmpty());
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

    public function testRES_365_ideas_find_fetches_an_idea_by_id_and_unwraps_the_idea_envelope(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $client->http->json(200, ['idea' => $idea, 'extra' => 'ignored']);

        $result = $client->ideas->find(42);

        self::assertSame($idea, $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ideas/42',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_366_ideas_find_keeps_idea_id_42_separate_from_linked_post_id_7(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $errors = [[
            'code' => 'not_found',
            'field' => 'id',
            'value' => '7',
            'message' => "Couldn't find Idea",
        ]];
        $client->http->json(200, ['idea' => $idea]);
        $client->http->json(404, ['errors' => $errors]);

        self::assertSame($idea, $client->ideas->find(42));
        try {
            $client->ideas->find(7);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Idea", $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ideas/42', $requests[0]->url);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame('https://api.getgist.com/ideas/7', $requests[1]->url);
        foreach ($requests as $request) {
            self::assertNull($request->body);
            self::assertStringNotContainsString('/posts', $request->url);
        }
    }

    public function testRES_367_ideas_create_posts_flat_attributes_and_unwraps_the_idea_envelope(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $client->http->json(200, ['idea' => $idea]);

        $result = $client->ideas->create(
            title: 'Export reports as CSV',
            description: 'Download the filtered report.',
        );

        self::assertSame($idea, $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas',
            '{"title":"Export reports as CSV","description":"Download the filtered report."}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_368_ideas_create_surfaces_a_hidden_workspace_404(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'not_found',
            'field' => null,
            'value' => null,
            'message' => "Couldn't find Idea",
        ]];
        $client->http->json(404, ['errors' => $errors]);

        try {
            $client->ideas->create(title: 'Roadmap');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Idea", $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas',
            '{"title":"Roadmap"}',
        );
    }

    public function testRES_369_ideas_update_patches_flat_attributes_and_unwraps_the_idea_envelope(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $updated = array_merge($idea, [
            'title' => 'Export filtered reports as CSV',
            'description' => 'Download the selected rows.',
        ]);
        $client->http->json(200, ['idea' => $updated]);

        $result = $client->ideas->update(
            42,
            title: 'Export filtered reports as CSV',
            description: 'Download the selected rows.',
        );

        self::assertSame($updated, $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/ideas/42',
            '{"title":"Export filtered reports as CSV","description":"Download the selected rows."}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_370_ideas_update_clears_description_with_explicit_null_and_preserves_it_when_omitted(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $withoutDescription = array_merge($idea, ['description' => null]);
        $renamed = array_merge($idea, ['title' => 'Export filtered reports as CSV']);
        $client->http->json(200, ['idea' => $withoutDescription]);
        $client->http->json(200, ['idea' => $renamed]);
        $attrs = ['title' => 'Export filtered reports as CSV'];

        $nullResult = $client->ideas->update(42, description: null);
        $omittedResult = $client->ideas->update(42, $attrs);

        self::assertNull($nullResult['description']);
        self::assertSame('Download the filtered report.', $omittedResult['description']);
        self::assertSame(['title' => 'Export filtered reports as CSV'], $attrs);
        self::assertArrayNotHasKey('description', $attrs);
        $requests = $client->http->requests();
        self::assertCount(2, $requests);
        self::assertSame('PATCH', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ideas/42', $requests[0]->url);
        self::assertSame('{"description":null}', $requests[0]->body);
        self::assertSame('PATCH', $requests[1]->method);
        self::assertSame('https://api.getgist.com/ideas/42', $requests[1]->url);
        self::assertSame('{"title":"Export filtered reports as CSV"}', $requests[1]->body);
        foreach ($requests as $request) {
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('version', (string) $request->body);
        }
    }

    public function testRES_371_ideas_status_preview_posts_status_and_unwraps_the_review_preview(): void
    {
        $client = new TestClient();
        $preview = $this->preview();
        $client->http->json(200, ['preview' => $preview]);

        $result = $client->ideas->statusPreview(42, status: 'in_progress');

        self::assertSame($preview, $result);
        self::assertSame('review-token-42', $result['review']);
        self::assertSame('in_progress', $result['next_idea']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/status_preview',
            '{"status":"in_progress"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_372_ideas_status_preview_preserves_explicit_false_update_both_without_writing(): void
    {
        $client = new TestClient();
        $preview = $this->preview();
        $client->http->json(200, ['preview' => $preview]);
        $attrs = ['status' => 'in_progress', 'update_both' => false];
        $original = $attrs;

        $result = $client->ideas->statusPreview(42, $attrs);

        self::assertSame($preview, $result);
        self::assertSame('review-token-42', $result['review']);
        self::assertTrue($result['can_update_both']);
        self::assertArrayNotHasKey('version', $result);
        self::assertSame($original, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/status_preview',
            '{"status":"in_progress","update_both":false}',
        );
        $decoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['status', 'update_both'], array_keys($decoded));
        self::assertFalse($decoded['update_both']);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        foreach ($client->http->requests() as $sent) {
            self::assertStringNotContainsString('change_status', $sent->url);
            self::assertStringNotContainsString('/posts', $sent->url);
        }
    }

    public function testRES_373_ideas_change_status_applies_caller_approved_review_and_unwraps_the_idea(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $updated = array_merge($idea, [
            'status' => 'in_progress',
            'updated_at' => '2026-12-29T12:00:00.000Z',
        ]);
        $client->http->json(200, ['idea' => $updated, 'extra' => 'ignored']);

        $result = $client->ideas->changeStatus(42, status: 'in_progress', review: 'review-token-42');

        self::assertSame($updated, $result);
        self::assertSame('in_progress', $result['status']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/change_status',
            '{"status":"in_progress","review":"review-token-42"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('version', (string) $request->body);
        foreach ($client->http->requests() as $sent) {
            self::assertStringNotContainsString('status_preview', $sent->url);
            self::assertSame('POST', $sent->method);
        }
    }

    public function testRES_374_ideas_change_status_rejects_stale_review_409_without_refreshing_or_resubmitting(): void
    {
        $client = new TestClient(maxRetries: 2);
        $errors = [[
            'code' => 'not_valid',
            'field' => 'post',
            'value' => null,
            'message' => 'Feedback changed or already exists',
        ]];
        $client->http->json(409, ['errors' => $errors]);

        try {
            $client->ideas->changeStatus(42, status: 'in_progress', review: 'stale-review-token');
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Feedback changed or already exists', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/change_status',
            '{"status":"in_progress","review":"stale-review-token"}',
        );
        self::assertSame([], $client->pauses);
        self::assertStringNotContainsString('status_preview', $request->url);
        self::assertStringNotContainsString('version', (string) $request->body);
    }

    public function testIdeasRejectInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->ideas->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->ideas->update($invalid, title: 'Changed'),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideas->statusPreview($invalid, status: 'planned'),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideas->changeStatus($invalid, status: 'planned', review: 'review'),
                $message,
            );
        }
        foreach ([
            fn () => $client->ideas->create('bad'),
            fn () => $client->ideas->update(42, 'bad'),
            fn () => $client->ideas->statusPreview(42, 'bad'),
            fn () => $client->ideas->changeStatus(42, 'bad'),
        ] as $call) {
            $this->assertTypeError($call, 'attributes must be an associative array');
        }
        $this->assertInvalidArgument(
            fn () => $client->ideas->update(42, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testIdeasMapMissingCredentialsHiddenWorkspaceScopesValidationAndMalformedPagingErrors(): void
    {
        $client = new TestClient();
        $authUrl = 'https://api.getgist.com/ideas?q=private';
        $hiddenUrl = 'https://api.getgist.com/ideas?q=hidden';
        $createUrl = 'https://api.getgist.com/ideas';
        $updateUrl = 'https://api.getgist.com/ideas/42';
        $listUrl = 'https://api.getgist.com/ideas?status=unknown';
        $pagingUrl = 'https://api.getgist.com/ideas?page=0';
        $previewUrl = 'https://api.getgist.com/ideas/42/status_preview';
        $changeUrl = 'https://api.getgist.com/ideas/42/change_status';
        $findUrl = 'https://api.getgist.com/ideas/99';
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Idea",
            ]],
        ]);
        $client->http->json(422, $invalid);
        $client->http->json(403, $forbidden);
        $client->http->json(403, $forbidden);
        $client->http->json(422, $invalid);
        $client->http->json(400, [
            'errors' => [['code' => 'invalid_parameters', 'message' => 'Invalid page']],
        ]);
        $client->http->json(403, $forbidden);
        $client->http->json(403, [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ]);
        $client->http->json(404, [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Idea",
            ]],
        ]);

        try {
            $client->ideas->list(['q' => 'private']);
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->ideas->list(['q' => 'hidden']);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Idea", $error->getMessage());
        }
        try {
            $client->ideas->create(title: '');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->ideas->create(title: 'Denied');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->ideas->update(42, title: 'Denied');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->ideas->list(['status' => 'unknown']);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->ideas->list(['page' => 0]);
            self::fail('Expected BadRequestError');
        } catch (BadRequestError $error) {
            self::assertSame(400, $error->status);
            self::assertSame('invalid_parameters', $error->apiCode);
            self::assertSame('Invalid page', $error->getMessage());
        }
        try {
            $client->ideas->statusPreview(42, status: 'planned');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->ideas->changeStatus(42, status: 'planned');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $client->ideas->find(99);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Idea", $error->getMessage());
        }

        self::assertSame(10, $client->http->requestCount());
        $requests = $client->http->requests();
        $expected = [
            ['GET', $authUrl, null],
            ['GET', $hiddenUrl, null],
            ['POST', $createUrl, '{"title":""}'],
            ['POST', $createUrl, '{"title":"Denied"}'],
            ['PATCH', $updateUrl, '{"title":"Denied"}'],
            ['GET', $listUrl, null],
            ['GET', $pagingUrl, null],
            ['POST', $previewUrl, '{"status":"planned"}'],
            ['POST', $changeUrl, '{"status":"planned"}'],
            ['GET', $findUrl, null],
        ];
        foreach ($expected as $index => [$method, $url, $body]) {
            self::assertSame($method, $requests[$index]->method, 'request ' . $index);
            self::assertSame($url, $requests[$index]->url, 'request ' . $index);
            self::assertSame($body, $requests[$index]->body, 'request ' . $index);
        }
    }

    public function testIdeasRequireExplicitCallerApprovalBetweenPreviewAndChange(): void
    {
        $client = new TestClient();
        $idea = $this->idea();
        $preview = $this->preview();
        $plannedPreview = array_merge($preview, ['next_idea' => 'planned']);
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $client->http->json(200, ['preview' => $plannedPreview]);
        $client->http->json(409, $conflict);
        $client->http->json(422, $invalid);
        $client->http->json(200, ['idea' => array_merge($idea, ['status' => 'planned'])]);
        $client->http->json(422, $invalid);

        $reviewed = $client->ideas->statusPreview(42, status: 'planned');

        self::assertSame('review-token-42', $reviewed['review']);
        try {
            $client->ideas->statusPreview(42, status: 'planned', update_both: true);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Feedback changed or already exists', $error->getMessage());
        }
        try {
            $client->ideas->changeStatus(42, status: 'planned');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        $changed = $client->ideas->changeStatus(42, status: 'planned', review: $reviewed['review']);
        self::assertSame('planned', $changed['status']);
        try {
            $client->ideas->update(42, title: 'Changed', status: 'shipped');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }

        self::assertSame(5, $client->http->requestCount());
        $requests = $client->http->requests();
        $expected = [
            ['POST', 'https://api.getgist.com/ideas/42/status_preview', '{"status":"planned"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/42/status_preview',
                '{"status":"planned","update_both":true}',
            ],
            ['POST', 'https://api.getgist.com/ideas/42/change_status', '{"status":"planned"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/42/change_status',
                '{"status":"planned","review":"review-token-42"}',
            ],
            ['PATCH', 'https://api.getgist.com/ideas/42', '{"title":"Changed","status":"shipped"}'],
        ];
        foreach ($expected as $index => [$method, $url, $body]) {
            self::assertSame($method, $requests[$index]->method, 'request ' . $index);
            self::assertSame($url, $requests[$index]->url, 'request ' . $index);
            self::assertSame($body, $requests[$index]->body, 'request ' . $index);
        }
        foreach ($requests as $request) {
            self::assertStringNotContainsString('version', (string) $request->body);
            self::assertStringNotContainsString('/posts', $request->url);
        }
    }

    public function testIdeasRetry429WritesAndTransientGetFailuresWithoutReplayingAmbiguousWrites(): void
    {
        $client = new TestClient(maxRetries: 2);
        $idea = $this->idea();
        $cause = new RuntimeException('read timed out');
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $client->http->json(200, ['ideas' => [], 'total_count' => 0, 'pages' => (object) []]);
        $client->http->json(429, ['message' => 'Too many requests']);
        $client->http->json(200, ['idea' => $idea]);
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        $client->http->fail(TransportFailure::readTimeout($cause));

        self::assertSame([], $client->ideas->list(['q' => 'retry'])->toArray());
        self::assertSame($idea, $client->ideas->create(title: 'Retry'));
        try {
            $client->ideas->update(42, title: 'Lost');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $client->ideas->statusPreview(42, status: 'planned');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $client->ideas->changeStatus(42, status: 'planned', review: 'lost-review');
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }

        self::assertSame(7, $client->http->requestCount());
        self::assertSame([0.5, 1.0], $client->pauses);
        $requests = $client->http->requests();
        $expected = [
            ['GET', 'https://api.getgist.com/ideas?q=retry', null],
            ['GET', 'https://api.getgist.com/ideas?q=retry', null],
            ['POST', 'https://api.getgist.com/ideas', '{"title":"Retry"}'],
            ['POST', 'https://api.getgist.com/ideas', '{"title":"Retry"}'],
            ['PATCH', 'https://api.getgist.com/ideas/42', '{"title":"Lost"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/42/status_preview',
                '{"status":"planned"}',
            ],
            [
                'POST',
                'https://api.getgist.com/ideas/42/change_status',
                '{"status":"planned","review":"lost-review"}',
            ],
        ];
        foreach ($expected as $index => [$method, $url, $body]) {
            self::assertSame($method, $requests[$index]->method, 'request ' . $index);
            self::assertSame($url, $requests[$index]->url, 'request ' . $index);
            self::assertSame($body, $requests[$index]->body, 'request ' . $index);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function idea(): array
    {
        return [
            'id' => 42,
            'title' => 'Export reports as CSV',
            'description' => 'Download the filtered report.',
            'status' => 'open',
            'created_at' => '2026-12-01T09:00:00.000Z',
            'updated_at' => '2026-12-01T09:00:00.000Z',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function preview(): array
    {
        return [
            'topic_id' => 42,
            'idea' => 'open',
            'next_idea' => 'in_progress',
            'post' => 'planned',
            'next_post' => 'planned',
            'state' => 'published',
            'live_title' => 'Export reports as CSV',
            'can_update_both' => true,
            'notification' => 'none',
            'review' => 'review-token-42',
            'stops_release' => false,
            'shared_release' => false,
        ];
    }

    private function assertSingleRequest(
        TestClient $client,
        string $method,
        string $url,
        ?string $body,
    ): HttpRequest {
        self::assertSame(1, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame($method, $request->method);
        self::assertSame($url, $request->url);
        self::assertSame($body, $request->body);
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
