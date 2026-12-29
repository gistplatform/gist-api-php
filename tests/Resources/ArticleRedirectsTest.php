<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class ArticleRedirectsTest extends TestCase
{
    public function testRES_311_article_redirects_list_requests_query_params_and_returns_a_page(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/article_redirects?page=2&per_page=10';
        $pageMeta = ['first' => $url, 'last' => $url];
        $redirect = $this->redirect();
        $client->http->json(200, [
            'redirects' => [$redirect],
            'total_count' => 1,
            'page' => $pageMeta,
        ]);

        $page = $client->articleRedirects->list(['page' => 2, 'per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$redirect], $page->toArray());
        self::assertSame($pageMeta, $page->pages);
        $request = $this->assertSingleRequest($client, 'GET', $url, null);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_312_article_redirects_list_preserves_locale_and_literal_q_when_following_next_page(): void
    {
        $client = new TestClient();
        $firstUrl = 'https://api.getgist.com/article_redirects?locale=en&q=100%25+old&page=1&per_page=1';
        $nextUrl = 'https://api.getgist.com/article_redirects?locale=en&q=100%25+old&page=2&per_page=1';
        $first = $this->redirect();
        $second = array_merge($first, ['id' => 9, 'source_id' => 43]);
        $client->http->json(200, [
            'redirects' => [$first],
            'total_count' => 2,
            'page' => ['next' => $nextUrl],
        ]);
        $client->http->json(200, [
            'redirects' => [$second],
            'total_count' => 2,
            'page' => (object) [],
        ]);

        $page = $client->articleRedirects->list(['locale' => 'en', 'q' => '100% old', 'page' => 1, 'per_page' => 1]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([$first], $page->toArray());
        self::assertSame(['next' => $nextUrl], $page->pages);
        self::assertTrue($page->hasNextPage());
        self::assertSame(1, $client->http->requestCount());

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([$second], $next->toArray());
        self::assertSame([], $next->pages);
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame($firstUrl, $requests[0]->url);
        self::assertNull($requests[0]->body);
        self::assertSame('Bearer tok', $requests[0]->headers['Authorization'] ?? null);
        self::assertSame('GET', $requests[1]->method);
        self::assertSame($nextUrl, $requests[1]->url);
        self::assertNull($requests[1]->body);
        self::assertSame('Bearer tok', $requests[1]->headers['Authorization'] ?? null);
    }

    public function testRES_313_article_redirects_find_fetches_by_id_and_unwraps_redirect(): void
    {
        $client = new TestClient();
        $redirect = $this->redirect();
        $client->http->json(200, ['redirect' => $redirect, 'extra' => 'ignored']);

        $result = $client->articleRedirects->find(8);

        self::assertSame($redirect, $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/article_redirects/8',
            null,
        );
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_314_article_redirects_find_raises_not_found_for_a_foreign_rule(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'not_found',
            'field' => 'id',
            'value' => '999',
            'message' => "Couldn't find Article redirect",
        ]];
        $client->http->json(404, ['errors' => $errors]);

        try {
            $client->articleRedirects->find(999);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Article redirect", $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/article_redirects/999',
            null,
        );
    }

    public function testRES_315_article_redirects_create_posts_attributes_and_unwraps_redirect(): void
    {
        $client = new TestClient();
        $redirect = $this->redirect();
        $client->http->json(200, ['redirect' => $redirect]);

        $result = $client->articleRedirects->create(
            from_url: '/article/42-old.md?ref=email',
            locale: 'en',
            target_type: 'article',
            target_id: 71,
            anchor: '#tags',
        );

        self::assertSame($redirect, $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/article_redirects',
            '{"from_url":"/article/42-old.md?ref=email","locale":"en","target_type":"article","target_id":71,"anchor":"#tags"}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_316_article_redirects_create_accepts_unicode_and_encoded_dot_in_source(): void
    {
        $client = new TestClient();
        $source = '/article/42-café%2Ev2.md/';
        $createdRedirect = array_merge($this->redirect(), [
            'from_url' => 'https://help.example.org/en/article/42-caf%C3%A9%2Ev2',
            'target_type' => 'help_center',
            'target_id' => null,
            'anchor' => null,
            'target_title' => 'Help center',
            'to_url' => 'https://help.example.org/en',
            'status' => 'active',
        ]);
        $client->http->json(200, ['redirect' => $createdRedirect]);

        $result = $client->articleRedirects->create(
            from_url: $source,
            locale: 'en',
            target_type: 'help_center',
        );

        self::assertSame($createdRedirect, $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/article_redirects',
            '{"from_url":"/article/42-café%2Ev2.md/","locale":"en","target_type":"help_center"}',
        );
    }

    public function testRES_317_article_redirects_update_patches_destination_and_unwraps_redirect(): void
    {
        $client = new TestClient();
        $updated = array_merge($this->redirect(), [
            'target_type' => 'collection',
            'target_id' => 99,
            'anchor' => null,
            'target_title' => 'Getting started',
            'to_url' => 'https://help.example.org/en/collection/99-getting-started',
        ]);
        $client->http->json(200, ['redirect' => $updated]);

        $result = $client->articleRedirects->update(8, target_type: 'collection', target_id: 99);

        self::assertSame($updated, $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/article_redirects/8',
            '{"target_type":"collection","target_id":99}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_318_article_redirects_update_raises_unprocessable_for_source_edit(): void
    {
        $client = new TestClient();
        $attrs = ['from_url' => '/article/42-new', 'locale' => 'en'];
        $original = $attrs;
        $errors = [[
            'code' => 'not_valid',
            'field' => 'from_url',
            'value' => null,
            'message' => 'Unsupported field',
        ]];
        $client->http->json(422, ['errors' => $errors]);

        try {
            $client->articleRedirects->update(8, $attrs);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Unsupported field', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        self::assertSame($original, $attrs);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/article_redirects/8',
            '{"from_url":"/article/42-new","locale":"en"}',
        );
    }

    public function testRES_319_article_redirects_delete_sends_bodyless_delete_and_returns_whole_result(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['id' => 8, 'deleted' => true]);

        $result = $client->articleRedirects->delete(8);

        self::assertSame(['id' => 8, 'deleted' => true], $result);
        $request = $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/article_redirects/8',
            null,
        );
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_320_article_redirects_delete_raises_permission_error_for_read_only_key(): void
    {
        $client = new TestClient();
        $errors = [[
            'code' => 'action_forbidden',
            'message' => 'This API key is read only',
        ]];
        $client->http->json(403, ['errors' => $errors]);

        try {
            $client->articleRedirects->delete(8);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }

        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/article_redirects/8',
            null,
        );
    }

    public function testArticleRedirectsRejectInvalidIdsBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'id is required' : 'id is invalid';
            $this->assertInvalidArgument(fn () => $client->articleRedirects->find($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->articleRedirects->update($invalid, target_type: 'help_center'),
                $message,
            );
            $this->assertInvalidArgument(fn () => $client->articleRedirects->delete($invalid), $message);
        }
        try {
            $client->articleRedirects->create('bad');
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testArticleRedirectsDoNotRetryWritesAfterALostResponse(): void
    {
        $client = new TestClient(maxRetries: 2);
        $cause = new RuntimeException('read timed out');
        $calls = [
            ['POST', 'https://api.getgist.com/article_redirects', fn () => $client->articleRedirects->create(
                from_url: '/article/42-old',
                locale: 'en',
                target_type: 'help_center',
            )],
            ['PATCH', 'https://api.getgist.com/article_redirects/8', fn () => $client->articleRedirects->update(
                8,
                target_type: 'help_center',
            )],
            ['DELETE', 'https://api.getgist.com/article_redirects/8', fn () => $client->articleRedirects->delete(8)],
        ];

        foreach ($calls as $index => [$method, $url, $call]) {
            $client->http->fail(TransportFailure::readTimeout($cause));

            try {
                $call();
                self::fail('Expected ConnectionError');
            } catch (ConnectionError $error) {
                self::assertSame($cause, $error->cause);
            }

            self::assertSame($index + 1, $client->http->requestCount());
            $request = $client->http->lastRequest();
            self::assertSame($method, $request->method);
            self::assertSame($url, $request->url);
        }

        self::assertSame(3, $client->http->requestCount());
        self::assertSame([], $client->pauses);
    }

    public function testArticleRedirectsDeleteRaisesOnHttp200ErrorsWithoutDeletedMarker(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);

        try {
            $client->articleRedirects->delete(8);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame(1, $client->http->requestCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function redirect(): array
    {
        return [
            'id' => 8,
            'source_id' => 42,
            'from_url' => 'https://help.example.org/en/article/42-old',
            'locale' => 'en',
            'target_type' => 'article',
            'target_id' => 71,
            'anchor' => 'tags',
            'target_title' => 'New guide',
            'to_url' => 'https://help.example.org/en/article/71-new-guide#tags',
            'status' => 'active',
            'created_at' => '2026-12-27T09:00:00Z',
            'updated_at' => '2026-12-27T09:00:00Z',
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
}
