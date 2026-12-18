<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TeammatesTest extends TestCase
{
    public function testRES_297_teammates_list_unwraps_teammates_into_list_without_next_page(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'teammates' => [['id' => 3, 'name' => 'Ada']],
            'pages' => (object) [],
        ]);

        $page = $client->teammates->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 3, 'name' => 'Ada']], $page->toArray());
        self::assertFalse($page->hasNextPage());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teammates', null);
    }

    public function testRES_298_teammates_find_fetches_by_id_and_unwraps_teammate(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['teammate' => ['id' => 5, 'name' => 'Ada']]);

        $result = $client->teammates->find(5);

        self::assertSame(['id' => 5, 'name' => 'Ada'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teammates/5', null);
    }

    public function testRES_299_teammates_find_rejects_null_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->teammates->find(null), 'id is required');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_300_teammates_find_rejects_blank_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->teammates->find(' '), 'id is required');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_301_teammates_find_percent_encodes_id_in_path(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['teammate' => ['id' => 'a/b']]);

        $result = $client->teammates->find('a/b');

        self::assertSame(['id' => 'a/b'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teammates/a%2Fb', null);
    }

    public function testRES_302_teammates_find_by_fetches_by_email_and_unwraps_teammate(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['teammate' => ['id' => 5, 'email' => 'a@example.com']]);

        $result = $client->teammates->findBy(email: 'a@example.com');

        self::assertSame(['id' => 5, 'email' => 'a@example.com'], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/teammates?email=a%40example.com',
            null,
        );
    }

    public function testRES_303_teammates_find_by_raises_not_found_when_no_teammate_matches(): void
    {
        $client = new TestClient();
        $client->http->json(404, [
            'errors' => [['code' => 'not_found', 'message' => "Couldn't find Teammate"]],
        ]);

        try {
            $client->teammates->findBy(email: 'missing@example.com');
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame("Couldn't find Teammate", $error->getMessage());
            self::assertSame(404, $error->status);
        }

        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/teammates?email=missing%40example.com',
            null,
        );
    }

    public function testNumericEmailIsRejectedBeforeSending(): void
    {
        $client = new TestClient();
        $this->expectException(\TypeError::class);
        try {
            $client->teammates->findBy(email: 123);
        } finally {
            self::assertSame(0, $client->http->requestCount());
        }
    }

    public function testRES_304_teammates_find_by_rejects_blank_email_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->teammates->findBy(email: null),
            'email must not be blank',
        );
        $this->assertInvalidArgument(
            fn () => $client->teammates->findBy(email: ''),
            'email must not be blank',
        );
        $this->assertInvalidArgument(
            fn () => $client->teammates->findBy(email: '   '),
            'email must not be blank',
        );

        self::assertSame(0, $client->http->requestCount());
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
