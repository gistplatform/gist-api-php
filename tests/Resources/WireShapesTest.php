<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\Internal\HttpRequest;
use Gist\Api\Page;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class WireShapesTest extends TestCase
{
    public function testTranslationMapsEncodeEmptyTranslationsAndLocaleObjectsAsJsonObjects(): void
    {
        $operations = [
            'articles.create' => [
                fn (TestClient $c, array $attrs) => $c->articles->create($attrs),
                'POST',
                'https://api.getgist.com/articles',
                'article',
                201,
            ],
            'articles.update' => [
                fn (TestClient $c, array $attrs) => $c->articles->update('how-to', $attrs),
                'PATCH',
                'https://api.getgist.com/articles/how-to',
                'article',
                200,
            ],
            'collections.create' => [
                fn (TestClient $c, array $attrs) => $c->collections->create($attrs),
                'POST',
                'https://api.getgist.com/collections',
                'collection',
                201,
            ],
            'collections.update' => [
                fn (TestClient $c, array $attrs) => $c->collections->update('getting-started', $attrs),
                'PATCH',
                'https://api.getgist.com/collections/getting-started',
                'collection',
                200,
            ],
            'news_items.create' => [
                fn (TestClient $c, array $attrs) => $c->newsItems->create(7, $attrs),
                'POST',
                'https://api.getgist.com/news_centers/7/news_items',
                'news_item',
                201,
            ],
            'news_items.update' => [
                fn (TestClient $c, array $attrs) => $c->newsItems->update(7, 11, $attrs),
                'PATCH',
                'https://api.getgist.com/news_centers/7/news_items/11',
                'news_item',
                200,
            ],
        ];
        $payloads = [
            'empty translations' => [[], '{"translations":{}}'],
            'empty locale object' => [['en' => []], '{"translations":{"en":{}}}'],
        ];

        foreach ($operations as $label => [$call, $method, $url, $envelope, $status]) {
            foreach ($payloads as $payloadLabel => [$translations, $expectedBody]) {
                $client = new TestClient();
                $client->http->json($status, [$envelope => ['id' => 1]]);
                $attrs = ['translations' => $translations];

                $result = $call($client, $attrs);

                $context = $label . ' ' . $payloadLabel;
                self::assertSame(['id' => 1], $result, $context);
                $this->assertSingleRequest($client, $method, $url, $expectedBody);
                self::assertSame($translations, $attrs['translations'], $context . ' mutated input');
            }
        }
    }

    public function testNewsItemWritePreservesLocaleDeletionEmptyLabelsAndFalseNullFields(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['news_item' => ['id' => 11]]);
        $attrs = [
            'translations' => ['fr' => null],
            'labels' => [],
            'is_pinned' => false,
            'send_as_post' => false,
            'reactions_enabled' => false,
            'deliver_silently' => false,
            'scheduled_at' => null,
            'expiration_at' => null,
            'cover_image_url' => null,
        ];
        $original = $attrs;

        $result = $client->newsItems->update(7, 11, $attrs);

        self::assertSame(['id' => 11], $result);
        $expectedBody = '{"translations":{"fr":null},"labels":[],"is_pinned":false,'
            . '"send_as_post":false,"reactions_enabled":false,"deliver_silently":false,'
            . '"scheduled_at":null,"expiration_at":null,"cover_image_url":null}';
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/news_centers/7/news_items/11',
            $expectedBody,
        );
        self::assertSame($original, $attrs);
    }

    public function testConversationWritesEncodeEmptyMapsForceNullAssigneeAndKeepCallerInput(): void
    {
        $operations = [
            'create' => [
                fn (TestClient $c, array $attrs) => $c->conversations->create($attrs),
                'POST',
                'https://api.getgist.com/conversations',
                'conversation',
                201,
                '{"from":{},"custom_properties":{},"assignee_id":3}',
            ],
            'update' => [
                fn (TestClient $c, array $attrs) => $c->conversations->update(5, $attrs),
                'PATCH',
                'https://api.getgist.com/conversations/5',
                'conversation',
                200,
                '{"from":{},"custom_properties":{},"assignee_id":3}',
            ],
            'reply' => [
                fn (TestClient $c, array $attrs) => $c->conversations->reply(5, $attrs),
                'POST',
                'https://api.getgist.com/conversations/5/messages',
                'message',
                201,
                '{"from":{},"custom_properties":{},"assignee_id":3}',
            ],
            'assign' => [
                fn (TestClient $c, array $attrs) => $c->conversations->assign(5, $attrs),
                'PATCH',
                'https://api.getgist.com/conversations/5/assign',
                'conversation',
                200,
                '{"from":{},"custom_properties":{},"assignee_id":3}',
            ],
            'unassign' => [
                fn (TestClient $c, array $attrs) => $c->conversations->unassign(5, $attrs),
                'PATCH',
                'https://api.getgist.com/conversations/5/assign',
                'conversation',
                200,
                '{"from":{},"custom_properties":{},"assignee_id":null}',
            ],
        ];

        foreach ($operations as $label => [$call, $method, $url, $envelope, $status, $expectedBody]) {
            $client = new TestClient();
            $client->http->json($status, [$envelope => ['id' => 5]]);
            $attrs = ['from' => [], 'custom_properties' => [], 'assignee_id' => 3];
            $original = $attrs;

            $result = $call($client, $attrs);

            self::assertSame(['id' => 5], $result, $label);
            $this->assertSingleRequest($client, $method, $url, $expectedBody);
            self::assertSame($original, $attrs, $label . ' mutated input');
        }
    }

    public function testUploadRetryOn429ReusesExactMultipartBytesAndLeavesCallerStreamOpen(): void
    {
        $bytes = "\x89PNG\r\n\x1A\n\x00\xFF";
        $stream = fopen('php://memory', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, $bytes);
        rewind($stream);
        try {
            $client = new TestClient();
            $client->http->json(429, ['message' => 'Slow down']);
            $client->http->json(201, [
                'asset' => [
                    'url' => 'https://cdn.getgist.com/a.png',
                    'content_type' => 'image/png',
                    'size' => strlen($bytes),
                ],
            ]);

            $result = $client->assets->upload($stream, filename: 'avatar.png', contentType: 'image/png');

            self::assertSame(
                ['url' => 'https://cdn.getgist.com/a.png', 'content_type' => 'image/png', 'size' => strlen($bytes)],
                $result,
            );
            self::assertSame(2, $client->http->requestCount());
            self::assertSame([1.0], $client->pauses);

            [$first, $second] = $client->http->requests();
            self::assertSame('POST', $first->method);
            self::assertSame('https://api.getgist.com/assets', $first->url);
            self::assertSame('POST', $second->method);
            self::assertSame('https://api.getgist.com/assets', $second->url);
            self::assertSame($first->body, $second->body);
            self::assertSame($first->headers['Content-Type'] ?? null, $second->headers['Content-Type'] ?? null);
            self::assertSame($first->headers['Content-Length'] ?? null, $second->headers['Content-Length'] ?? null);

            $contentType = $first->headers['Content-Type'] ?? null;
            self::assertIsString($contentType);
            self::assertSame(
                1,
                preg_match('/^multipart\/form-data; boundary=(GistAPI-[0-9a-f]{32})$/', $contentType, $matches),
            );
            $boundary = $matches[1];
            $expectedBody = "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"avatar.png\"\r\n"
                . "Content-Type: image/png\r\n\r\n"
                . $bytes
                . "\r\n--{$boundary}--\r\n";
            self::assertSame($expectedBody, $first->body);
            self::assertSame($expectedBody, $second->body);
            self::assertSame((string) strlen($expectedBody), $first->headers['Content-Length'] ?? null);
            self::assertSame((string) strlen($expectedBody), $second->headers['Content-Length'] ?? null);

            self::assertTrue(is_resource($stream));
            self::assertSame(strlen($bytes), ftell($stream));
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testUploadRejectsWriteOnlyStreamBeforeIo(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'gist-write-only-');
        self::assertIsString($path);
        $stream = fopen($path, 'wb');
        self::assertIsResource($stream);
        try {
            $client = new TestClient();
            try {
                $client->assets->upload($stream);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('file must be readable', $exception->getMessage());
            }
            self::assertSame(0, $client->http->requestCount());
            self::assertTrue(is_resource($stream));
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($path);
        }
    }

    public function testKnownServer500DefectsRaiseServerErrorWithOneRequest(): void
    {
        $errorBody = ['errors' => [['code' => 'internal_server_error', 'message' => 'Internal server error']]];
        $cases = [
            'teammates.find' => [
                fn (TestClient $c) => $c->teammates->find(99),
                'GET',
                'https://api.getgist.com/teammates/99',
                null,
            ],
            'teammates.findBy' => [
                fn (TestClient $c) => $c->teammates->findBy(email: 'missing@example.com'),
                'GET',
                'https://api.getgist.com/teammates?email=missing%40example.com',
                null,
            ],
            'articles.list collection_id' => [
                fn (TestClient $c) => $c->articles->list(['collection_id' => 'guides']),
                'GET',
                'https://api.getgist.com/articles?collection_id=guides',
                null,
            ],
            'collections.update' => [
                fn (TestClient $c) => $c->collections->update('getting-started', translations: ['en' => ['name' => 'Updated']]),
                'PATCH',
                'https://api.getgist.com/collections/getting-started',
                '{"translations":{"en":{"name":"Updated"}}}',
            ],
        ];

        foreach ($cases as $label => [$call, $method, $url, $expectedBody]) {
            $client = new TestClient();
            $client->http->json(500, $errorBody);
            try {
                $call($client);
                self::fail('Expected ServerError for ' . $label);
            } catch (ServerError $error) {
                self::assertSame(500, $error->status, $label);
                self::assertSame('Internal server error', $error->getMessage(), $label);
                self::assertSame('internal_server_error', $error->apiCode, $label);
            }
            $this->assertSingleRequest($client, $method, $url, $expectedBody);
            self::assertSame([], $client->pauses, $label);
        }
    }

    public function testContactLookupsTreatZeroAsPresentAndRejectBooleansBeforeIo(): void
    {
        $lookups = [
            'findBy' => [
                fn (TestClient $c, mixed $email, mixed $userId) => $c->contacts->findBy($email, $userId),
                'GET',
            ],
            'deleteBy' => [
                fn (TestClient $c, mixed $email, mixed $userId) => $c->contacts->deleteBy($email, $userId),
                'DELETE',
            ],
        ];
        $invalid = [
            'email false' => [false, null, 'email must be a string'],
            'email zero' => [0, null, 'email must be a string'],
            'user_id false' => [null, false, 'user_id must be a string or integer'],
        ];

        foreach ($lookups as $label => [$call, $method]) {
            $client = new TestClient();
            $client->http->json(200, ['contact' => ['id' => 7, 'user_id' => '0']]);

            self::assertSame(['id' => 7, 'user_id' => '0'], $call($client, null, 0), $label);
            $this->assertSingleRequest($client, $method, 'https://api.getgist.com/contacts?user_id=0', null);

            foreach ($invalid as $case => [$email, $userId, $message]) {
                $invalidClient = new TestClient();
                try {
                    $call($invalidClient, $email, $userId);
                    self::fail('Expected TypeError for ' . $label . ' ' . $case);
                } catch (TypeError $exception) {
                    self::assertSame($message, $exception->getMessage(), $label . ' ' . $case);
                }
                self::assertSame(0, $invalidClient->http->requestCount(), $label . ' ' . $case);
            }
        }
    }

    public function testEmptyAttributeWritesSendEmptyJsonObjectBodies(): void
    {
        $cases = [
            'contacts.create' => [
                fn (TestClient $c) => $c->contacts->create(),
                'POST',
                'https://api.getgist.com/contacts',
                'contact',
                201,
            ],
            'conversations.create' => [
                fn (TestClient $c) => $c->conversations->create(),
                'POST',
                'https://api.getgist.com/conversations',
                'conversation',
                201,
            ],
            'conversations.update' => [
                fn (TestClient $c) => $c->conversations->update(5),
                'PATCH',
                'https://api.getgist.com/conversations/5',
                'conversation',
                200,
            ],
            'articles.update' => [
                fn (TestClient $c) => $c->articles->update('how-to'),
                'PATCH',
                'https://api.getgist.com/articles/how-to',
                'article',
                200,
            ],
            'collections.update' => [
                fn (TestClient $c) => $c->collections->update('getting-started'),
                'PATCH',
                'https://api.getgist.com/collections/getting-started',
                'collection',
                200,
            ],
            'news_items.update' => [
                fn (TestClient $c) => $c->newsItems->update(7, 11),
                'PATCH',
                'https://api.getgist.com/news_centers/7/news_items/11',
                'news_item',
                200,
            ],
            'tickets.create' => [
                fn (TestClient $c) => $c->tickets->create(),
                'POST',
                'https://api.getgist.com/tickets',
                'ticket',
                201,
            ],
            'conversations.convert_to_ticket' => [
                fn (TestClient $c) => $c->conversations->convertToTicket(5),
                'POST',
                'https://api.getgist.com/conversations/5/convert',
                'ticket',
                201,
            ],
            'tickets.update' => [
                fn (TestClient $c) => $c->tickets->update(5),
                'PATCH',
                'https://api.getgist.com/tickets/5',
                'ticket',
                200,
            ],
            'tickets.add_note' => [
                fn (TestClient $c) => $c->tickets->addNote(5),
                'POST',
                'https://api.getgist.com/tickets/5/messages',
                'message',
                200,
            ],
            'tickets.assign' => [
                fn (TestClient $c) => $c->tickets->assign(5),
                'PATCH',
                'https://api.getgist.com/tickets/5/assign',
                'ticket',
                200,
            ],
            'tickets.change_status' => [
                fn (TestClient $c) => $c->tickets->changeStatus(5),
                'PATCH',
                'https://api.getgist.com/tickets/5/status',
                'ticket',
                200,
            ],
            'tickets.share' => [
                fn (TestClient $c) => $c->tickets->share(5),
                'POST',
                'https://api.getgist.com/tickets/5/share',
                'ticket',
                200,
            ],
            'ideas.create' => [
                fn (TestClient $c) => $c->ideas->create(),
                'POST',
                'https://api.getgist.com/ideas',
                'idea',
                200,
            ],
            'ideas.update' => [
                fn (TestClient $c) => $c->ideas->update(42),
                'PATCH',
                'https://api.getgist.com/ideas/42',
                'idea',
                200,
            ],
        ];

        foreach ($cases as $label => [$call, $method, $url, $envelope, $status]) {
            $client = new TestClient();
            $client->http->json($status, [$envelope => ['id' => 1]]);

            self::assertSame(['id' => 1], $call($client), $label);
            $this->assertSingleRequest($client, $method, $url, '{}');
        }
    }

    public function testIdeaIssueWritesReturnWholeBodiesAndEncodeEmptyBodiesAndFieldsMap(): void
    {
        $client = new TestClient();
        $updated = ['issues' => [['id' => 7, 'provider' => 'linear']], 'providers' => [], 'extra' => 'kept'];
        $client->http->json(200, $updated);
        $client->http->json(200, ['issues' => []]);
        $attrs = [
            'provider' => 'jira',
            'title' => 'Export reports',
            'request_id' => 'jira-1',
            'confirm' => true,
            'jira_revision' => 'jira-r1',
            'fields' => [],
        ];
        $original = $attrs;

        self::assertSame($updated, $client->ideaIssues->create(42, $attrs));
        self::assertSame(['issues' => []], $client->ideaIssues->search(42));
        self::assertSame($original, $attrs);
        self::assertSame(2, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('POST', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ideas/42/issues', $requests[0]->url);
        self::assertSame(
            '{"provider":"jira","title":"Export reports","request_id":"jira-1","confirm":true,'
            . '"jira_revision":"jira-r1","fields":{}}',
            $requests[0]->body,
        );
        self::assertSame('POST', $requests[1]->method);
        self::assertSame('https://api.getgist.com/ideas/42/issues/search', $requests[1]->url);
        self::assertSame('{}', $requests[1]->body);
        foreach ($requests as $request) {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
    }

    public function testIdeaIssueSyncWritesReturnWholeBodiesAndSendExactWireBodies(): void
    {
        $updated = [
            'issues' => [['id' => 7, 'provider' => 'linear', 'sync' => false]],
            'providers' => [],
            'extra' => 'kept',
        ];
        $accepted = ['accepted' => true, 'detail' => 'kept'];

        $client = new TestClient();
        $client->http->json(200, $updated);
        self::assertSame($updated, $client->ideaIssues->update(42, 7, sync: false, confirm: true));
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"sync":false,"confirm":true}',
        );

        $client = new TestClient();
        $client->http->json(200, $updated);
        self::assertSame($updated, $client->ideaIssues->refresh(42, 7));
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/refresh',
            null,
        );

        $client = new TestClient('oauth-provider-27');
        $client->http->json(200, $accepted);
        $attrs = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $original = $attrs;
        self::assertSame($accepted, $client->ideaIssues->statusEvent(42, 7, $attrs));
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/status',
            '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}',
        );
        self::assertSame('Bearer oauth-provider-27', $request->headers['Authorization'] ?? null);
        self::assertSame($original, $attrs);

        $client = new TestClient();
        $client->http->json(200, $updated);
        self::assertSame($updated, $client->ideaIssues->unlink(42, 7, confirm: true));
        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"confirm":true}',
        );

        $client = new TestClient();
        $client->http->json(200, $updated);
        self::assertSame($updated, $client->ideaIssues->unlink(42, 8));
        $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/8',
            '{}',
        );
    }

    public function testInsightWritesPreserveZeroOffsetsExplicitNullsAndExactWireBodies(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'insight' => [
                'id' => 43,
                'origin' => 'gist',
                'quote' => 'Export',
                'quote_start' => 0,
                'quote_length' => 6,
                'idea_id' => 7,
            ],
        ]);
        $attrs = [
            'origin' => 'gist',
            'conversation_id' => 42,
            'message_id' => 7,
            'quote' => 'Export',
            'quote_start' => 0,
            'quote_length' => 6,
            'kind' => 'asked',
            'idea_id' => 7,
            'request_id' => 'gist-1',
        ];
        $original = $attrs;

        $result = $client->insights->create($attrs);

        self::assertSame(0, $result['quote_start']);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/insights',
            '{"origin":"gist","conversation_id":42,"message_id":7,"quote":"Export",'
            . '"quote_start":0,"quote_length":6,"kind":"asked","idea_id":7,"request_id":"gist-1"}',
        );
        self::assertSame($original, $attrs);

        $client = new TestClient();
        $cleared = [
            'id' => 42,
            'origin' => 'external',
            'idea_id' => null,
            'source_url' => null,
            'found_by_ai' => false,
        ];
        $client->http->json(200, ['insight' => $cleared]);
        $updateAttrs = ['idea_id' => null, 'source_url' => null];
        $updateOriginal = $updateAttrs;

        self::assertSame($cleared, $client->insights->update(42, $updateAttrs));
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/insights/42',
            '{"idea_id":null,"source_url":null}',
        );
        self::assertSame($updateOriginal, $updateAttrs);
    }

    public function testInsightExtractionPreservesCallerOrderConfirmationAndOpaqueId(): void
    {
        $client = new TestClient();
        $queued = ['status' => 'queued'];
        $client->http->json(200, ['extraction' => $queued]);
        $attrs = [
            'request_id' => 'interview-42',
            'confirm' => true,
            'messages' => [
                ['from' => 'teammate', 'text' => 'We export every Friday.'],
                ['from' => 'customer', 'text' => 'Need a calendar for me@example.org'],
            ],
        ];
        $original = $attrs;

        self::assertSame($queued, $client->insights->extract($attrs));
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/insights/extractions',
            '{"request_id":"interview-42","confirm":true,"messages":['
            . '{"from":"teammate","text":"We export every Friday."},'
            . '{"from":"customer","text":"Need a calendar for me@example.org"}]}',
        );
        self::assertSame($original, $attrs);

        $client = new TestClient();
        $client->http->json(200, ['extraction' => ['status' => 'completed', 'candidates' => []]]);
        self::assertSame(
            ['status' => 'completed', 'candidates' => []],
            $client->insights->extraction('interview-42'),
        );
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/insights/extractions/interview-42',
            null,
        );
        self::assertSame(1, $client->http->requestCount());
    }

    public function testBoardAndRoadmapReadsPreserveUnknownFieldsAndDoNotMutateFilters(): void
    {
        $client = new TestClient();
        $board = [
            'id' => 3,
            'name' => 'Feature requests',
            'position' => 2,
            'metadata' => ['hidden' => false],
        ];
        $client->http->json(200, [
            'boards' => [$board],
            'total_count' => 1,
            'pages' => ['next' => 'https://api.getgist.com/boards?page=2'],
        ]);
        $boardFilters = ['page' => 1, 'per_page' => 2];
        $originalBoardFilters = $boardFilters;

        $boardPage = $client->boards->list($boardFilters);

        self::assertSame([$board], $boardPage->toArray());
        self::assertSame($originalBoardFilters, $boardFilters);
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/boards?page=1&per_page=2',
            null,
        );

        $client = new TestClient();
        $post = [
            'id' => 7,
            'title' => 'Export filtered reports',
            'body_html' => '<p>Download the selected rows.</p>',
            'board_id' => 3,
            'status' => 'planned',
            'votes' => 12,
            'published_at' => '2026-12-20T10:00:00.000Z',
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, [
            'roadmap' => [$post],
            'total_count' => 1,
            'pages' => (object) [],
        ]);
        $roadmapFilters = ['board_id' => 3, 'status' => 'planned'];
        $originalRoadmapFilters = $roadmapFilters;

        $roadmapPage = $client->roadmap->list($roadmapFilters);

        self::assertSame([$post], $roadmapPage->toArray());
        self::assertSame($originalRoadmapFilters, $roadmapFilters);
        self::assertFalse(property_exists($roadmapPage, 'total_count'));
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/roadmap?board_id=3&status=planned',
            null,
        );

        $client = new TestClient();
        $client->http->json(200, ['post' => $post, 'extra' => 'ignored']);
        self::assertSame($post, $client->roadmap->find(7));
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/roadmap/7', null);
    }

    public function testPrivatePostReadsAndWritesPreserveDraftPayloadsUnknownFieldsAndCallerInput(): void
    {
        $client = new TestClient();
        $post = [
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
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, [
            'posts' => [$post],
            'total_count' => 1,
            'pages' => ['next' => 'https://api.getgist.com/posts?state=draft&page=2'],
        ]);
        $filters = ['state' => 'draft', 'idea_id' => 42, 'page' => 1];
        $originalFilters = $filters;

        $page = $client->posts->list($filters);

        self::assertSame([$post], $page->toArray());
        self::assertSame($originalFilters, $filters);
        self::assertFalse(property_exists($page, 'total_count'));
        $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/posts?state=draft&idea_id=42&page=1',
            null,
        );

        $client = new TestClient();
        $client->http->json(200, ['post' => $post, 'extra' => 'ignored']);
        self::assertSame($post, $client->posts->find(7));
        $this->assertSingleRequest($client, 'GET', 'https://api.getgist.com/posts/7', null);

        $client = new TestClient();
        $client->http->json(200, ['post' => $post]);
        $createAttrs = ['idea_id' => 42];
        $originalCreateAttrs = $createAttrs;
        self::assertSame($post, $client->posts->create($createAttrs, idea_id: 43));
        self::assertSame($originalCreateAttrs, $createAttrs);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts',
            '{"idea_id":43}',
        );

        $client = new TestClient();
        $cleared = $post;
        $cleared['version'] = 3;
        $cleared['draft']['board_id'] = null;
        $cleared['draft']['assignee_id'] = null;
        $client->http->json(200, ['post' => $cleared]);
        $attrs = [
            'title' => 'Export filtered report',
            'body_html' => '<p>Download the selected rows.</p>',
            'board_id' => 3,
            'assignee_id' => 5,
            'version' => 2,
        ];
        $originalAttrs = $attrs;
        self::assertSame(
            $cleared,
            $client->posts->update(7, $attrs, board_id: null, assignee_id: null),
        );
        self::assertSame($originalAttrs, $attrs);
        $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/posts/7',
            '{"title":"Export filtered report","body_html":"<p>Download the selected rows.</p>",'
            . '"board_id":null,"assignee_id":null,"version":2}',
        );
    }

    public function testPrivatePostPublicationPreservesReviewFlagsUnknownFieldsAndCallerInput(): void
    {
        $draft = [
            'title' => 'Export filtered report',
            'body_html' => '<p>Download the selected rows.</p>',
            'board_id' => 3,
            'assignee_id' => 5,
        ];
        $client = new TestClient();
        $preview = [
            'post' => [
                'id' => 7,
                'idea_id' => 42,
                'state' => 'draft',
                'version' => 2,
                'status' => 'planned',
                'draft' => $draft,
                'live' => null,
                'votes' => 12,
            ],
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
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, ['preview' => $preview, 'extra' => 'ignored']);
        $previewAttrs = ['version' => 2, 'status' => 'planned'];
        $originalPreviewAttrs = $previewAttrs;

        self::assertSame(
            $preview,
            $client->posts->preview(7, $previewAttrs, status: 'in_progress'),
        );
        self::assertSame($originalPreviewAttrs, $previewAttrs);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/7/preview',
            '{"version":2,"status":"in_progress"}',
        );

        $client = new TestClient();
        $published = [
            'id' => 7,
            'idea_id' => 42,
            'state' => 'published',
            'version' => 3,
            'status' => 'planned',
            'draft' => $draft,
            'live' => $draft,
            'votes' => 12,
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, ['post' => $published, 'extra' => 'ignored']);
        $publishAttrs = [
            'version' => 2,
            'status' => 'planned',
            'review' => 'post-review-token-7',
        ];
        $originalPublishAttrs = $publishAttrs;

        self::assertSame($published, $client->posts->publish(7, $publishAttrs));
        self::assertSame($originalPublishAttrs, $publishAttrs);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/7/publish',
            '{"version":2,"status":"planned","review":"post-review-token-7"}',
        );

        $client = new TestClient();
        $unpublished = [
            'id' => 8,
            'idea_id' => 57,
            'state' => 'unpublished',
            'version' => 5,
            'status' => 'in_progress',
            'draft' => $draft,
            'live' => $draft,
            'votes' => 8,
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, ['post' => $unpublished]);
        self::assertSame($unpublished, $client->posts->unpublish(8, version: 4));
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/unpublish',
            '{"version":4}',
        );

        $client = new TestClient();
        $statusPreview = [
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
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, ['preview' => $statusPreview, 'extra' => 'ignored']);
        $statusAttrs = ['version' => 4, 'status' => 'planned', 'update_both' => false];
        $originalStatusAttrs = $statusAttrs;

        self::assertSame($statusPreview, $client->posts->statusPreview(8, $statusAttrs));
        self::assertSame($originalStatusAttrs, $statusAttrs);
        self::assertFalse($statusAttrs['update_both']);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/status_preview',
            '{"version":4,"status":"planned","update_both":false}',
        );
        $encoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(false, $encoded['update_both']);

        $client = new TestClient();
        $changed = [
            'id' => 8,
            'idea_id' => 57,
            'state' => 'published',
            'version' => 5,
            'status' => 'planned',
            'draft' => $draft,
            'live' => $draft,
            'votes' => 8,
            'unknown_field' => ['kept' => true],
        ];
        $client->http->json(200, ['post' => $changed, 'extra' => 'ignored']);
        $changeAttrs = [
            'version' => 4,
            'status' => 'planned',
            'update_both' => false,
            'review' => $statusPreview['review'],
        ];
        $originalChangeAttrs = $changeAttrs;

        self::assertSame($changed, $client->posts->changeStatus(8, $changeAttrs));
        self::assertSame($originalChangeAttrs, $changeAttrs);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/posts/8/change_status',
            '{"version":4,"status":"planned","update_both":false,"review":"status-review-token-8"}',
        );
    }

    public function testNewsItemShippingPreviewPreservesOrderedIdeaIdsFalseUnknownFieldsAndCallerInput(): void
    {
        $preview = [
            'review' => 'shipping-review-token-3',
            'changes' => [[
                'topic_id' => 42,
                'idea' => 'open',
                'next_idea' => 'shipped',
                'post' => null,
                'next_post' => null,
                'state' => null,
                'live_title' => null,
                'can_update_both' => false,
                'notification' => 'none',
                'stops_release' => false,
                'shared_release' => false,
                'server_note' => 'kept',
            ]],
            'server_extra' => 'kept',
        ];
        $client = new TestClient();
        $client->http->json(200, ['preview' => $preview, 'outer_extra' => 'ignored']);
        $attrs = ['idea_ids' => [57, 42], 'ship_posts_on_publish' => true];
        $original = $attrs;

        self::assertSame(
            $preview,
            $client->newsItems->shippingPreview(3, $attrs, ship_posts_on_publish: false),
        );
        self::assertSame($original, $attrs);
        $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/news_centers/3/news_items/shipping_preview',
            '{"idea_ids":[57,42],"ship_posts_on_publish":false}',
        );

        $client = new TestClient();
        $client->http->json(200, ['preview' => $preview]);
        $omitted = ['idea_ids' => [42, 57]];
        $originalOmitted = $omitted;

        self::assertSame($preview, $client->newsItems->shippingPreview(3, $omitted));
        self::assertSame($originalOmitted, $omitted);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/news_centers/3/news_items/shipping_preview',
            '{"idea_ids":[42,57]}',
        );
        $encoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('ship_posts_on_publish', $encoded);
    }

    public function testTicketWritesEncodeEmptyMapsAndKeepCallerInput(): void
    {
        $operations = [
            'tickets.create' => [
                fn (TestClient $c, array $attrs) => $c->tickets->create($attrs),
                'POST',
                'https://api.getgist.com/tickets',
                201,
            ],
            'conversations.convert_to_ticket' => [
                fn (TestClient $c, array $attrs) => $c->conversations->convertToTicket(5, $attrs),
                'POST',
                'https://api.getgist.com/conversations/5/convert',
                201,
            ],
            'tickets.update' => [
                fn (TestClient $c, array $attrs) => $c->tickets->update(5, $attrs),
                'PATCH',
                'https://api.getgist.com/tickets/5',
                200,
            ],
            'tickets.link' => [
                fn (TestClient $c, array $attrs) => $c->tickets->link(5, $attrs),
                'POST',
                'https://api.getgist.com/tickets/5/link',
                200,
            ],
            'tickets.unlink' => [
                fn (TestClient $c, array $attrs) => $c->tickets->unlink(5, $attrs),
                'DELETE',
                'https://api.getgist.com/tickets/5/link',
                200,
            ],
            'tickets.share' => [
                fn (TestClient $c, array $attrs) => $c->tickets->share(5, $attrs),
                'POST',
                'https://api.getgist.com/tickets/5/share',
                200,
            ],
            'tickets.delete' => [
                fn (TestClient $c, array $attrs) => $c->tickets->delete(5, $attrs),
                'DELETE',
                'https://api.getgist.com/tickets/5',
                200,
            ],
        ];
        $expectedBody = '{"ticket_type_id":9,"contact":{},"message":{"body":"x","from":{}},"fields":{},"from":{}}';

        foreach ($operations as $label => [$call, $method, $url, $status]) {
            $client = new TestClient();
            $client->http->json($status, ['ticket' => ['id' => 1]]);
            $attrs = [
                'ticket_type_id' => 9,
                'contact' => [],
                'message' => ['body' => 'x', 'from' => []],
                'fields' => [],
                'from' => [],
            ];
            $original = $attrs;

            $result = $call($client, $attrs);

            self::assertSame(['id' => 1], $result, $label);
            $this->assertSingleRequest($client, $method, $url, $expectedBody);
            self::assertSame($original, $attrs, $label . ' mutated input');
        }
    }

    public function testBatchCreateRejectsNullLocallyAndSendsEmptyListForServerValidation(): void
    {
        $client = new TestClient();
        try {
            $client->contacts->batchCreate(null);
            self::fail('Expected TypeError');
        } catch (TypeError $exception) {
            self::assertSame('contacts must be an array', $exception->getMessage());
        }
        self::assertSame(0, $client->http->requestCount());

        $client->http->json(422, [
            'errors' => [['code' => 'validation_error', 'message' => 'Contacts must not be empty']],
        ]);
        $contacts = [];
        try {
            $client->contacts->batchCreate($contacts);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $exception) {
            self::assertSame(422, $exception->status);
            self::assertSame('Contacts must not be empty', $exception->getMessage());
        }
        self::assertSame([], $contacts);
        $this->assertSingleRequest($client, 'POST', 'https://api.getgist.com/contacts/batch', '{"contacts":[]}');
    }

    public function testTagContactWritesRejectListShapedElementsBeforeIo(): void
    {
        foreach (['tagContacts', 'untagContacts'] as $method) {
            foreach ([['a@x.com'], []] as $element) {
                $client = new TestClient();
                $attrs = ['name' => 'VIP', 'contacts' => [$element]];
                $original = $attrs;
                try {
                    $client->tags->{$method}($attrs);
                    self::fail('Expected InvalidArgumentException for ' . $method);
                } catch (InvalidArgumentException $exception) {
                    self::assertSame('each contact must be a map', $exception->getMessage());
                }
                self::assertSame(0, $client->http->requestCount());
                self::assertSame($original, $attrs);
            }
        }
    }

    public function testArticleSearchNextPageUsesServerLinkAndDropsSearchTextPerPAGE08(): void
    {
        $client = new TestClient();
        $client->http->json(200, [
            'articles' => [['id' => 1, 'slug_id' => 'refund']],
            'page' => ['next' => 'https://api.getgist.com/articles/search?page=2'],
        ]);
        $client->http->json(200, [
            'articles' => [['id' => 2, 'slug_id' => 'refund-page-2']],
            'page' => (object) [],
        ]);

        $page = $client->articles->search(['search_text' => 'refund', 'language' => 'en']);

        self::assertTrue($page->hasNextPage());
        self::assertSame(1, $client->http->requestCount());
        self::assertSame(
            'https://api.getgist.com/articles/search?search_text=refund&language=en',
            $client->http->lastRequest()->url,
        );

        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2, 'slug_id' => 'refund-page-2']], $next->toArray());
        self::assertSame(2, $client->http->requestCount());
        self::assertSame('GET', $client->http->lastRequest()->method);
        self::assertSame('https://api.getgist.com/articles/search?page=2', $client->http->lastRequest()->url);

        $client->http->json(200, [
            'articles' => [['id' => 2, 'slug_id' => 'refund-page-2']],
            'page' => (object) [],
        ]);
        $client->articles->search(['search_text' => 'refund', 'page' => 2]);
        self::assertSame(3, $client->http->requestCount());
        self::assertSame(
            'https://api.getgist.com/articles/search?search_text=refund&page=2',
            $client->http->lastRequest()->url,
        );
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
            self::assertArrayNotHasKey('Content-Length', $request->headers);
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
            self::assertSame((string) strlen($body), $request->headers['Content-Length'] ?? null);
        }

        return $request;
    }
}
