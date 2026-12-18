<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\ApiError;
use Gist\Api\GistError;
use Gist\Api\Page;
use Gist\Api\Tests\Support\Harness;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testCORE_061_direct_page_wraps_records_and_behaves_like_a_collection(): void
    {
        $body = [
            'teams' => [
                ['id' => 1, 'name' => 'Support'],
                ['id' => 2, 'name' => 'Sales'],
            ],
        ];
        $page = new Page((new Harness())->transport, $body, 'teams');

        self::assertCount(2, $page);
        self::assertSame(2, $page->size());
        self::assertFalse($page->isEmpty());
        self::assertSame(['id' => 1, 'name' => 'Support'], $page->records[0]);
        self::assertSame($page->records, iterator_to_array($page, false));
        self::assertSame($page->records, $page->toArray());
        self::assertSame([1, 2], array_map(static fn (array $team): mixed => $team['id'], iterator_to_array($page)));
    }

    public function testCORE_062_page_record_copy_returns_a_copy(): void
    {
        $page = new Page((new Harness())->transport, ['teams' => [['id' => 1]]], 'teams');

        $copy = $page->toArray();
        $copy[] = ['id' => 2];

        self::assertCount(1, $page);
        self::assertSame([['id' => 1]], $page->toArray());
    }

    public function testCORE_063_non_array_records_value_is_treated_as_empty(): void
    {
        $harness = new Harness();
        $objectValue = new \stdClass();
        $objectValue->id = 1;

        $emptyObject = new Page($harness->transport, (object) ['teams' => new \stdClass()], 'teams');
        $objectNotList = new Page($harness->transport, (object) ['teams' => $objectValue], 'teams');

        self::assertCount(0, $emptyObject);
        self::assertSame([], $emptyObject->toArray());
        self::assertCount(0, $objectNotList);
        self::assertSame([], $objectNotList->toArray());
    }

    public function testCORE_064_non_object_body_is_treated_as_empty(): void
    {
        $transport = (new Harness())->transport;

        self::assertCount(0, new Page($transport, null, 'teams'));
        self::assertCount(0, new Page($transport, [], 'teams'));
    }

    public function testCORE_065_page_reads_pagination_metadata_from_pages(): void
    {
        $body = [
            'teams' => [],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ];
        $page = new Page((new Harness())->transport, $body, 'teams');

        self::assertSame(['next' => 'https://api.getgist.com/teams?page=2'], $page->pages);
        self::assertTrue($page->hasNextPage());
    }

    public function testCORE_066_page_falls_back_to_page_for_pagination_metadata(): void
    {
        $body = (object) [
            'teams' => [],
            'pages' => null,
            'page' => (object) ['next' => 'https://api.getgist.com/teams?page=2'],
        ];
        $page = new Page((new Harness())->transport, $body, 'teams');

        self::assertSame(['next' => 'https://api.getgist.com/teams?page=2'], $page->pages);
        self::assertTrue($page->hasNextPage());
    }

    public function testCORE_067_page_uses_empty_pages_when_metadata_is_absent(): void
    {
        $page = new Page((new Harness())->transport, ['teams' => []], 'teams');

        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
        self::assertNull($page->nextPage());
    }

    public function testCORE_068_page_requires_next_to_be_a_non_empty_string(): void
    {
        $transport = (new Harness())->transport;

        self::assertFalse((new Page($transport, ['pages' => ['next' => '']], 'teams'))->hasNextPage());
        self::assertFalse((new Page($transport, ['pages' => ['next' => 123]], 'teams'))->hasNextPage());
        self::assertTrue((new Page($transport, [
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ], 'teams'))->hasNextPage());
    }

    public function testCORE_069_page_next_page_fetches_through_transport_and_keeps_records_key(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 2]],
            'pages' => (object) [],
        ]);
        $page = new Page(
            $harness->transport,
            ['teams' => [['id' => 1]], 'pages' => ['next' => '/teams?page=2']],
            'teams',
        );

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertFalse($next->hasNextPage());
        self::assertSame(1, $harness->http->requestCount());
        $request = $harness->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('https://api.getgist.com/teams?page=2', $request->url);
        self::assertNull($request->body);
    }

    public function testCORE_070_page_next_page_passes_method_and_request_body(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['teams' => [['id' => 2]], 'pages' => (object) []]);
        $page = new Page(
            $harness->transport,
            ['teams' => [['id' => 1]], 'pages' => ['next' => '/teams?page=2']],
            'teams',
            'POST',
            ['a' => 1],
        );

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(1, $harness->http->requestCount());
        $request = $harness->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('{"a":1}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testCORE_071_page_representation_reports_only_size_and_next_page(): void
    {
        $page = new Page((new Harness())->transport, [
            'teams' => [['name' => 'Ada']],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ], 'teams');

        $string = (string) $page;
        $dump = print_r($page, true);
        self::assertStringContainsString('size=1', $string);
        self::assertStringContainsString('next_page=true', $string);
        self::assertStringNotContainsString('Ada', $string);
        self::assertStringContainsString('size', $dump);
        self::assertStringNotContainsString('Ada', $dump);
    }

    public function testCORE_072_automatic_iteration_yields_records_from_all_pages_in_order(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 3]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=3'],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 4]], 'pages' => (object) []]);
        $page = new Page($harness->transport, [
            'teams' => [['id' => 1], ['id' => 2]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ], 'teams');

        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([1, 2, 3, 4], array_map(static fn (array $record): mixed => $record['id'], $records));
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('https://api.getgist.com/teams?page=2', $harness->http->requests()[0]->url);
        self::assertSame('https://api.getgist.com/teams?page=3', $harness->http->requests()[1]->url);
        self::assertSame('GET', $harness->http->requests()[0]->method);
        self::assertNull($harness->http->requests()[0]->body);
    }

    public function testCORE_073_automatic_iteration_returns_a_lazy_iterator(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['teams' => [['id' => 2]], 'pages' => (object) []]);
        $page = new Page($harness->transport, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ], 'teams');

        $iterator = $page->autoPagingIter();
        self::assertInstanceOf(\Iterator::class, $iterator);
        self::assertSame(0, $harness->http->requestCount());
        $records = iterator_to_array($iterator, false);

        self::assertSame([['id' => 1], ['id' => 2]], $records);
    }

    public function testCORE_074_automatic_iteration_stops_when_next_link_repeats(): void
    {
        $link = 'https://api.getgist.com/teams?page=2';
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 2]],
            'pages' => ['next' => $link],
        ]);
        $page = new Page($harness->transport, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => $link],
        ], 'teams');

        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([['id' => 1], ['id' => 2]], $records);
        self::assertSame(1, $harness->http->requestCount());
    }

    public function testCORE_075_teams_list_returns_page_with_pagination_metadata(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1, 'name' => 'Support']],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        self::assertSame([['id' => 1, 'name' => 'Support']], $page->toArray());
        self::assertTrue($page->hasNextPage());
    }

    public function testCORE_076_teams_list_handles_empty_teams_object(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['teams' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        self::assertTrue($page->isEmpty());
        self::assertSame([], $page->toArray());
        self::assertFalse($page->hasNextPage());
    }

    public function testCORE_077_teams_list_follows_page_mode_next_link(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 2]], 'pages' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $first = new Page($harness->transport, $raw, 'teams');

        $second = $first->nextPage();

        self::assertInstanceOf(Page::class, $second);
        self::assertSame([['id' => 2]], $second->toArray());
        self::assertFalse($second->hasNextPage());
        self::assertNull($second->nextPage());
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('https://api.getgist.com/teams?page=2', $harness->http->requests()[1]->url);
        self::assertSame(1, count(array_filter(
            $harness->http->requests(),
            static fn ($request): bool => $request->url === 'https://api.getgist.com/teams?page=2',
        )));
    }

    public function testCORE_078_teams_list_follows_cursor_mode_next_link_with_query_parameters(): void
    {
        $url = 'https://api.getgist.com/teams?starting_after=abc&order_by=updated_at';
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'page' => ['next' => $url],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 2]], 'page' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $first = new Page($harness->transport, $raw, 'teams');

        $second = $first->nextPage();

        self::assertInstanceOf(Page::class, $second);
        self::assertSame([['id' => 2]], $second->toArray());
        self::assertFalse($second->hasNextPage());
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame($url, $harness->http->requests()[1]->url);
    }

    public function testCORE_079_teams_list_requests_foreign_host_next_link_against_base_url(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => 'https://evil.example/teams?page=2'],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 2]], 'pages' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $first = new Page($harness->transport, $raw, 'teams');

        $second = $first->nextPage();

        self::assertInstanceOf(Page::class, $second);
        self::assertSame([['id' => 2]], $second->toArray());
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('https://api.getgist.com/teams?page=2', $harness->http->requests()[1]->url);
        foreach ($harness->http->requests() as $request) {
            self::assertStringNotContainsString('evil.example', $request->url);
        }
    }

    public function testCORE_080_teams_list_auto_pages_through_three_pages(): void
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=2'],
        ]);
        $harness->http->json(200, [
            'teams' => [['id' => 2]],
            'pages' => ['next' => 'https://api.getgist.com/teams?page=3'],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 3]], 'pages' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame(
            [['id' => 1], ['id' => 2], ['id' => 3]],
            $records,
        );
        self::assertSame(3, $harness->http->requestCount());
        self::assertSame(1, count(array_filter(
            $harness->http->requests(),
            static fn ($request): bool => $request->url === 'https://api.getgist.com/teams?page=2',
        )));
        self::assertSame(1, count(array_filter(
            $harness->http->requests(),
            static fn ($request): bool => $request->url === 'https://api.getgist.com/teams?page=3',
        )));
    }

    public function testCORE_081_teams_list_auto_paging_stops_when_link_repeats_earlier_in_chain(): void
    {
        $pageA = 'https://api.getgist.com/teams?page=a';
        $pageB = 'https://api.getgist.com/teams?page=b';
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => $pageA],
        ]);
        $harness->http->json(200, [
            'teams' => [['id' => 2]],
            'pages' => ['next' => $pageB],
        ]);
        $harness->http->json(200, [
            'teams' => [['id' => 3]],
            'pages' => ['next' => $pageA],
        ]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        $records = iterator_to_array($page->autoPagingIter(), false);

        self::assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $records);
        self::assertSame(3, $harness->http->requestCount());
        self::assertSame(1, count(array_filter(
            $harness->http->requests(),
            static fn ($request): bool => $request->url === $pageA,
        )));
        self::assertSame(1, count(array_filter(
            $harness->http->requests(),
            static fn ($request): bool => $request->url === $pageB,
        )));
    }

    public function testCORE_082_pagination_link_at_evil_is_requested_only_against_base_url(): void
    {
        $this->assertRelativePaginationLinkTarget('@evil.com/x', '/@evil.com/x');
    }

    public function testCORE_083_pagination_link_dot_evil_is_requested_only_against_base_url(): void
    {
        $this->assertRelativePaginationLinkTarget('.evil.com/x', '/.evil.com/x');
    }

    public function testCORE_084_pagination_link_evil_is_requested_only_against_base_url(): void
    {
        $this->assertRelativePaginationLinkTarget('evil', '/evil');
    }

    public function testCORE_085_pagination_link_dotdot_at_evil_is_requested_literally(): void
    {
        $this->assertRelativePaginationLinkTarget('x/../@evil.com', '/x/../@evil.com');
    }

    public function testCORE_086_foreign_host_pagination_link_is_requested_only_against_base_url(): void
    {
        $this->assertRelativePaginationLinkTarget('https://evil.com/teams?page=2', '/teams?page=2', true);
    }

    public function testCORE_087_protocol_relative_pagination_link_is_requested_only_against_base_url(): void
    {
        $this->assertRelativePaginationLinkTarget('//evil.com/x', '/x');
    }

    public function testCORE_088_mailto_pagination_link_raises_after_initial_request(): void
    {
        $this->assertInvalidPaginationLink('mailto:x');
    }

    public function testCORE_089_evil_port_pagination_link_raises_after_initial_request(): void
    {
        $this->assertInvalidPaginationLink('evil.com:80/x');
    }

    public function testCORE_090_ftp_pagination_link_raises_after_initial_request(): void
    {
        $this->assertInvalidPaginationLink('ftp://api.getgist.com/teams');
    }

    public function testCORE_091_unparseable_pagination_link_raises_without_leaking_token(): void
    {
        $error = $this->assertInvalidPaginationLink('http://exa mple.com/teams');
        self::assertStringNotContainsString('tok', $error->getMessage());
    }

    private function assertRelativePaginationLinkTarget(
        string $link,
        string $expectedTarget,
        bool $foreignHostLink = false,
    ): void {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [['id' => 1]],
            'pages' => ['next' => $link],
        ]);
        $harness->http->json(200, ['teams' => [['id' => 2]], 'pages' => (object) []]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame('https://api.getgist.com' . $expectedTarget, $harness->http->requests()[1]->url);
        self::assertStringStartsWith('https://api.getgist.com/', $harness->http->requests()[1]->url);
        if ($foreignHostLink) {
            self::assertStringStartsWith('https://api.getgist.com/', $harness->http->requests()[1]->url);
        }
    }

    private function assertInvalidPaginationLink(string $link): GistError
    {
        $harness = new Harness();
        $harness->http->json(200, [
            'teams' => [],
            'pages' => ['next' => $link],
        ]);
        $raw = $harness->transport->requestRaw('GET', '/teams', expect: 'teams');
        $page = new Page($harness->transport, $raw, 'teams');

        try {
            $page->nextPage();
            self::fail('Expected GistError');
        } catch (GistError $error) {
            self::assertNotInstanceOf(ApiError::class, $error);
            self::assertStringContainsString('Invalid pagination link', $error->getMessage());
            self::assertSame(1, $harness->http->requestCount());

            return $error;
        }
    }
}
