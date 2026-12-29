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
        self::assertStringStartsWith('gist-api-php/1.0.0 php/', $request->headers['User-Agent'] ?? '');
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

    public function testPostsExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(Posts::class, $client->posts);
        self::assertSame($client->posts, $client->posts);
        self::assertStringNotContainsString('tok', (string) $client->posts);
        self::assertStringNotContainsString('tok', var_export($client->posts, true));
        self::assertStringNotContainsString('tok', print_r($client->posts, true));
        foreach (['preview', 'publish', 'unpublish', 'statusPreview', 'changeStatus'] as $method) {
            self::assertFalse(method_exists($client->posts, $method));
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
        }
        $this->assertTypeError(
            fn () => $client->posts->create('bad'),
            'attributes must be an associative array',
        );
        $this->assertTypeError(
            fn () => $client->posts->update(42, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->create(['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->update(42, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->posts->update('.', 'bad'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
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
        self::assertStringStartsWith('gist-api-php/1.0.0 php/', $request->headers['User-Agent'] ?? '');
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
                self::assertStringNotContainsString($credential, $text);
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
}
