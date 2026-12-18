<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\Tests\Support\TestClient;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TeamsTest extends TestCase
{
    public function testRES_305_teams_list_unwraps_teams_into_list_and_exposes_next_page_link(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'teams' => [['id' => 1, 'name' => 'Support']],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ]);

        $page = $client->teams->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'name' => 'Support']], $page->toArray());
        self::assertTrue($page->hasNextPage());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teams', null);
    }

    public function testRES_306_teams_find_fetches_by_id_and_unwraps_team(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['team' => ['id' => 5, 'name' => 'Support']]);

        $result = $client->teams->find(5);

        self::assertSame(['id' => 5, 'name' => 'Support'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teams/5', null);
    }

    public function testRES_307_teams_find_returns_whole_body_when_response_has_no_team_key(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['id' => 5, 'name' => 'Support']);

        $result = $client->teams->find(5);

        self::assertSame(['id' => 5, 'name' => 'Support'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teams/5', null);
    }

    public function testRES_308_teams_find_rejects_null_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->teams->find(null), 'id is required');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_309_teams_find_rejects_blank_ids_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->teams->find(' '), 'id is required');
        $this->assertInvalidArgument(fn () => $client->teams->find(''), 'id is required');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_310_teams_find_percent_encodes_id_in_path(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['team' => ['id' => 'a/b']]);

        $result = $client->teams->find('a/b');

        self::assertSame(['id' => 'a/b'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/teams/a%2Fb', null);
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
