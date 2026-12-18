<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FormsTest extends TestCase
{
    public function testRES_206_forms_list_passes_list_params_and_returns_a_list(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'forms' => [['id' => 3, 'title' => 'Contact us']],
            'pages' => (object) [],
        ]);

        $page = $client->forms->list(['page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 3, 'title' => 'Contact us']], $page->toArray());
        self::assertSame([], $page->pages);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/forms?page=2', $request->url);
        self::assertNull($request->body);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_207_forms_find_looks_up_by_form_id_and_unwraps_form_envelope(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['form' => ['id' => 12, 'title' => 'Contact us']]);

        $result = $client->forms->find(12);

        self::assertSame(['id' => 12, 'title' => 'Contact us'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/forms?form_id=12', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_208_forms_find_encodes_form_id_with_spaces_in_form_id_query(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['form' => ['id' => 'abc 1']]);

        $result = $client->forms->find('abc 1');

        self::assertSame(['id' => 'abc 1'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/forms?form_id=abc+1', $request->url);
    }

    public function testRES_209_forms_submissions_returns_form_submissions_list_supporting_next_page(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'form_subscriptions' => [['id' => 101, 'email' => 'a@x.com']],
            'page' => ['next' => 'https://api.getgist.com/forms/5/submissions?page=2'],
        ]);
        $http->json(200, [
            'form_subscriptions' => [['id' => 102, 'email' => 'b@x.com']],
            'page' => (object) [],
        ]);

        $page = $client->forms->submissions(5);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 101, 'email' => 'a@x.com']], $page->toArray());
        self::assertTrue($page->hasNextPage());
        $next = $page->nextPage();
        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 102, 'email' => 'b@x.com']], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(2, $http->requestCount());
        self::assertSame('GET', $http->requests()[0]->method);
        self::assertSame('https://api.getgist.com/forms/5/submissions', $http->requests()[0]->url);
        self::assertSame('GET', $http->requests()[1]->method);
        self::assertSame('https://api.getgist.com/forms/5/submissions?page=2', $http->requests()[1]->url);
    }

    public function testRES_210_forms_submissions_passes_query_params_to_submissions_endpoint(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['form_subscriptions' => [['id' => 101]]]);

        $page = $client->forms->submissions(5, ['per_page' => 10]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 101]], $page->toArray());
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/forms/5/submissions?per_page=10', $request->url);
        self::assertNull($request->body);
    }

    public function testRES_211_forms_subscribe_posts_attributes_and_returns_whole_body(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['id' => 101, 'email' => 'a@x.com']);

        $result = $client->forms->subscribe(5, email: 'a@x.com');

        self::assertSame(['id' => 101, 'email' => 'a@x.com'], $result);
        self::assertSame(1, $http->requestCount());
        $request = $http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/forms/5/subscribe', $request->url);
        self::assertSame('{"email":"a@x.com"}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_212_forms_id_validation_rejects_null_and_blank_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $cases = [
            'find null' => fn () => $client->forms->find(null),
            'find blank' => fn () => $client->forms->find(' '),
            'subscribe null' => fn () => $client->forms->subscribe(null, email: 'a@x.com'),
            'submissions null' => fn () => $client->forms->submissions(null),
        ];

        foreach ($cases as $label => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for ' . $label);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is required', $exception->getMessage(), $label);
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_forms_list_forwards_filters_and_uses_page_metadata_fallback(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, [
            'forms' => [['id' => 4]],
            'page' => ['next' => 'https://api.getgist.com/forms?page=3'],
        ]);

        $page = $client->forms->list([
            'page' => 2,
            'per_page' => 10,
            'order' => 'asc',
            'order_by' => 'created_at',
            'title' => 'Contact',
            'status' => 'live',
        ]);

        self::assertSame(['next' => 'https://api.getgist.com/forms?page=3'], $page->pages);
        self::assertTrue($page->hasNextPage());
        self::assertSame(
            'https://api.getgist.com/forms?page=2&per_page=10&order=asc&order_by=created_at&title=Contact&status=live',
            $http->lastRequest()->url,
        );
    }

    public function testOP_forms_find_rejects_dot_ids(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;

        foreach (['.', '..'] as $id) {
            try {
                $client->forms->find($id);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('id is invalid', $exception->getMessage());
            }
        }
        self::assertSame(0, $http->requestCount());
    }

    public function testOP_forms_submissions_forwards_filters_and_rejects_dot_id(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        try {
            $client->forms->submissions('.');
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('id is invalid', $exception->getMessage());
        }
        self::assertSame(0, $http->requestCount());

        $http->json(200, ['form_subscriptions' => []]);
        $client->forms->submissions(5, ['subscription_state' => 'active', 'order' => 'desc']);
        self::assertSame(
            'https://api.getgist.com/forms/5/submissions?subscription_state=active&order=desc',
            $http->lastRequest()->url,
        );
    }

    public function testOP_forms_subscribe_accepts_positional_map_casts_empty_fields_and_preserves_callers(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['confirmation_pending' => true]);
        $attrs = [
            'fields' => [],
            'double_opt_in' => null,
            'consent_to_process' => true,
            'unknown' => 'kept',
        ];

        $result = $client->forms->subscribe(5, $attrs);

        self::assertSame(['confirmation_pending' => true], $result);
        self::assertSame(
            '{"fields":{},"double_opt_in":null,"consent_to_process":true,"unknown":"kept"}',
            $http->lastRequest()->body,
        );
        self::assertSame([], $attrs['fields']);
    }

    public function testOP_forms_subscribe_returns_http_200_errors_body_unchanged(): void
    {
        $client = new TestClient('tok');
        $http = $client->http;
        $http->json(200, ['errors' => ['x']]);

        self::assertSame(['errors' => ['x']], $client->forms->subscribe(5, email: 'a@x.com'));
        self::assertSame(1, $http->requestCount());
    }
}
