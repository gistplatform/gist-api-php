<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\NewsItems;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class NewsItemsTest extends TestCase
{
    public function testRES_217_news_items_list_requests_items_for_news_center_with_query_params(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'news_items' => [['id' => 11, 'title' => 'Shipping update']],
            'page' => (object) [],
        ]);

        $page = $client->newsItems->list(7, ['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 11, 'title' => 'Shipping update']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/news_centers/7/news_items?page=2&per_page=10',
            null,
        );
    }

    public function testRES_218_news_items_list_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->list(null),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->list('.'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_219_news_items_find_fetches_by_id_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_item' => ['id' => 11, 'title' => 'Shipping update']]);

        $result = $client->newsItems->find(7, 11);

        self::assertSame(['id' => 11, 'title' => 'Shipping update'], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/news_centers/7/news_items/11',
            null,
        );
    }

    public function testRES_220_news_items_find_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(null, 11),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->find('.', 11),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_221_news_items_find_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(7, null),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->find(7, '.'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_222_news_items_create_posts_keyword_attributes_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['news_item' => ['id' => 11, 'title' => 'Shipping update']]);

        $result = $client->newsItems->create(7, title: 'Shipping update');

        self::assertSame(['id' => 11, 'title' => 'Shipping update'], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/news_centers/7/news_items',
            '{"title":"Shipping update"}',
        );
    }

    public function testRES_223_news_items_create_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->create(null, title: 'Shipping update'),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->create('.', title: 'Shipping update'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_224_news_items_create_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->newsItems->create(7, title: 'Shipping update');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_225_news_items_update_patches_keyword_attributes_and_unwraps_news_item(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_item' => ['id' => 11, 'title' => 'Updated']]);

        $result = $client->newsItems->update(7, 11, title: 'Updated');

        self::assertSame(['id' => 11, 'title' => 'Updated'], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/news_centers/7/news_items/11',
            '{"title":"Updated"}',
        );
    }

    public function testRES_226_news_items_update_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(null, 11, title: 'Updated'),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->update('.', 11, title: 'Updated'),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_227_news_items_update_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(7, null, title: 'Updated'),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->update(7, '.', title: 'Updated'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_228_news_items_update_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['x']]);

        try {
            $client->newsItems->update(7, 11, title: 'Updated');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('x', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_229_news_items_delete_deletes_item_and_returns_whole_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['message' => 'News item deleted successfully.']);

        $result = $client->newsItems->delete(7, 11);

        self::assertSame(['message' => 'News item deleted successfully.'], $result);
        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/news_centers/7/news_items/11',
            null,
        );
    }

    public function testRES_230_news_items_delete_rejects_null_and_dot_news_center_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(null, 11),
            'news_center_id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete('.', 11),
            'news_center_id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_231_news_items_delete_rejects_null_and_dot_id(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(7, null),
            'id is required',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->delete(7, '.'),
            'id is invalid',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_232_news_items_delete_raises_on_http_200_errors_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->newsItems->delete(7, 11);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_427_news_items_shipping_preview_previews_ordered_idea_ids_with_explicit_false_and_unwraps_preview_without_publishing(): void
    {
        $client = new TestClient();
        $preview = [
            'review' => 'shipping-review-token-3',
            'changes' => [
                [
                    'topic_id' => 42,
                    'idea' => 'open',
                    'next_idea' => 'shipped',
                    'post' => 'planned',
                    'next_post' => 'planned',
                    'state' => 'published',
                    'live_title' => 'Export reports',
                    'can_update_both' => true,
                    'notification' => 'followers',
                    'stops_release' => false,
                    'shared_release' => false,
                    'server_note' => 'kept',
                ],
                [
                    'topic_id' => 57,
                    'idea' => 'planned',
                    'next_idea' => 'shipped',
                    'post' => null,
                    'next_post' => null,
                    'state' => null,
                    'live_title' => null,
                    'can_update_both' => false,
                    'notification' => 'none',
                    'stops_release' => false,
                    'shared_release' => false,
                    'server_note' => 'kept-57',
                ],
            ],
            'server_extra' => 'kept',
        ];
        $client->http->json(200, ['preview' => $preview, 'outer_extra' => 'ignored']);
        $attrs = ['idea_ids' => [42, 57], 'ship_posts_on_publish' => false];
        $originalAttrs = $attrs;

        $result = $client->newsItems->shippingPreview(3, $attrs);

        self::assertSame($preview, $result);
        self::assertSame('shipping-review-token-3', $result['review']);
        self::assertSame([42, 57], array_column($result['changes'], 'topic_id'));
        self::assertSame('kept', $result['changes'][0]['server_note']);
        self::assertSame('kept', $result['server_extra']);
        self::assertArrayNotHasKey('outer_extra', $result);
        self::assertSame($originalAttrs, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/news_centers/3/news_items/shipping_preview',
            '{"idea_ids":[42,57],"ship_posts_on_publish":false}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('application/json', $request->headers['Accept'] ?? null);
        self::assertStringStartsWith('gist-api-php/1.0.0 php/', $request->headers['User-Agent'] ?? '');
        self::assertStringNotContainsString('?', $request->url);
        self::assertStringNotContainsString('shipping_review', (string) $request->body);
        self::assertStringNotContainsString('/publish', $request->url);
        self::assertDoesNotMatchRegularExpression('~/news_items/\d+~', $request->url);
        self::assertSame(1, $client->http->requestCount());
    }

    public function testRES_428_news_items_shipping_preview_omits_ship_posts_on_publish_when_absent_rejects_local_invalid_inputs_and_covers_duplicate_422_permissions_and_write_retries(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $oauth = new TestClient('oauth-no-news');
        $retrying = new TestClient(maxRetries: 2);
        $url = 'https://api.getgist.com/news_centers/3/news_items/shipping_preview';
        $encodedUrl = 'https://api.getgist.com/news_centers/launch%2F3%20%2B%40%2Ev1/news_items/shipping_preview';
        $preview = [
            'review' => 'shipping-review-token-3',
            'changes' => [['topic_id' => 42, 'next_idea' => 'shipped']],
        ];
        $omittedAttrs = ['idea_ids' => [57, 42]];
        $originalOmittedAttrs = $omittedAttrs;
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid News shipping parameters']],
        ];
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $oauthError = [
            'errors' => [['code' => 'authentication_failed', 'message' => 'Invalid access token']],
        ];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $cause = new RuntimeException('read timed out');
        $client->http->json(200, ['preview' => $preview]);
        $client->http->json(422, $invalid);
        $readonly->http->json(403, $readonlyError);
        $oauth->http->json(401, $oauthError);
        $retrying->http->json(429, ['message' => 'Too many requests']);
        $retrying->http->json(200, ['preview' => $preview]);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($cause));

        self::assertInstanceOf(NewsItems::class, $client->newsItems);
        self::assertSame($client->newsItems, $client->newsItems);
        foreach ([null, '', ' ', '.', '..'] as $invalidId) {
            $message = in_array($invalidId, [null, '', ' '], true)
                ? 'news_center_id is required'
                : 'news_center_id is invalid';
            $this->assertInvalidArgument(
                fn () => $client->newsItems->shippingPreview($invalidId, idea_ids: [42]),
                $message,
            );
        }
        $this->assertTypeError(
            fn () => $client->newsItems->shippingPreview(3, 'bad'),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview(3, ['not', 'a', 'map']),
            'attributes must be an associative array',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview('.', 'bad'),
            'news_center_id is invalid',
        );
        $mapReview = ['idea_ids' => [42], 'shipping_review' => 'never-send'];
        $originalMapReview = $mapReview;
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview(3, $mapReview),
            'shipping_review is not accepted',
        );
        self::assertSame($originalMapReview, $mapReview);
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview(3, ['idea_ids' => [42], 'shipping_review' => null]),
            'shipping_review is not accepted',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview(
                3,
                ['idea_ids' => [42]],
                shipping_review: 'never-send',
            ),
            'shipping_review is not accepted',
        );
        $this->assertInvalidArgument(
            fn () => $client->newsItems->shippingPreview(
                3,
                idea_ids: [42],
                shipping_review: 'never-send',
            ),
            'shipping_review is not accepted',
        );
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            self::assertSame(0, $instance->http->requestCount());
        }

        self::assertSame($preview, $client->newsItems->shippingPreview(3, $omittedAttrs));
        self::assertSame($originalOmittedAttrs, $omittedAttrs);
        $this->assertRequest($client->http->lastRequest(), 'POST', $url, '{"idea_ids":[57,42]}');

        $this->assertApiFailure(
            fn () => $client->newsItems->shippingPreview('launch/3 +@.v1', idea_ids: [42, 42]),
            UnprocessableEntityError::class,
            422,
            'invalid_record',
            'Invalid News shipping parameters',
            $invalid['errors'],
        );
        $this->assertApiFailure(
            fn () => $readonly->newsItems->shippingPreview(3, idea_ids: [7], ship_posts_on_publish: false),
            PermissionError::class,
            403,
            'action_forbidden',
            'This API key is read only',
            $readonlyError['errors'],
            ['sk-gist-read-only'],
        );
        $this->assertApiFailure(
            fn () => $oauth->newsItems->shippingPreview(3, idea_ids: [8]),
            AuthenticationError::class,
            401,
            'authentication_failed',
            'Invalid access token',
            $oauthError['errors'],
            ['oauth-no-news'],
        );
        self::assertSame(
            $preview,
            $retrying->newsItems->shippingPreview(
                3,
                idea_ids: [101, 102],
                ship_posts_on_publish: false,
            ),
        );
        self::assertSame([1.0], $retrying->pauses);
        $countAfterRetry = $retrying->http->requestCount();
        self::assertSame(2, $countAfterRetry);
        $this->assertApiFailure(
            fn () => $retrying->newsItems->shippingPreview(3, idea_ids: [201]),
            ServerError::class,
            503,
            null,
            'Unavailable',
            [],
        );
        self::assertSame($countAfterRetry + 1, $retrying->http->requestCount());
        self::assertSame([1.0], $retrying->pauses);
        try {
            $retrying->newsItems->shippingPreview(3, idea_ids: [202]);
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
        foreach ([$client, $readonly, $oauth, $retrying] as $instance) {
            $this->assertCredentialsHidden($instance, ['tok', 'sk-gist-read-only', 'oauth-no-news']);
        }

        $requests = $client->http->requests();
        self::assertCount(2, $requests);
        $this->assertRequest($requests[0], 'POST', $url, '{"idea_ids":[57,42]}');
        $this->assertRequest($requests[1], 'POST', $encodedUrl, '{"idea_ids":[42,42]}');
        $readonlyRequest = $readonly->http->lastRequest();
        $this->assertRequest(
            $readonlyRequest,
            'POST',
            $url,
            '{"idea_ids":[7],"ship_posts_on_publish":false}',
            'Bearer sk-gist-read-only',
        );
        $oauthRequest = $oauth->http->lastRequest();
        $this->assertRequest(
            $oauthRequest,
            'POST',
            $url,
            '{"idea_ids":[8]}',
            'Bearer oauth-no-news',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(4, $retryingRequests);
        $this->assertRequest(
            $retryingRequests[0],
            'POST',
            $url,
            '{"idea_ids":[101,102],"ship_posts_on_publish":false}',
        );
        $this->assertRequest(
            $retryingRequests[1],
            'POST',
            $url,
            '{"idea_ids":[101,102],"ship_posts_on_publish":false}',
        );
        $this->assertRequest($retryingRequests[2], 'POST', $url, '{"idea_ids":[201]}');
        $this->assertRequest($retryingRequests[3], 'POST', $url, '{"idea_ids":[202]}');
        $all = array_merge($requests, [$readonlyRequest, $oauthRequest], $retryingRequests);
        self::assertCount(8, $all);
        foreach ($all as $request) {
            self::assertSame('POST', $request->method);
            self::assertStringEndsWith('/news_items/shipping_preview', $request->url);
            self::assertStringNotContainsString('?', $request->url);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertStringNotContainsString('shipping_review', (string) $request->body);
            self::assertStringNotContainsString('/publish', $request->url);
            self::assertDoesNotMatchRegularExpression('~/news_items/\d+~', $request->url);
        }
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
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame((string) strlen((string) $body), $request->headers['Content-Length'] ?? null);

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
            (string) $client->newsItems,
            var_export($client->newsItems, true),
            print_r($client->newsItems, true),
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
