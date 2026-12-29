<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class ConversationsTest extends TestCase
{
    public function testRES_101_conversations_list_requests_query_params_and_returns_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1, 'status' => 'open']],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->list(['status' => 'open', 'page' => 2]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1, 'status' => 'open']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/conversations?status=open&page=2',
            null,
        );
    }

    public function testRES_102_conversations_list_treats_empty_conversations_object_as_empty_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversations' => (object) []]);

        $page = $client->conversations->list();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([], $page->toArray());
        self::assertCount(0, $page);
        self::assertSame(0, $page->size());
        self::assertFalse($page->hasNextPage());
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/conversations', null);
    }

    public function testRES_103_conversations_list_sends_starting_after_and_order_by_params(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 2]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->list([
            'starting_after' => 'abc',
            'order_by' => 'updated_at',
        ]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 2]], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/conversations?starting_after=abc&order_by=updated_at',
            null,
        );
    }

    public function testRES_104_conversations_search_posts_filter_query_with_query_params_and_returns_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search(
            [['field' => 'state', 'operator' => '=', 'value' => 'open']],
            ['per_page' => 1],
        );

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1]], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/search?per_page=1',
            '{"filter_query":[{"field":"state","operator":"=","value":"open"}]}',
        );
    }

    public function testRES_105_conversations_search_defaults_filter_query_to_empty_array(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/search',
            '{"filter_query":[]}',
        );
    }

    public function testRES_106_conversations_search_reposts_same_body_when_following_pages_next(): void
    {
        $filterQuery = [['field' => 'state', 'operator' => '=', 'value' => 'open']];
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/conversations/search?page=2&per_page=1'],
        ]);
        $client->http->json(200, [
            'conversations' => [['id' => 2]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search($filterQuery, ['per_page' => 1]);
        self::assertSame(1, $client->http->requestCount());

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        $expectedBody = '{"filter_query":[{"field":"state","operator":"=","value":"open"}]}';
        self::assertSame('POST', $requests[0]->method);
        self::assertSame('https://api.getgist.com/conversations/search?per_page=1', $requests[0]->url);
        self::assertSame($expectedBody, $requests[0]->body);
        self::assertSame('POST', $requests[1]->method);
        self::assertSame(
            'https://api.getgist.com/conversations/search?page=2&per_page=1',
            $requests[1]->url,
        );
        self::assertSame($expectedBody, $requests[1]->body);
    }

    public function testRES_107_conversations_search_auto_pages_results_over_post(): void
    {
        $filterQuery = [['field' => 'state', 'operator' => '=', 'value' => 'open']];
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/conversations/search?page=2&per_page=1'],
        ]);
        $client->http->json(200, [
            'conversations' => [['id' => 2]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search($filterQuery, ['per_page' => 1]);
        $iterator = $page->autoPagingIter();
        self::assertSame(1, $client->http->requestCount());
        $records = [];
        foreach ($iterator as $record) {
            $records[] = $record;
        }

        self::assertSame([['id' => 1], ['id' => 2]], $records);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('POST', $requests[1]->method);
        self::assertSame(
            'https://api.getgist.com/conversations/search?page=2&per_page=1',
            $requests[1]->url,
        );
        self::assertSame(
            '{"filter_query":[{"field":"state","operator":"=","value":"open"}]}',
            $requests[1]->body,
        );
    }

    public function testRES_108_conversations_search_follows_cursor_link_with_starting_after_and_posts_same_body(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/conversations/search?starting_after=xyz'],
        ]);
        $client->http->json(200, [
            'conversations' => [['id' => 2]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search();
        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(2, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame(
            'https://api.getgist.com/conversations/search?starting_after=xyz',
            $request->url,
        );
        self::assertSame('{"filter_query":[]}', $request->body);
    }

    public function testRES_109_conversations_search_posts_foreign_next_link_against_api_origin(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => ['next' => 'https://evil.example/conversations/search?page=2'],
        ]);
        $client->http->json(200, [
            'conversations' => [['id' => 2]],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->search();
        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(2, $client->http->requestCount());
        $request = $client->http->lastRequest();
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.getgist.com/conversations/search?page=2', $request->url);
        self::assertSame('{"filter_query":[]}', $request->body);
        foreach ($client->http->requests() as $sent) {
            self::assertStringNotContainsString('evil.example', $sent->url);
        }
    }

    public function testRES_110_conversations_search_does_not_retry_a_503(): void
    {
        $client = new TestClient();
        $client->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);

        try {
            $client->conversations->search();
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame('Unavailable', $error->getMessage());
            self::assertSame(503, $error->status);
        }

        self::assertSame(1, $client->http->requestCount());
        self::assertSame('POST', $client->http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/conversations/search', $client->http->lastRequest()->url);
    }

    public function testRES_111_conversations_search_treats_empty_conversations_object_as_empty_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversations' => (object) []]);

        $page = $client->conversations->search();

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([], $page->toArray());
        self::assertSame(1, $client->http->requestCount());
        self::assertSame('POST', $client->http->lastRequest()->method);
        self::assertSame('{"filter_query":[]}', $client->http->lastRequest()->body);
    }

    public function testRES_112_conversations_find_fetches_by_id_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'title' => 'Help']]);

        $result = $client->conversations->find(5);

        self::assertSame(['id' => 5, 'title' => 'Help'], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/conversations/5', null);
    }

    public function testRES_113_conversations_find_rejects_null_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(fn () => $client->conversations->find(null), 'id is required');

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_114_conversations_create_posts_attributes_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['conversation' => ['id' => 3, 'subject' => 'Help']]);

        $result = $client->conversations->create(subject: 'Help');

        self::assertSame(['id' => 3, 'subject' => 'Help'], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations',
            '{"subject":"Help"}',
        );
    }

    public function testRES_115_conversations_update_patches_attributes_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'title' => 'Renamed']]);

        $result = $client->conversations->update(5, title: 'Renamed');

        self::assertSame(['id' => 5, 'title' => 'Renamed'], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5',
            '{"title":"Renamed"}',
        );
    }

    public function testRES_116_conversations_update_rejects_null_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->conversations->update(null, title: 'x'),
            'id is required',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_117_conversations_update_sends_snooze_state_attributes(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'state' => 'snoozed']]);

        $result = $client->conversations->update(
            5,
            state: 'snoozed',
            snooze_until: 1800000000,
            teammate_id: 9,
        );

        self::assertSame(['id' => 5, 'state' => 'snoozed'], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5',
            '{"state":"snoozed","snooze_until":1800000000,"teammate_id":9}',
        );
    }

    public function testRES_118_conversations_delete_deletes_by_id_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'deleted' => true]]);

        $result = $client->conversations->delete(5);

        self::assertSame(['id' => 5, 'deleted' => true], $result);
        $this->assertSingleRequest($client, 'DELETE', 'https://api.getgist.com/conversations/5', null);
    }

    public function testRES_119_conversations_messages_lists_messages_with_query_params_as_list(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'messages' => [['id' => 11, 'body' => 'Hi']],
            'pages' => (object) [],
        ]);

        $page = $client->conversations->messages(5, ['page' => 3]);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 11, 'body' => 'Hi']], $page->toArray());
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/conversations/5/messages?page=3',
            null,
        );
    }

    public function testRES_120_conversations_messages_rejects_null_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->conversations->messages(null),
            'id is required',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_121_conversations_reply_posts_message_and_unwraps_message(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['message' => ['id' => 12, 'body' => 'Hello']]);

        $result = $client->conversations->reply(5, body: 'Hello');

        self::assertSame(['id' => 12, 'body' => 'Hello'], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/5/messages',
            '{"body":"Hello"}',
        );
    }

    public function testRES_122_conversations_reply_rejects_blank_id_before_io(): void
    {
        $client = new TestClient();

        $this->assertInvalidArgument(
            fn () => $client->conversations->reply('', body: 'Hello'),
            'id is required',
        );

        self::assertSame(0, $client->http->requestCount());
    }

    public function testRES_123_conversations_reply_sends_keyword_form_as_message_body(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['message' => ['id' => 12]]);

        $result = $client->conversations->reply(5, message_type: 'note', body: 'x');

        self::assertSame(['id' => 12], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/5/messages',
            '{"message_type":"note","body":"x"}',
        );
    }

    public function testRES_124_conversations_reply_sends_positional_symbol_keyed_map_as_message_body(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['message' => ['id' => 12]]);

        $result = $client->conversations->reply(5, ['message_type' => 'note', 'body' => 'x']);

        self::assertSame(['id' => 12], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/5/messages',
            '{"message_type":"note","body":"x"}',
        );
    }

    public function testRES_125_conversations_reply_sends_positional_string_keyed_map_as_message_body(): void
    {
        $client = new TestClient();
        $client->http->json(201, ['message' => ['id' => 12]]);
        $attrs = ['message_type' => 'note', 'body' => 'x'];

        $result = $client->conversations->reply(5, $attrs);

        self::assertSame(['id' => 12], $result);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/5/messages',
            '{"message_type":"note","body":"x"}',
        );
    }

    public function testRES_126_conversations_assign_patches_assign_endpoint_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'assignee_id' => 9]]);

        $result = $client->conversations->assign(5, teammate_id: 9);

        self::assertSame(['id' => 5, 'assignee_id' => 9], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5/assign',
            '{"teammate_id":9}',
        );
    }

    public function testRES_127_conversations_assign_merges_positional_map_with_keyword_attributes(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'assignee_id' => 3]]);

        $result = $client->conversations->assign(5, ['teammate_id' => 9], assignee_id: 3);

        self::assertSame(['id' => 5, 'assignee_id' => 3], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5/assign',
            '{"teammate_id":9,"assignee_id":3}',
        );
    }

    public function testRES_128_conversations_unassign_patches_null_assignee_id_overriding_caller_value(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'assignee_id' => null]]);

        $result = $client->conversations->unassign(5, teammate_id: 9, assignee_id: 3);

        self::assertSame(['id' => 5, 'assignee_id' => null], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5/assign',
            '{"teammate_id":9,"assignee_id":null}',
        );
    }

    public function testRES_129_conversations_prioritize_patches_priority_endpoint_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'priority' => 'high']]);

        $result = $client->conversations->prioritize(5, priority: 'high');

        self::assertSame(['id' => 5, 'priority' => 'high'], $result);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/conversations/5/priority',
            '{"priority":"high"}',
        );
    }

    public function testRES_130_conversations_counts_fetches_counts_and_unwraps_conversation_count(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation_count' => ['open' => 4, 'closed' => 2]]);

        $result = $client->conversations->counts();

        self::assertSame(['open' => 4, 'closed' => 2], $result);
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/conversations/count', null);
    }

    public function testRES_131_conversations_team_counts_fetches_team_counts_and_unwraps_conversation_count(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation_count' => ['Support' => 3]]);

        $result = $client->conversations->teamCounts();

        self::assertSame(['Support' => 3], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/conversations/count/teams',
            null,
        );
    }

    public function testRES_132_conversations_teammate_counts_fetches_teammate_counts_and_unwraps_conversation_count(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation_count' => ['Ada' => 5]]);

        $result = $client->conversations->teammateCounts();

        self::assertSame(['Ada' => 5], $result);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/conversations/count/teammates',
            null,
        );
    }

    public function testRES_133_conversations_tag_posts_tags_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'conversation' => ['id' => 5, 'tags' => [['id' => 1, 'name' => 'billing']]],
        ]);

        $result = $client->conversations->tag(5, tags: ['billing']);

        self::assertSame(
            ['id' => 5, 'tags' => [['id' => 1, 'name' => 'billing']]],
            $result,
        );
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/conversations/5/tags',
            '{"tags":["billing"]}',
        );
    }

    public function testRES_134_conversations_untag_deletes_tags_with_json_body_and_unwraps_conversation(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversation' => ['id' => 5, 'tags' => []]]);

        $result = $client->conversations->untag(5, message_id: 1, tag_id: 2);

        self::assertSame(['id' => 5, 'tags' => []], $result);
        $request = $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/conversations/5/tags',
            '{"message_id":1,"tag_id":2}',
        );
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        self::assertSame('27', $request->headers['Content-Length'] ?? null);
    }

    public function testRES_343_conversations_convert_to_ticket_posts_conversion_attributes_and_unwraps_the_201_ticket_envelope(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/conversations/42/convert';
        $ticket = [
            'id' => 7,
            'number' => 42,
            'kind' => 'customer',
            'title' => 'Charged twice',
            'conversation_id' => 42,
            'team_assigned_id' => null,
            'teammate_assigned_id' => null,
        ];
        $body = '{"ticket_type_id":9,"title":"Charged twice","skip_notifications":false,"teammate_id":5}';
        $client->http->json(201, ['ticket' => $ticket]);

        $result = $client->conversations->convertToTicket(
            42,
            ticket_type_id: 9,
            title: 'Charged twice',
            skip_notifications: false,
            teammate_id: 5,
        );

        self::assertSame($ticket, $result);
        $request = $this->assertSingleRequest($client, 'POST', $url, $body);
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testRES_344_conversations_convert_to_ticket_keeps_the_existing_ticket_in_a_duplicate_conversions_409_error(): void
    {
        $client = new TestClient();
        $url = 'https://api.getgist.com/conversations/42/convert';
        $payload = '{"ticket_type_id":9}';
        $ticket = [
            'id' => 7,
            'number' => 42,
            'kind' => 'customer',
            'title' => 'Charged twice',
            'conversation_id' => 42,
            'team_assigned_id' => null,
            'teammate_assigned_id' => null,
        ];
        $client->http->json(201, ['ticket' => $ticket]);
        $client->http->json(409, ['ticket' => $ticket]);

        $first = $client->conversations->convertToTicket(42, ticket_type_id: 9);
        self::assertSame($ticket, $first);

        try {
            $client->conversations->convertToTicket(42, ticket_type_id: 9);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('HTTP 409', $error->getMessage());
            $body = json_decode((string) $error->body, true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(['ticket' => $ticket], $body);
        }

        self::assertSame(2, $client->http->requestCount());
        foreach ($client->http->requests() as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame($url, $request->url);
            self::assertSame($payload, $request->body);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testConversationsConvertToTicketRejectsInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true)
                ? 'conversation_id is required'
                : 'conversation_id is invalid';
            $this->assertInvalidArgument(
                fn () => $client->conversations->convertToTicket($invalid, ticket_type_id: 9),
                $message,
            );
        }
        try {
            $client->conversations->convertToTicket(42, 'bad');
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('attributes must be an associative array', $exception->getMessage());
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testConversationsConvertToTicketMapsValidationScopeDenialAndNeverReplaysLostConversions(): void
    {
        $url = 'https://api.getgist.com/conversations/42/convert';
        $payload = '{"ticket_type_id":9}';
        $errors = [[
            'code' => 'not_valid',
            'field' => 'title',
            'value' => null,
            'message' => 'Enter a title.',
        ]];
        $client = new TestClient();
        $client->http->json(422, ['errors' => $errors]);
        $client->http->json(403, ['errors' => [['code' => 'action_forbidden', 'message' => 'Forbidden']]]);

        try {
            $client->conversations->convertToTicket(42, ticket_type_id: 9, title: '');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Enter a title.', $error->getMessage());
            self::assertSame($errors, $error->errors);
        }
        try {
            $client->conversations->convertToTicket(42, ticket_type_id: 9);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Forbidden', $error->getMessage());
        }
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame($url, $requests[0]->url);
        self::assertSame('{"ticket_type_id":9,"title":""}', $requests[0]->body);
        self::assertSame($url, $requests[1]->url);
        self::assertSame($payload, $requests[1]->body);

        $retrying = new TestClient(maxRetries: 2);
        $lostUrl = 'https://api.getgist.com/conversations/43/convert';
        $cause = new RuntimeException('read timed out');
        $retrying->http->fail(TransportFailure::readTimeout($cause));
        try {
            $retrying->conversations->convertToTicket(43, ticket_type_id: 9);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($cause, $error->cause);
        }
        $this->assertSingleRequest($retrying, 'POST', $lostUrl, $payload);
        self::assertSame([], $retrying->pauses);

        $unavailable = new TestClient(maxRetries: 2);
        $unavailableUrl = 'https://api.getgist.com/conversations/44/convert';
        $unavailable->http->json(503, ['status' => 'error', 'errors' => 'Unavailable']);
        try {
            $unavailable->conversations->convertToTicket(44, ticket_type_id: 9);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        $this->assertSingleRequest($unavailable, 'POST', $unavailableUrl, $payload);
        self::assertSame([], $unavailable->pauses);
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

    public function testNextPageKeepsOriginalFilterObjectValues(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['conversations' => [], 'pages' => ['next' => '/conversations/search?page=2']]);
        $client->http->json(200, ['conversations' => []]);
        $filter = (object) ['value' => 'original'];
        $page = $client->conversations->search([[$filter]]);
        $original = $client->http->lastRequest()->body;
        $filter->value = 'changed';
        $page->nextPage();
        self::assertSame($original, $client->http->lastRequest()->body);
    }
}
