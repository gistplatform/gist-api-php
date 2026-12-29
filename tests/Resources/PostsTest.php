<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\GistError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\Posts;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class PostsTest extends TestCase
{
    public function testRES_409_posts_list_filters_private_posts_by_state_and_idea_id_and_returns_a_posts_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/posts?state=draft&idea_id=42&page=2&per_page=20';
        $pages = [
            'first' => 'https://api.getgist.com/posts?state=draft&idea_id=42&page=1&per_page=20',
            'last' => $url,
        ];
        $post = $this->draftPost();
        $client->http->json(200, [
            'posts' => [$post],
            'total_count' => 1,
            'pages' => $pages,
        ]);

        $page = $client->posts->list([
            'state' => 'draft',
            'idea_id' => 42,
            'page' => 2,
            'per_page' => 20,
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$post], $page->toArray());
        self::assertSame($pages, $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertFalse(property_exists($page, 'total_count'));
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertStringStartsWith('gist-api-php/1.1.0 php/', $request->headers['User-Agent'] ?? '');
        self::assertStringNotContainsString('publication', $request->url);
    }

    public function testRES_410_posts_list_follows_filtered_pages_denies_read_only_and_oauth_gets_rejects_bad_filters_and_retries_get(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $firstUrl = 'https://api.getgist.com/posts?state=draft&idea_id=42&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/posts?state=draft&idea_id=42&page=2&per_page=1';
        $readonlyUrl = 'https://api.getgist.com/posts?state=draft';
        $oauthUrl = 'https://api.getgist.com/posts?idea_id=42';
        $stateUrl = 'https://api.getgist.com/posts?state=open';
        $filterUrl = 'https://api.getgist.com/posts?q=export';
        $ideaUrl = 'https://api.getgist.com/posts?idea_id=03';
        $pageUrl = 'https://api.getgist.com/posts?page=02';
        $retryUrl = 'https://api.getgist.com/posts?page=1';
        $firstPages = ['first' => $firstUrl, 'next' => $nextUrl, 'last' => $nextUrl];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $post = $this->draftPost();
        $secondPost = $this->secondDraftPost();
        $client->http->json(200, [
            'posts' => [$post],
            'total_count' => 2,
            'pages' => $firstPages,
        ]);
        $client->http->json(200, [
            'posts' => [$secondPost],
            'total_count' => 2,
            'pages' => (object) [],
        ]);
        $readonly->http->json(403, $forbidden);
        $oauth->http->json(403, $forbidden);
        for ($index = 0; $index < 4; $index++) {
            $client->http->json(422, $invalid);
        }
        $retrying->http->json(503, $unavailable);
        $retrying->http->json(200, [
            'posts' => [$post],
            'total_count' => 1,
            'pages' => (object) [],
        ]);

        $firstPage = $client->posts->list([
            'state' => 'draft',
            'idea_id' => 42,
            'page' => 1,
            'per_page' => 1,
        ]);

        self::assertInstanceOf(Page::class, $firstPage);
        self::assertSame([$post], $firstPage->toArray());
        self::assertSame($firstPages, $firstPage->pages);
        self::assertTrue($firstPage->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $lastPage = $firstPage->nextPage();

        self::assertInstanceOf(Page::class, $lastPage);
        self::assertSame([$secondPost], $lastPage->toArray());
        self::assertSame([], $lastPage->pages);
        self::assertFalse($lastPage->hasNextPage());
        self::assertNull($lastPage->nextPage());
        self::assertSame(2, $client->http->requestCount());

        try {
            $readonly->posts->list(['state' => 'draft']);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('sk-gist-read-only', (string) $error);
        }
        try {
            $oauth->posts->list(['idea_id' => 42]);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-publish', (string) $error);
        }
        foreach ([
            ['state' => 'open'],
            ['q' => 'export'],
            ['idea_id' => '03'],
            ['page' => '02'],
        ] as $filters) {
            try {
                $client->posts->list($filters);
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(422, $error->status);
                self::assertSame('invalid_record', $error->apiCode);
                self::assertSame('Invalid Feedback parameters', $error->getMessage());
                self::assertSame($invalid['errors'], $error->errors);
            }
        }

        $retriedPage = $retrying->posts->list(['page' => 1]);

        self::assertInstanceOf(Page::class, $retriedPage);
        self::assertSame([$post], $retriedPage->toArray());
        self::assertSame([], $retriedPage->pages);
        self::assertFalse($retriedPage->hasNextPage());
        self::assertSame([0.5], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);

        $requests = $client->http->requests();
        self::assertCount(6, $requests);
        $expected = [$firstUrl, $nextUrl, $stateUrl, $filterUrl, $ideaUrl, $pageUrl];
        foreach ($expected as $index => $url) {
            $this->assertRequest($requests[$index], 'GET', $url, null);
        }
        $this->assertSingleRequest(
            $readonly,
            'GET',
            $readonlyUrl,
            null,
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'GET',
            $oauthUrl,
            null,
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(2, $retryingRequests);
        $this->assertRequest($retryingRequests[0], 'GET', $retryUrl, null);
        $this->assertRequest($retryingRequests[1], 'GET', $retryUrl, null);
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(10, $all);
        foreach ($all as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertStringNotContainsString('/posts/', $request->url);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
        $this->assertCredentialsHidden($client, ['tok', 'sk-gist-read-only', 'oauth-no-publish']);
        $this->assertCredentialsHidden($readonly, ['tok', 'sk-gist-read-only', 'oauth-no-publish']);
        $this->assertCredentialsHidden($oauth, ['tok', 'sk-gist-read-only', 'oauth-no-publish']);
        $this->assertCredentialsHidden($retrying, ['tok', 'sk-gist-read-only', 'oauth-no-publish']);
    }

    public function testRES_411_posts_find_fetches_a_draft_post_by_id_and_unwraps_the_post_envelope(): void
    {
        $client = new TestClient();
        $post = $this->draftPost();
        $client->http->json(200, ['post' => $post, 'extra' => 'ignored']);

        $result = $client->posts->find(7);

        self::assertSame($post, $result);
        self::assertSame('draft', $result['state']);
        self::assertNull($result['live']);
        self::assertSame($post['draft'], $result['draft']);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/posts/7',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_412_posts_find_returns_the_live_payload_denies_read_only_and_oauth_gets_and_covers_missing_ids_encoding_and_retries(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $livePost = $this->livePost();
        $retriedPost = array_merge($livePost, ['id' => 9]);
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $client->http->json(200, ['post' => $livePost]);
        $readonly->http->json(403, $forbidden);
        $oauth->http->json(403, $forbidden);
        $client->http->json(404, $missing);
        $client->http->json(422, $invalid);
        $retrying->http->json(503, $unavailable);
        $retrying->http->json(200, ['post' => $retriedPost]);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->find($invalidId), $message);
        }
        self::assertSame(0, $client->http->requestCount());

        $liveResult = $client->posts->find(8);

        self::assertSame($livePost, $liveResult);
        self::assertSame('published', $liveResult['state']);
        self::assertSame($livePost['draft'], $liveResult['draft']);
        self::assertSame($livePost['live'], $liveResult['live']);
        self::assertNull($liveResult['live']['assignee_id']);
        try {
            $readonly->posts->find(7);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('sk-gist-read-only', (string) $error);
        }
        try {
            $oauth->posts->find(7);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-publish', (string) $error);
        }
        try {
            $client->posts->find(99);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Post", $error->getMessage());
            self::assertSame($missing['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        try {
            $client->posts->find('p/1 +@.v1');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
            self::assertSame($invalid['errors'], $error->errors);
        }
        self::assertSame($retriedPost, $retrying->posts->find(9));
        self::assertSame([0.5], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(3, $requests);
        $this->assertRequest($requests[0], 'GET', 'https://api.getgist.com/posts/8', null);
        $this->assertRequest($requests[1], 'GET', 'https://api.getgist.com/posts/99', null);
        $this->assertRequest(
            $requests[2],
            'GET',
            'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1',
            null,
        );
        $this->assertSingleRequest(
            $readonly,
            'GET',
            'https://api.getgist.com/posts/7',
            null,
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'GET',
            'https://api.getgist.com/posts/7',
            null,
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(2, $retryingRequests);
        $this->assertRequest($retryingRequests[0], 'GET', 'https://api.getgist.com/posts/9', null);
        $this->assertRequest($retryingRequests[1], 'GET', 'https://api.getgist.com/posts/9', null);
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(7, $all);
        foreach ($all as $request) {
            self::assertSame('GET', $request->method);
            self::assertNull($request->body);
            self::assertStringNotContainsString('?', $request->url);
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        }
    }

    public function testRES_413_posts_create_creates_a_draft_from_an_idea_id_and_unwraps_the_post_envelope(): void
    {
        $client = new TestClient();
        $post = $this->draftPost();
        $client->http->json(200, ['post' => $post]);

        $result = $client->posts->create(idea_id: 42);

        self::assertSame($post, $result);
        self::assertSame('draft', $result['state']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts',
            '{"idea_id":42}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_414_posts_create_rejects_duplicate_ideas_validates_attributes_enforces_permissions_and_applies_write_retry_rules(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $url = 'https://api.getgist.com/posts';
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $attrs = ['idea_id' => 42];
        $originalAttrs = $attrs;
        $createdPost = array_merge($this->draftPost(), ['id' => 10, 'idea_id' => 57]);
        $cause = new RuntimeException('read timed out');
        $retrying->http->json(409, $conflict);
        $retrying->http->json(422, $invalid);
        $retrying->http->json(422, $invalid);
        $retrying->http->json(422, $invalid);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['post' => $createdPost]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        try {
            $retrying->posts->create('bad');
            self::fail('Expected TypeError');
        } catch (TypeError $error) {
            self::assertSame('attributes must be an associative array', $error->getMessage());
        }
        self::assertSame(0, $retrying->http->requestCount());
        try {
            $retrying->posts->create(['not', 'a', 'map']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $error) {
            self::assertSame('attributes must be an associative array', $error->getMessage());
        }
        self::assertSame(0, $retrying->http->requestCount());

        try {
            $retrying->posts->create($attrs);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Feedback changed or already exists', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($originalAttrs, $attrs);
        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);

        foreach ([
            [],
            ['idea_id' => '03'],
            ['idea_id' => 43, 'title' => 'New'],
        ] as $payload) {
            try {
                $retrying->posts->create($payload);
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(422, $error->status);
                self::assertSame('invalid_record', $error->apiCode);
                self::assertSame('Invalid Feedback parameters', $error->getMessage());
                self::assertSame($invalid['errors'], $error->errors);
            }
        }
        try {
            $readonly->posts->create(idea_id: 44);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
            self::assertSame($readonlyError['errors'], $error->errors);
            self::assertStringNotContainsString('sk-gist-read-only', (string) $error);
        }
        try {
            $oauth->posts->create(idea_id: 45);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-publish', (string) $error);
        }
        self::assertSame($createdPost, $retrying->posts->create(idea_id: 57));
        self::assertSame([1.0], $retrying->pauses);
        try {
            $retrying->posts->create(idea_id: 58);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
            self::assertSame([], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        try {
            $retrying->posts->create(idea_id: 59);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        foreach ([$retrying, $readonly, $oauth] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $retryingRequests = $retrying->http->requests();
        self::assertCount(8, $retryingRequests);
        $expectedBodies = [
            '{"idea_id":42}',
            '{}',
            '{"idea_id":"03"}',
            '{"idea_id":43,"title":"New"}',
            '{"idea_id":57}',
            '{"idea_id":57}',
            '{"idea_id":58}',
            '{"idea_id":59}',
        ];
        foreach ($expectedBodies as $index => $body) {
            $this->assertRequest($retryingRequests[$index], 'POST', $url, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"idea_id":44}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"idea_id":45}',
            'Bearer oauth-no-publish',
        );
        $all = array_merge($retryingRequests, $readonly->http->requests(), $oauth->http->requests());
        self::assertCount(10, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($url, $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('?', $request->url);
        }
    }

    public function testRES_415_posts_update_replaces_the_full_versioned_draft_and_unwraps_the_updated_post_envelope(): void
    {
        $client = new TestClient();
        $draft = $this->draftPost();
        $updated = array_merge($draft, [
            'version' => 3,
            'draft' => [
                'title' => 'Export filtered reports',
                'body_html' => '<p>Download the selected rows.</p>',
                'board_id' => 3,
                'assignee_id' => 5,
            ],
        ]);
        $client->http->json(200, ['post' => $updated]);

        $result = $client->posts->update(
            7,
            title: 'Export filtered reports',
            body_html: '<p>Download the selected rows.</p>',
            board_id: 3,
            assignee_id: 5,
            version: 2,
        );

        self::assertSame($updated, $result);
        self::assertSame(3, $result['version']);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/posts/7',
            '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":3,"assignee_id":5,"version":2}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_416_posts_update_preserves_explicit_nulls_rejects_partial_or_stale_drafts_and_applies_encoding_permissions_and_retries(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/7';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1';
        $attrs = [
            'title' => 'Export filtered reports',
            'body_html' => '<p>Download the selected rows.</p>',
            'board_id' => null,
            'assignee_id' => null,
            'version' => 3,
        ];
        $originalAttrs = $attrs;
        $payload = '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":3}';
        $nullPost = array_merge($this->draftPost(), [
            'version' => 4,
            'draft' => [
                'title' => 'Export filtered reports',
                'body_html' => '<p>Download the selected rows.</p>',
                'board_id' => null,
                'assignee_id' => null,
            ],
        ]);
        $retriedPost = array_merge($nullPost, ['id' => 8]);
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $badVersion = '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":"3"}';
        $withExtra = '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":3,"extra":true}';
        $stalePayload = '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":1}';
        $permissionPayload = '{"title":"Export filtered reports","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":5}';
        $cause = new RuntimeException('read timed out');
        $client->http->json(200, ['post' => $nullPost]);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(404, $missing);
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);
        $retrying->http->json(409, $conflict);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['post' => $retriedPost]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->update($invalidId, $attrs), $message);
        }
        try {
            $client->posts->update(7, 'bad');
            self::fail('Expected TypeError');
        } catch (TypeError $error) {
            self::assertSame('attributes must be an associative array', $error->getMessage());
        }
        try {
            $client->posts->update(7, ['not', 'a', 'map']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $error) {
            self::assertSame('attributes must be an associative array', $error->getMessage());
        }
        $this->assertInvalidArgument(
            fn () => $client->posts->update('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $result = $client->posts->update(7, $attrs);

        self::assertSame($nullPost, $result);
        self::assertSame(4, $result['version']);
        self::assertNull($result['draft']['board_id']);
        self::assertNull($result['draft']['assignee_id']);
        self::assertSame($originalAttrs, $attrs);
        try {
            $client->posts->update('p/1 +@.v1', $attrs);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
            self::assertSame($invalid['errors'], $error->errors);
        }
        try {
            $client->posts->update(7, title: 'Only title');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->posts->update(7, array_merge($attrs, ['version' => '3']));
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->posts->update(7, array_merge($attrs, ['extra' => true]));
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $retrying->posts->update(7, array_merge($attrs, ['version' => 1]));
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Feedback changed or already exists', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        try {
            $readonly->posts->update(7, array_merge($attrs, ['version' => 5]));
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
            self::assertSame($readonlyError['errors'], $error->errors);
            self::assertStringNotContainsString('sk-gist-read-only', (string) $error);
        }
        try {
            $oauth->posts->update(7, array_merge($attrs, ['version' => 5]));
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
            self::assertStringNotContainsString('oauth-no-publish', (string) $error);
        }
        try {
            $client->posts->update(99, array_merge($attrs, ['version' => 1]));
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Post", $error->getMessage());
            self::assertSame($missing['errors'], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($retriedPost, $retrying->posts->update(8, $attrs));
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        try {
            $retrying->posts->update(9, $attrs);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
            self::assertSame([], $error->errors);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        try {
            $retrying->posts->update(10, $attrs);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(6, $requests);
        $expectedClient = [
            ['PATCH', $url, $payload],
            ['PATCH', $encodedUrl, $payload],
            ['PATCH', $url, '{"title":"Only title"}'],
            ['PATCH', $url, $badVersion],
            ['PATCH', $url, $withExtra],
            ['PATCH', 'https://api.getgist.com/posts/99', $stalePayload],
        ];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'PATCH',
            $url,
            $permissionPayload,
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'PATCH',
            $url,
            $permissionPayload,
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(5, $retryingRequests);
        $expectedRetrying = [
            ['PATCH', $url, $stalePayload],
            ['PATCH', 'https://api.getgist.com/posts/8', $payload],
            ['PATCH', 'https://api.getgist.com/posts/8', $payload],
            ['PATCH', 'https://api.getgist.com/posts/9', $payload],
            ['PATCH', 'https://api.getgist.com/posts/10', $payload],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(13, $all);
        $onTarget = array_filter(
            $all,
            static fn (HttpRequest $request): bool => $request->url === $url,
        );
        self::assertCount(7, $onTarget);
        foreach ($all as $request) {
            self::assertSame('PATCH', $request->method);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('?', $request->url);
            self::assertStringNotContainsString('/preview', $request->url);
            self::assertStringNotContainsString('/publish', $request->url);
        }
    }

    public function testPostsListConfinesNextLinksStopsRepeatedLinksAndDoesNotPrefetchAfterCancellation(): void
    {
        $client = new TestClient();
        $post = $this->draftPost();
        $secondPost = $this->secondDraftPost();
        $foreignLink = 'https://evil.example/posts?state=draft&page=2';
        $client->http->json(200, [
            'posts' => [$post],
            'pages' => ['next' => $foreignLink],
        ]);
        $client->http->json(200, [
            'posts' => [$secondPost],
            'pages' => ['next' => $foreignLink],
        ]);

        $page = $client->posts->list(['state' => 'draft']);
        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([$post, $secondPost], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        $this->assertRequest(
            $requests[0],
            'GET',
            'https://api.getgist.com/posts?state=draft',
            null,
        );
        $this->assertRequest(
            $requests[1],
            'GET',
            'https://api.getgist.com/posts?state=draft&page=2',
            null,
        );
        foreach ($requests as $request) {
            self::assertStringNotContainsString('evil.example', $request->url);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        }

        $cancel = new TestClient();
        $cancel->http->json(200, [
            'posts' => [$post],
            'pages' => ['next' => 'https://api.getgist.com/posts?state=draft&page=2'],
        ]);
        $cancelPage = $cancel->posts->list(['state' => 'draft']);
        foreach ($cancelPage->autoPagingIter() as $record) {
            self::assertSame($post, $record);
            break;
        }
        self::assertSame(1, $cancel->http->requestCount());
        self::assertSame([], $cancel->pauses);

        $bad = new TestClient();
        $bad->http->json(200, [
            'posts' => [$post],
            'pages' => ['next' => 'ftp://evil.example/posts?page=2'],
        ]);
        $badPage = $bad->posts->list();
        try {
            $badPage->nextPage();
            self::fail('Expected GistError');
        } catch (GistError $error) {
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame(1, $bad->http->requestCount());
    }

    public function testRES_417_posts_preview_previews_the_versioned_status_and_unwraps_the_review_without_publishing(): void
    {
        $client = new TestClient();
        $preview = $this->postPreview();
        $client->http->json(200, ['preview' => $preview, 'extra' => 'ignored']);
        $attrs = ['version' => 2, 'status' => 'planned'];
        $originalAttrs = $attrs;

        $result = $client->posts->preview(7, $attrs);

        self::assertSame($preview, $result);
        self::assertSame('post-review-token-7', $result['review']);
        self::assertSame($this->draftPost(), $result['post']);
        self::assertSame('planned', $result['status']);
        self::assertSame('open', $result['idea_status']);
        self::assertSame($originalAttrs, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/7/preview',
            '{"version":2,"status":"planned"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_418_posts_preview_validates_inputs_encodes_path_ids_enforces_permissions_and_applies_write_retry_rules(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/7/preview';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1/preview';
        $missingUrl = 'https://api.getgist.com/posts/99/preview';
        $previewBody = '{"version":2,"status":"planned"}';
        $attrs = ['version' => 2, 'status' => 'planned'];
        $originalAttrs = $attrs;
        $invalidPayloads = [
            '{"status":"planned"}' => ['status' => 'planned'],
            '{"version":"2","status":"planned"}' => ['version' => '2', 'status' => 'planned'],
            '{"version":2,"status":"planned","review":"post-review-token-7"}' => [
                'version' => 2,
                'status' => 'planned',
                'review' => 'post-review-token-7',
            ],
            '{"version":2,"status":"blocked"}' => ['version' => 2, 'status' => 'blocked'],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $preview = $this->postPreview();
        $client->http->json(422, $invalid);
        for ($index = 0; $index < 4; $index++) {
            $client->http->json(422, $invalid);
        }
        $client->http->json(404, $missing);
        $retrying->http->json(409, $conflict);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['preview' => $preview]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->preview($invalidId, $attrs), $message);
        }
        $this->assertTypeError(
            fn () => $client->posts->preview(7, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->preview(7, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->preview('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $this->assertApiFailure(
            fn () => $client->posts->preview('p/1 +@.v1', $attrs),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid Feedback parameters',
            $invalid['errors'],
        );
        foreach ($invalidPayloads as $payload) {
            $this->assertApiFailure(
                fn () => $client->posts->preview(7, $payload),
                UnprocessableEntityError::class,
                422,
                'invalid_record',
                'Invalid Feedback parameters',
                $invalid['errors'],
            );
        }
        self::assertSame($originalAttrs, $attrs);
        $this->assertApiFailure(
            fn () => $retrying->posts->preview(7, ['version' => 1, 'status' => 'planned']),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $this->assertApiFailure(
            fn () => $client->posts->preview(99, $attrs),
            NotFoundError::class,
            404,
            'not_found',
            "Couldn't find Post",
            $missing['errors'],
        );
        $this->assertApiFailure(
            fn () => $readonly->posts->preview(7, ['version' => 5, 'status' => 'planned']),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->posts->preview(7, ['version' => 5, 'status' => 'planned']),
            PermissionError::class,
            403,
            'action_forbidden',
            'Feedback access denied',
            $forbidden['errors'],
            ['oauth-no-publish'],
        );
        self::assertSame(
            $preview,
            $retrying->posts->preview(7, ['version' => 6, 'status' => 'planned']),
        );
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(3, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->posts->preview(7, ['version' => 7, 'status' => 'planned']),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        try {
            $retrying->posts->preview(7, ['version' => 8, 'status' => 'planned']);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(6, $requests);
        $expectedClient = [
            ['POST', $encodedUrl, $previewBody],
        ];
        foreach (array_keys($invalidPayloads) as $body) {
            $expectedClient[] = ['POST', $url, $body];
        }
        $expectedClient[] = ['POST', $missingUrl, $previewBody];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"version":5,"status":"planned"}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"version":5,"status":"planned"}',
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(5, $retryingRequests);
        $expectedRetrying = [
            ['POST', $url, '{"version":1,"status":"planned"}'],
            ['POST', $url, '{"version":6,"status":"planned"}'],
            ['POST', $url, '{"version":6,"status":"planned"}'],
            ['POST', $url, '{"version":7,"status":"planned"}'],
            ['POST', $url, '{"version":8,"status":"planned"}'],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(13, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/preview', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            foreach (['/publish', '/unpublish', '/status_preview', '/change_status'] as $action) {
                self::assertStringNotContainsString($action, $request->url);
            }
        }
    }

    public function testRES_419_posts_publish_publishes_the_reviewed_version_and_unwraps_the_published_post_envelope(): void
    {
        $client = new TestClient();
        $published = $this->publishedPost();
        $client->http->json(200, ['post' => $published, 'extra' => 'ignored']);
        $attrs = [
            'version' => 2,
            'status' => 'planned',
            'review' => 'post-review-token-7',
        ];
        $originalAttrs = $attrs;

        $result = $client->posts->publish(7, $attrs);

        self::assertSame($published, $result);
        self::assertSame('published', $result['state']);
        self::assertSame(3, $result['version']);
        self::assertSame('planned', $result['status']);
        self::assertSame($this->draftPost()['draft'], $result['live']);
        self::assertSame($originalAttrs, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/7/publish',
            '{"version":2,"status":"planned","review":"post-review-token-7"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_420_posts_publish_rejects_stale_or_mismatched_reviews_and_versions_validates_inputs_enforces_permissions_and_applies_write_retry_rules(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/7/publish';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1/publish';
        $missingUrl = 'https://api.getgist.com/posts/99/publish';
        $publishBody = '{"version":2,"status":"planned","review":"post-review-token-7"}';
        $attrs = [
            'version' => 2,
            'status' => 'planned',
            'review' => 'post-review-token-7',
        ];
        $originalAttrs = $attrs;
        $invalidPayloads = [
            '{"version":2,"status":"planned"}' => ['version' => 2, 'status' => 'planned'],
            '{"version":2,"status":"planned","review":"   "}' => [
                'version' => 2,
                'status' => 'planned',
                'review' => '   ',
            ],
            '{"version":2,"status":"planned","review":"post-review-token-7","extra":true}' => [
                'version' => 2,
                'status' => 'planned',
                'review' => 'post-review-token-7',
                'extra' => true,
            ],
            '{"version":"2","status":"planned","review":"post-review-token-7"}' => [
                'version' => '2',
                'status' => 'planned',
                'review' => 'post-review-token-7',
            ],
            '{"version":2,"status":"blocked","review":"post-review-token-7"}' => [
                'version' => 2,
                'status' => 'blocked',
                'review' => 'post-review-token-7',
            ],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $published = $this->publishedPost();
        $client->http->json(422, $invalid);
        for ($index = 0; $index < 5; $index++) {
            $client->http->json(422, $invalid);
        }
        $client->http->json(404, $missing);
        for ($index = 0; $index < 3; $index++) {
            $retrying->http->json(409, $conflict);
        }
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['post' => $published]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->publish($invalidId, $attrs), $message);
        }
        $this->assertTypeError(
            fn () => $client->posts->publish(7, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->publish(7, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->publish('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $this->assertApiFailure(
            fn () => $client->posts->publish('p/1 +@.v1', $attrs),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid Feedback parameters',
            $invalid['errors'],
        );
        foreach ($invalidPayloads as $payload) {
            $this->assertApiFailure(
                fn () => $client->posts->publish(7, $payload),
                UnprocessableEntityError::class,
                422,
                'invalid_record',
                'Invalid Feedback parameters',
                $invalid['errors'],
            );
        }
        self::assertSame($originalAttrs, $attrs);
        $conflicts = [
            ['version' => 2, 'status' => 'planned', 'review' => 'stale-review'],
            ['version' => 1, 'status' => 'planned', 'review' => 'post-review-token-7'],
            ['version' => 2, 'status' => 'in_progress', 'review' => 'post-review-token-7'],
        ];
        foreach ($conflicts as $conflictAttrs) {
            $this->assertApiFailure(
                fn () => $retrying->posts->publish(7, $conflictAttrs),
                ApiError::class,
                409,
                'not_valid',
                'Feedback changed or already exists',
                $conflict['errors'],
            );
        }
        self::assertSame(3, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $this->assertApiFailure(
            fn () => $client->posts->publish(99, $attrs),
            NotFoundError::class,
            404,
            'not_found',
            "Couldn't find Post",
            $missing['errors'],
        );
        $permissionAttrs = [
            'version' => 5,
            'status' => 'planned',
            'review' => 'post-review-token-7',
        ];
        $this->assertApiFailure(
            fn () => $readonly->posts->publish(7, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->posts->publish(7, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'Feedback access denied',
            $forbidden['errors'],
            ['oauth-no-publish'],
        );
        self::assertSame(
            $published,
            $retrying->posts->publish(7, [
                'version' => 6,
                'status' => 'planned',
                'review' => 'post-review-token-7',
            ]),
        );
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(5, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->posts->publish(7, [
                'version' => 7,
                'status' => 'planned',
                'review' => 'post-review-token-7',
            ]),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        try {
            $retrying->posts->publish(7, [
                'version' => 8,
                'status' => 'planned',
                'review' => 'post-review-token-7',
            ]);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(7, $requests);
        $expectedClient = [
            ['POST', $encodedUrl, $publishBody],
        ];
        foreach (array_keys($invalidPayloads) as $body) {
            $expectedClient[] = ['POST', $url, $body];
        }
        $expectedClient[] = ['POST', $missingUrl, $publishBody];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"version":5,"status":"planned","review":"post-review-token-7"}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"version":5,"status":"planned","review":"post-review-token-7"}',
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(7, $retryingRequests);
        $expectedRetrying = [
            ['POST', $url, '{"version":2,"status":"planned","review":"stale-review"}'],
            ['POST', $url, '{"version":1,"status":"planned","review":"post-review-token-7"}'],
            ['POST', $url, '{"version":2,"status":"in_progress","review":"post-review-token-7"}'],
            ['POST', $url, '{"version":6,"status":"planned","review":"post-review-token-7"}'],
            ['POST', $url, '{"version":6,"status":"planned","review":"post-review-token-7"}'],
            ['POST', $url, '{"version":7,"status":"planned","review":"post-review-token-7"}'],
            ['POST', $url, '{"version":8,"status":"planned","review":"post-review-token-7"}'],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(16, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/publish', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            foreach (['/preview', '/unpublish', '/status_preview', '/change_status'] as $action) {
                self::assertStringNotContainsString($action, $request->url);
            }
        }
    }

    public function testRES_421_posts_unpublish_unpublishes_the_expected_version_and_unwraps_the_unpublished_post_envelope(): void
    {
        $client = new TestClient();
        $unpublished = $this->unpublishedPost();
        $client->http->json(200, ['post' => $unpublished, 'extra' => 'ignored']);
        $attrs = ['version' => 4];
        $originalAttrs = $attrs;

        $result = $client->posts->unpublish(8, $attrs);

        self::assertSame($unpublished, $result);
        self::assertSame('unpublished', $result['state']);
        self::assertSame(5, $result['version']);
        self::assertSame('in_progress', $result['status']);
        self::assertSame($this->livePost()['draft'], $result['draft']);
        self::assertSame($this->livePost()['live'], $result['live']);
        self::assertSame($originalAttrs, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/unpublish',
            '{"version":4}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_422_posts_unpublish_sends_only_version_validates_inputs_enforces_permissions_and_never_retries_an_uncertain_unpublish(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/8/unpublish';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1/unpublish';
        $draftUrl = 'https://api.getgist.com/posts/7/unpublish';
        $missingUrl = 'https://api.getgist.com/posts/99/unpublish';
        $attrs = ['version' => 4];
        $originalAttrs = $attrs;
        $invalidPayloads = [
            '{}' => [],
            '{"version":"4"}' => ['version' => '4'],
            '{"version":4,"status":"planned"}' => ['version' => 4, 'status' => 'planned'],
            '{"version":4,"review":"post-review-token-7"}' => [
                'version' => 4,
                'review' => 'post-review-token-7',
            ],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $unpublished = $this->unpublishedPost();
        $client->http->json(422, $invalid);
        for ($index = 0; $index < 4; $index++) {
            $client->http->json(422, $invalid);
        }
        $client->http->json(409, $conflict);
        $client->http->json(404, $missing);
        $retrying->http->json(409, $conflict);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['post' => $unpublished]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->unpublish($invalidId, $attrs), $message);
        }
        $this->assertTypeError(
            fn () => $client->posts->unpublish(8, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->unpublish(8, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->unpublish('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $this->assertApiFailure(
            fn () => $client->posts->unpublish('p/1 +@.v1', $attrs),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid Feedback parameters',
            $invalid['errors'],
        );
        foreach ($invalidPayloads as $payload) {
            $this->assertApiFailure(
                fn () => $client->posts->unpublish(8, $payload),
                UnprocessableEntityError::class,
                422,
                'invalid_record',
                'Invalid Feedback parameters',
                $invalid['errors'],
            );
        }
        self::assertSame($originalAttrs, $attrs);
        $this->assertApiFailure(
            fn () => $retrying->posts->unpublish(8, ['version' => 3]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $this->assertApiFailure(
            fn () => $client->posts->unpublish(7, ['version' => 2]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        $this->assertApiFailure(
            fn () => $client->posts->unpublish(99, $attrs),
            NotFoundError::class,
            404,
            'not_found',
            "Couldn't find Post",
            $missing['errors'],
        );
        $this->assertApiFailure(
            fn () => $readonly->posts->unpublish(8, ['version' => 5]),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->posts->unpublish(8, ['version' => 5]),
            PermissionError::class,
            403,
            'action_forbidden',
            'Feedback access denied',
            $forbidden['errors'],
            ['oauth-no-publish'],
        );
        self::assertSame($unpublished, $retrying->posts->unpublish(8, ['version' => 6]));
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(3, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->posts->unpublish(8, ['version' => 7]),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        try {
            $retrying->posts->unpublish(8, ['version' => 8]);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(7, $requests);
        $expectedClient = [
            ['POST', $encodedUrl, '{"version":4}'],
        ];
        foreach (array_keys($invalidPayloads) as $body) {
            $expectedClient[] = ['POST', $url, $body];
        }
        $expectedClient[] = ['POST', $draftUrl, '{"version":2}'];
        $expectedClient[] = ['POST', $missingUrl, '{"version":4}'];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"version":5}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"version":5}',
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(5, $retryingRequests);
        $expectedRetrying = [
            ['POST', $url, '{"version":3}'],
            ['POST', $url, '{"version":6}'],
            ['POST', $url, '{"version":6}'],
            ['POST', $url, '{"version":7}'],
            ['POST', $url, '{"version":8}'],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(14, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/unpublish', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            foreach (['/preview', '/publish', '/status_preview', '/change_status'] as $action) {
                self::assertStringNotContainsString($action, $request->url);
            }
        }
    }

    public function testRES_423_posts_status_preview_previews_with_explicit_false_update_both_and_unwraps_the_preview(): void
    {
        $client = new TestClient();
        $preview = $this->statusPreview();
        $client->http->json(200, ['preview' => $preview, 'extra' => 'ignored']);
        $attrs = ['version' => 4, 'status' => 'planned', 'update_both' => false];
        $originalAttrs = $attrs;

        $result = $client->posts->statusPreview(8, $attrs);

        self::assertSame($preview, $result);
        self::assertSame('status-review-token-8', $result['review']);
        self::assertSame('planned', $result['next_post']);
        self::assertSame('published', $result['state']);
        self::assertTrue($result['can_update_both']);
        self::assertSame($originalAttrs, $attrs);
        self::assertFalse($attrs['update_both']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/status_preview',
            '{"version":4,"status":"planned","update_both":false}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertStringContainsString('"update_both":false', (string) $request->body);
        $decoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(false, $decoded['update_both']);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_424_posts_status_preview_requires_version_and_status_preserves_update_both_rules_enforces_permissions_and_applies_write_retry_rules(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/8/status_preview';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1/status_preview';
        $draftUrl = 'https://api.getgist.com/posts/7/status_preview';
        $missingUrl = 'https://api.getgist.com/posts/99/status_preview';
        $statusBody = '{"version":4,"status":"planned","update_both":false}';
        $attrs = ['version' => 4, 'status' => 'planned', 'update_both' => false];
        $originalAttrs = $attrs;
        $invalidPayloads = [
            '{"status":"planned","update_both":false}' => [
                'status' => 'planned',
                'update_both' => false,
            ],
            '{"version":0,"status":"planned","update_both":false}' => [
                'version' => 0,
                'status' => 'planned',
                'update_both' => false,
            ],
            '{"version":4,"status":"planned","update_both":"no"}' => [
                'version' => 4,
                'status' => 'planned',
                'update_both' => 'no',
            ],
            '{"version":4,"status":"planned","update_both":false,"review":"status-review-token-8"}' => [
                'version' => 4,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ],
            '{"version":4,"status":"blocked","update_both":false}' => [
                'version' => 4,
                'status' => 'blocked',
                'update_both' => false,
            ],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $preview = $this->statusPreview();
        $client->http->json(422, $invalid);
        for ($index = 0; $index < 5; $index++) {
            $client->http->json(422, $invalid);
        }
        $client->http->json(409, $conflict);
        $client->http->json(409, $conflict);
        $client->http->json(404, $missing);
        $retrying->http->json(409, $conflict);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['preview' => $preview]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->statusPreview($invalidId, $attrs), $message);
        }
        $this->assertTypeError(
            fn () => $client->posts->statusPreview(8, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->statusPreview(8, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->statusPreview('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $this->assertApiFailure(
            fn () => $client->posts->statusPreview('p/1 +@.v1', $attrs),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid Feedback parameters',
            $invalid['errors'],
        );
        foreach ($invalidPayloads as $payload) {
            $this->assertApiFailure(
                fn () => $client->posts->statusPreview(8, $payload),
                UnprocessableEntityError::class,
                422,
                'invalid_record',
                'Invalid Feedback parameters',
                $invalid['errors'],
            );
        }
        self::assertSame($originalAttrs, $attrs);
        $this->assertApiFailure(
            fn () => $retrying->posts->statusPreview(8, [
                'version' => 3,
                'status' => 'planned',
                'update_both' => false,
            ]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        self::assertSame(1, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $this->assertApiFailure(
            fn () => $client->posts->statusPreview(7, [
                'version' => 2,
                'status' => 'planned',
                'update_both' => false,
            ]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        $this->assertApiFailure(
            fn () => $client->posts->statusPreview(8, [
                'version' => 4,
                'status' => 'planned',
                'update_both' => true,
            ]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        $this->assertApiFailure(
            fn () => $client->posts->statusPreview(99, $attrs),
            NotFoundError::class,
            404,
            'not_found',
            "Couldn't find Post",
            $missing['errors'],
        );
        $permissionAttrs = [
            'version' => 5,
            'status' => 'planned',
            'update_both' => false,
        ];
        $this->assertApiFailure(
            fn () => $readonly->posts->statusPreview(8, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->posts->statusPreview(8, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'Feedback access denied',
            $forbidden['errors'],
            ['oauth-no-publish'],
        );
        self::assertSame(
            $preview,
            $retrying->posts->statusPreview(8, [
                'version' => 6,
                'status' => 'planned',
                'update_both' => false,
            ]),
        );
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(3, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->posts->statusPreview(8, [
                'version' => 7,
                'status' => 'planned',
                'update_both' => false,
            ]),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        try {
            $retrying->posts->statusPreview(8, [
                'version' => 8,
                'status' => 'planned',
                'update_both' => false,
            ]);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(9, $requests);
        $expectedClient = [
            ['POST', $encodedUrl, $statusBody],
        ];
        foreach (array_keys($invalidPayloads) as $body) {
            $expectedClient[] = ['POST', $url, $body];
        }
        $expectedClient[] = [
            'POST',
            $draftUrl,
            '{"version":2,"status":"planned","update_both":false}',
        ];
        $expectedClient[] = [
            'POST',
            $url,
            '{"version":4,"status":"planned","update_both":true}',
        ];
        $expectedClient[] = ['POST', $missingUrl, $statusBody];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"version":5,"status":"planned","update_both":false}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"version":5,"status":"planned","update_both":false}',
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(5, $retryingRequests);
        $expectedRetrying = [
            ['POST', $url, '{"version":3,"status":"planned","update_both":false}'],
            ['POST', $url, '{"version":6,"status":"planned","update_both":false}'],
            ['POST', $url, '{"version":6,"status":"planned","update_both":false}'],
            ['POST', $url, '{"version":7,"status":"planned","update_both":false}'],
            ['POST', $url, '{"version":8,"status":"planned","update_both":false}'],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(16, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/status_preview', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            foreach (['/preview', '/publish', '/unpublish', '/change_status'] as $action) {
                self::assertStringNotContainsString($action, $request->url);
            }
        }
    }

    public function testRES_425_posts_change_status_applies_the_caller_approved_status_change_and_unwraps_the_updated_post(): void
    {
        $client = new TestClient();
        $changed = $this->changedStatusPost();
        $client->http->json(200, ['post' => $changed, 'extra' => 'ignored']);
        $attrs = [
            'version' => 4,
            'status' => 'planned',
            'update_both' => false,
            'review' => 'status-review-token-8',
        ];
        $originalAttrs = $attrs;

        $result = $client->posts->changeStatus(8, $attrs);

        self::assertSame($changed, $result);
        self::assertSame('published', $result['state']);
        self::assertSame(5, $result['version']);
        self::assertSame('planned', $result['status']);
        self::assertSame($this->livePost()['draft'], $result['draft']);
        self::assertSame($this->livePost()['live'], $result['live']);
        self::assertSame($originalAttrs, $attrs);
        self::assertFalse($attrs['update_both']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/change_status',
            '{"version":4,"status":"planned","update_both":false,"review":"status-review-token-8"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_426_posts_change_status_rejects_missing_or_stale_reviews_and_versions_validates_inputs_enforces_permissions_and_applies_write_retry_rules(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-publish');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/posts/8/change_status';
        $encodedUrl = 'https://api.getgist.com/posts/p%2F1%20%2B%40%2Ev1/change_status';
        $draftUrl = 'https://api.getgist.com/posts/7/change_status';
        $missingUrl = 'https://api.getgist.com/posts/99/change_status';
        $changeBody = '{"version":4,"status":"planned","update_both":false,"review":"status-review-token-8"}';
        $attrs = [
            'version' => 4,
            'status' => 'planned',
            'update_both' => false,
            'review' => 'status-review-token-8',
        ];
        $originalAttrs = $attrs;
        $invalidPayloads = [
            '{"status":"planned"}' => ['status' => 'planned'],
            '{"version":4,"status":"planned","review":"   "}' => [
                'version' => 4,
                'status' => 'planned',
                'review' => '   ',
            ],
            '{"version":"4","status":"planned","review":"status-review-token-8"}' => [
                'version' => '4',
                'status' => 'planned',
                'review' => 'status-review-token-8',
            ],
            '{"version":4,"status":"planned","review":"status-review-token-8","extra":true}' => [
                'version' => 4,
                'status' => 'planned',
                'review' => 'status-review-token-8',
                'extra' => true,
            ],
            '{"version":4,"status":"blocked","review":"status-review-token-8"}' => [
                'version' => 4,
                'status' => 'blocked',
                'review' => 'status-review-token-8',
            ],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'post',
                'value' => null,
                'message' => 'Feedback changed or already exists',
            ]],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $missing = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Post",
            ]],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $changed = $this->changedStatusPost();
        $client->http->json(422, $invalid);
        for ($index = 0; $index < 5; $index++) {
            $client->http->json(422, $invalid);
        }
        $client->http->json(409, $conflict);
        $client->http->json(404, $missing);
        for ($index = 0; $index < 3; $index++) {
            $retrying->http->json(409, $conflict);
        }
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['post' => $changed]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(403, $forbidden);

        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->changeStatus($invalidId, $attrs), $message);
        }
        $this->assertTypeError(
            fn () => $client->posts->changeStatus(8, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->changeStatus(8, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->changeStatus('.', 'bad'),
            'id is invalid',
        );
        self::assertSame(0, $client->http->requestCount());

        $this->assertApiFailure(
            fn () => $client->posts->changeStatus('p/1 +@.v1', $attrs),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid Feedback parameters',
            $invalid['errors'],
        );
        foreach ($invalidPayloads as $payload) {
            $this->assertApiFailure(
                fn () => $client->posts->changeStatus(8, $payload),
                UnprocessableEntityError::class,
                422,
                'invalid_record',
                'Invalid Feedback parameters',
                $invalid['errors'],
            );
        }
        self::assertSame($originalAttrs, $attrs);
        $conflicts = [
            [
                'version' => 4,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'stale-status-review',
            ],
            [
                'version' => 3,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ],
            [
                'version' => 4,
                'status' => 'in_progress',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ],
        ];
        foreach ($conflicts as $conflictAttrs) {
            $this->assertApiFailure(
                fn () => $retrying->posts->changeStatus(8, $conflictAttrs),
                ApiError::class,
                409,
                'not_valid',
                'Feedback changed or already exists',
                $conflict['errors'],
            );
        }
        self::assertSame(3, $retrying->http->requestCount());
        self::assertSame([], $retrying->pauses);
        $this->assertApiFailure(
            fn () => $client->posts->changeStatus(7, [
                'version' => 2,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-7',
            ]),
            ApiError::class,
            409,
            'not_valid',
            'Feedback changed or already exists',
            $conflict['errors'],
        );
        $this->assertApiFailure(
            fn () => $client->posts->changeStatus(99, $attrs),
            NotFoundError::class,
            404,
            'not_found',
            "Couldn't find Post",
            $missing['errors'],
        );
        $permissionAttrs = [
            'version' => 5,
            'status' => 'planned',
            'update_both' => false,
            'review' => 'status-review-token-8',
        ];
        $this->assertApiFailure(
            fn () => $readonly->posts->changeStatus(8, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->posts->changeStatus(8, $permissionAttrs),
            PermissionError::class,
            403,
            'action_forbidden',
            'Feedback access denied',
            $forbidden['errors'],
            ['oauth-no-publish'],
        );
        self::assertSame(
            $changed,
            $retrying->posts->changeStatus(8, [
                'version' => 6,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ]),
        );
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(5, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->posts->changeStatus(8, [
                'version' => 7,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ]),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        try {
            $retrying->posts->changeStatus(8, [
                'version' => 8,
                'status' => 'planned',
                'update_both' => false,
                'review' => 'status-review-token-8',
            ]);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
            self::assertStringNotContainsString('tok', (string) $error);
        }
        self::assertSame($countAfterRetry + 2, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        self::assertSame([], $client->pauses);
        self::assertSame([], $readonly->pauses);
        self::assertSame([], $oauth->pauses);
        self::assertSame($originalAttrs, $attrs);
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden(
                $instance,
                ['tok', 'sk-gist-read-only', 'oauth-no-publish'],
            );
        }

        $requests = $client->http->requests();
        self::assertCount(8, $requests);
        $expectedClient = [
            ['POST', $encodedUrl, $changeBody],
        ];
        foreach (array_keys($invalidPayloads) as $body) {
            $expectedClient[] = ['POST', $url, $body];
        }
        $expectedClient[] = [
            'POST',
            $draftUrl,
            '{"version":2,"status":"planned","update_both":false,"review":"status-review-token-7"}',
        ];
        $expectedClient[] = ['POST', $missingUrl, $changeBody];
        foreach ($expectedClient as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($requests[$index], $method, $urlExpected, $body);
        }
        $this->assertSingleRequest(
            $readonly,
            'POST',
            $url,
            '{"version":5,"status":"planned","update_both":false,"review":"status-review-token-8"}',
            'Bearer sk-gist-read-only',
        );
        $this->assertSingleRequest(
            $oauth,
            'POST',
            $url,
            '{"version":5,"status":"planned","update_both":false,"review":"status-review-token-8"}',
            'Bearer oauth-no-publish',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(7, $retryingRequests);
        $expectedRetrying = [
            ['POST', $url, '{"version":4,"status":"planned","update_both":false,"review":"stale-status-review"}'],
            ['POST', $url, '{"version":3,"status":"planned","update_both":false,"review":"status-review-token-8"}'],
            ['POST', $url, '{"version":4,"status":"in_progress","update_both":false,"review":"status-review-token-8"}'],
            ['POST', $url, '{"version":6,"status":"planned","update_both":false,"review":"status-review-token-8"}'],
            ['POST', $url, '{"version":6,"status":"planned","update_both":false,"review":"status-review-token-8"}'],
            ['POST', $url, '{"version":7,"status":"planned","update_both":false,"review":"status-review-token-8"}'],
            ['POST', $url, '{"version":8,"status":"planned","update_both":false,"review":"status-review-token-8"}'],
        ];
        foreach ($expectedRetrying as $index => [$method, $urlExpected, $body]) {
            $this->assertRequest($retryingRequests[$index], $method, $urlExpected, $body);
        }
        $all = array_merge(
            $requests,
            $readonly->http->requests(),
            $oauth->http->requests(),
            $retryingRequests,
        );
        self::assertCount(17, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/change_status', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            foreach (['/preview', '/publish', '/unpublish', '/status_preview'] as $action) {
                self::assertStringNotContainsString($action, $request->url);
            }
        }
    }

    public function testPostsExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(Posts::class, $client->posts);
        self::assertSame($client->posts, $client->posts);
        self::assertStringNotContainsString('tok', (string) $client->posts);
        self::assertStringNotContainsString('tok', var_export($client->posts, true));
        self::assertStringNotContainsString('tok', print_r($client->posts, true));
        foreach (['preview', 'publish', 'unpublish', 'statusPreview', 'changeStatus'] as $method) {
            self::assertTrue(method_exists($client->posts, $method));
        }
        self::assertSame(0, $client->http->requestCount());
    }

    public function testPostsRejectInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();
        $attrs = ['idea_id' => 42];

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->posts->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->posts->update($invalid, $attrs),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->preview($invalid, $attrs),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->publish($invalid, $attrs),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->unpublish($invalid, $attrs),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->statusPreview($invalid, $attrs),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->changeStatus($invalid, $attrs),
                $message,
            );
        }
        $this->assertTypeError(
            fn () => $client->posts->create('bad'),
            'attributes must be an associative array',
        );
        foreach (['update', 'preview', 'publish', 'unpublish', 'statusPreview', 'changeStatus'] as $method) {
            $this->assertTypeError(
                fn () => $client->posts->{$method}(42, 'bad'),
                'attributes must be an associative array',
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->{$method}(42, ['not', 'a', 'map']),
                'attributes must be an associative array',
            );
            $this->assertInvalidArgument(
                fn () => $client->posts->{$method}('.', 'bad'),
                'id is invalid',
            );
        }
        $this->assertInvalidArgument(
            fn () => $client->posts->create(['not', 'a', 'map']),
            'attributes must be an associative array',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function postPreview(): array
    {
        return [
            'post' => $this->draftPost(),
            'status' => 'planned',
            'idea_status' => 'open',
            'audience' => [
                'news_center_id' => null,
                'ideas_on' => true,
                'roadmap_on' => true,
                'show_considering' => false,
                'site_live' => false,
            ],
            'names' => [],
            'image_alts' => [],
            'links' => [],
            'images' => 0,
            'review' => 'post-review-token-7',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPreview(): array
    {
        return [
            'topic_id' => 57,
            'idea' => 'planned',
            'next_idea' => 'planned',
            'post' => 'in_progress',
            'next_post' => 'planned',
            'state' => 'published',
            'live_title' => 'Scheduled exports',
            'can_update_both' => true,
            'notification' => 'followers',
            'review' => 'status-review-token-8',
            'stops_release' => false,
            'shared_release' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function publishedPost(): array
    {
        return array_merge($this->draftPost(), [
            'state' => 'published',
            'version' => 3,
            'live' => $this->draftPost()['draft'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function unpublishedPost(): array
    {
        return array_merge($this->livePost(), [
            'state' => 'unpublished',
            'version' => 5,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function changedStatusPost(): array
    {
        return array_merge($this->livePost(), [
            'status' => 'planned',
            'version' => 5,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function draftPost(): array
    {
        return [
            'id' => 7,
            'idea_id' => 42,
            'state' => 'draft',
            'version' => 2,
            'status' => 'planned',
            'draft' => [
                'title' => 'Export filtered report',
                'body_html' => '<p>Download the selected rows.</p>',
                'board_id' => 3,
                'assignee_id' => 5,
            ],
            'live' => null,
            'votes' => 12,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondDraftPost(): array
    {
        $post = $this->draftPost();
        $post['id'] = 9;
        $post['idea_id'] = 58;
        $post['draft']['title'] = 'Scheduled exports';

        return $post;
    }

    /**
     * @return array<string, mixed>
     */
    private function livePost(): array
    {
        $draft = [
            'title' => 'Scheduled exports',
            'body_html' => '<p>Run exports on a schedule.</p>',
            'board_id' => 3,
            'assignee_id' => null,
        ];

        return [
            'id' => 8,
            'idea_id' => 57,
            'state' => 'published',
            'version' => 4,
            'status' => 'in_progress',
            'draft' => $draft,
            'live' => $draft,
            'votes' => 8,
        ];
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
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertStringStartsWith('gist-api-php/1.1.0 php/', $request->headers['User-Agent'] ?? '');
        if ($body === null) {
            self::assertArrayNotHasKey('Content-Type', $request->headers);
            self::assertArrayNotHasKey('Content-Length', $request->headers);
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertSame((string) strlen($body), $request->headers['Content-Length'] ?? null);
        }

        return $request;
    }

    /**
     * @param list<string> $credentials
     */
    private function assertCredentialsHidden(TestClient $client, array $credentials): void
    {
        foreach ([
            (string) $client,
            var_export($client, true),
            print_r($client, true),
            (string) $client->posts,
            var_export($client->posts, true),
            print_r($client->posts, true),
        ] as $text) {
            foreach ($credentials as $credential) {
                self::assertSame(
                    0,
                    preg_match('/\b' . preg_quote($credential, '/') . '\b/', $text),
                    'Credential leaked in client representation',
                );
            }
        }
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

    /**
     * @param class-string<ApiError> $class
     * @param list<array<string, mixed>> $errors
     * @param list<string> $credentials
     */
    private function assertApiFailure(
        callable $call,
        string $class,
        int $status,
        ?string $apiCode,
        string $message,
        array $errors,
        array $credentials = ['tok'],
    ): void {
        try {
            $call();
            self::fail('Expected ' . $class);
        } catch (\Throwable $error) {
            self::assertSame($class, $error::class);
            self::assertInstanceOf(ApiError::class, $error);
            self::assertSame($status, $error->status);
            self::assertSame($apiCode, $error->apiCode);
            self::assertSame($message, $error->getMessage());
            self::assertSame($errors, $error->errors);
            foreach ($credentials as $credential) {
                self::assertStringNotContainsString($credential, (string) $error);
            }
        }
    }
}
