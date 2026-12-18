<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\Page;
use Gist\Api\Tests\Support\Harness;
use Gist\Api\Tests\Support\ProbeResource;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TypeError;

final class ResourceHelpersTest extends TestCase
{
    public function testAttributesMergePositionalAndKeywordValuesWithoutMutatingInputs(): void
    {
        $nested = ['city' => 'Paris'];
        $attrs = ['a' => 1, 2 => 'two', 'b' => 2, 'custom_properties' => $nested];
        $kwargs = ['b' => 3, 'c' => 4];

        $result = (new ProbeResource((new Harness())->transport))->attributesCall($attrs, $kwargs);

        self::assertSame([
            'a' => 1,
            '2' => 'two',
            'b' => 3,
            'custom_properties' => ['city' => 'Paris'],
            'c' => 4,
        ], $result);
        self::assertSame(['city' => 'Paris'], $attrs['custom_properties']);
        self::assertSame(['a' => 1, 2 => 'two', 'b' => 2, 'custom_properties' => $nested], $attrs);

        try {
            (new ProbeResource((new Harness())->transport))->attributesCall('nope');
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }
    }

    public function testForcedFieldsOverrideAndKeepInsertionOrderOnCopies(): void
    {
        $body = ['email' => 'a@example.com', 'id' => 999, 'assignee_id' => 3];
        $forced = ['id' => 39, 'assignee_id' => null, 'unsubscribed' => true];

        $result = (new ProbeResource((new Harness())->transport))->forcedCall($body, $forced);

        self::assertSame([
            'email' => 'a@example.com',
            'id' => 39,
            'assignee_id' => null,
            'unsubscribed' => true,
        ], $result);
        self::assertSame(['email' => 'a@example.com', 'id' => 999, 'assignee_id' => 3], $body);
    }

    public function testPathSegmentsPercentEncodeDotsSlashesSpacesPlusAtAndUnicode(): void
    {
        $probe = new ProbeResource((new Harness())->transport);

        self::assertSame('/contacts/a%2Eb%2Fc%40d%2Be', $probe->pathCall('contacts', 'a.b/c@d+e'));
        self::assertSame('/contacts/a%20b', $probe->pathCall('contacts', 'a b'));
        self::assertSame('/subscription_types/42', $probe->pathCall('subscription_types', 42));
        self::assertSame('/contacts/%C3%A9', $probe->pathCall('contacts', 'é'));

        try {
            $probe->pathCall([]);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }
    }

    public function testRequireIdValidatesRequiredBlankDotAndTypesWithArgumentName(): void
    {
        $probe = new ProbeResource((new Harness())->transport);

        self::assertSame('42', $probe->idCall(42));
        self::assertSame('0', $probe->idCall(0));
        self::assertSame(' id with space ', $probe->idCall(' id with space ', 'id with space'));

        foreach ([null, '', '   '] as $value) {
            try {
                $probe->idCall($value, 'contact_id');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('contact_id is required', $exception->getMessage());
            }
        }
        foreach (['.', '..'] as $value) {
            try {
                $probe->idCall($value, 'contact_id');
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('contact_id is invalid', $exception->getMessage());
            }
        }
        foreach ([true, 1.5, [], new \stdClass()] as $value) {
            try {
                $probe->idCall($value, 'id');
                self::fail('Expected TypeError');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRequireNotBlankAndExactlyOneFollowLookupRules(): void
    {
        $probe = new ProbeResource((new Harness())->transport);

        self::assertSame(42, $probe->notBlankCall('user_id', 42));
        self::assertSame('a@example.com', $probe->notBlankCall('email', 'a@example.com'));
        foreach ([null, '', '  '] as $value) {
            try {
                $probe->notBlankCall('email', $value);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('email must not be blank', $exception->getMessage());
            }
        }
        foreach ([true, 1.5, []] as $value) {
            try {
                $probe->notBlankCall('email', $value);
                self::fail('Expected TypeError');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(
            ['email' => 'a@example.com'],
            $probe->exactlyOneCall(['email' => 'a@example.com', 'user_id' => null], ['email', 'user_id']),
        );
        self::assertSame(
            ['user_id' => 42],
            $probe->exactlyOneCall(['email' => null, 'user_id' => 42], ['email', 'user_id']),
        );

        try {
            $probe->exactlyOneCall([], ['email', 'user_id']);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pass exactly one of email or user_id', $exception->getMessage());
        }
        try {
            $probe->exactlyOneCall(
                ['email' => 'a@example.com', 'user_id' => 42],
                ['email', 'user_id'],
            );
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('pass exactly one of email or user_id', $exception->getMessage());
        }
        foreach ([
            [['email' => '', 'user_id' => 42], 'email must not be blank'],
            [['email' => '', 'user_id' => null], 'email must not be blank'],
            [['email' => null, 'user_id' => '  '], 'user_id must not be blank'],
        ] as [$values, $message]) {
            try {
                $probe->exactlyOneCall($values, ['email', 'user_id']);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testRejectLookupParamsNamesAllGivenKeysAndReplacementMethod(): void
    {
        $probe = new ProbeResource((new Harness())->transport);

        try {
            $probe->rejectLookupCall(
                ['external_id' => 'ext-1', 'page' => 2],
                ['external_id', 'domain'],
                'companies.find_by',
            );
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('external_id looks up one record; use companies.find_by', $exception->getMessage());
        }

        try {
            $probe->rejectLookupCall(
                ['domain' => 'acme.com', 'external_id' => 'ext-1'],
                ['external_id', 'domain'],
                'companies.find_by',
            );
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('domain and external_id looks up one record; use companies.find_by', $exception->getMessage());
        }

        $probe->rejectLookupCall(['page' => 2, 'status' => 'open'], ['external_id', 'domain'], 'companies.find_by');
        self::addToAssertionCount(1);
    }

    public function testQueryEncodingPreservesFalseZeroArraysAndDropsNulls(): void
    {
        $harness = new Harness();
        $harness->http->json(200, ['items' => []]);

        $harness->transport->request('GET', '/items', [
            'active' => false,
            'count' => 0,
            'include_notes' => true,
            'tag_ids' => [1, 2],
            'skip' => null,
            'blank_array' => [],
        ]);

        self::assertSame(
            'https://api.getgist.com/items?active=false&count=0&include_notes=true&tag_ids=1&tag_ids=2',
            $harness->http->lastRequest()->url,
        );
    }

    public function testQueryEncodingEmptyReturnsNoQuestionMarkAndMergesWithExistingQuery(): void
    {
        $harness = new Harness();
        $harness->http->json(200, []);
        $harness->transport->request('GET', '/contacts', ['skip' => null]);
        self::assertSame('https://api.getgist.com/contacts', $harness->http->requests()[0]->url);

        $harness->http->json(200, []);
        $harness->transport->request('GET', '/contacts?status=active', ['page' => 2]);
        self::assertSame('https://api.getgist.com/contacts?status=active&page=2', $harness->http->requests()[1]->url);
    }

    public function testQueryFormEncodingSpecialAndUnicodeCharacters(): void
    {
        $harness = new Harness();
        $harness->http->json(200, []);

        $harness->transport->request('GET', '/contacts', ['q' => 'a b+c@d é']);

        self::assertSame(
            'https://api.getgist.com/contacts?q=a+b%2Bc%40d+%C3%A9',
            $harness->http->lastRequest()->url,
        );
    }

    public function testResourceBaseHttpHelpersUnwrapEnvelopesAndReturnWholeBodies(): void
    {
        $harness = new Harness();
        $probe = new ProbeResource($harness->transport);

        $harness->http->json(200, ['contact' => ['id' => 5]]);
        self::assertSame(['id' => 5], $probe->getCall('/contacts/5', null, 'contact'));

        $harness->http->json(200, ['id' => 5]);
        self::assertSame(['id' => 5], $probe->getCall('/contacts/5', null, 'contact'));

        $harness->http->json(201, ['contact' => ['id' => 9]]);
        self::assertSame(['id' => 9], $probe->postCall('/contacts', ['email' => 'x@example.com'], 'contact'));
        self::assertSame('{"email":"x@example.com"}', $harness->http->lastRequest()->body);

        $harness->http->json(200, ['contact' => ['id' => 9, 'name' => 'Ada']]);
        self::assertSame(['id' => 9, 'name' => 'Ada'], $probe->patchCall('/contacts/9', ['name' => 'Ada'], 'contact'));

        $harness->http->json(200, ['contact' => ['id' => 9, 'deleted' => true]]);
        self::assertSame(['id' => 9, 'deleted' => true], $probe->deleteCall('/contacts/9', null, null, 'contact'));

        $harness->http->json(200, ['ok' => true]);
        self::assertSame(['ok' => true], $probe->requestCall('GET', '/whole'));
    }

    public function testResourceBaseDeleteWithJsonBodySendsContentTypeAndQuery(): void
    {
        $harness = new Harness();
        $probe = new ProbeResource($harness->transport);
        $harness->http->json(200, ['conversation' => ['id' => 5]]);

        $result = $probe->deleteCall('/conversations/5/tags', null, ['tag_id' => 2], 'conversation');

        self::assertSame(['id' => 5], $result);
        $request = $harness->http->lastRequest();
        self::assertSame('DELETE', $request->method);
        self::assertSame('{"tag_id":2}', $request->body);
        self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
    }

    public function testResourceBaseRawPostReusesBytesAndHeadersOnRetry(): void
    {
        $harness = new Harness(maxRetries: 2);
        $probe = new ProbeResource($harness->transport);
        $raw = "--GistAPI-abc\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.bin\"\r\nContent-Type: application/octet-stream\r\n\r\n\xFF\x00\x01\r\n--GistAPI-abc--\r\n";
        $harness->http->raw(429, '{"message":"Slow down"}');
        $harness->http->json(201, ['asset' => ['url' => 'https://cdn.test/a.png']]);

        $result = $probe->postRawCall(
            '/assets',
            $raw,
            'multipart/form-data; boundary=GistAPI-abc',
            'asset',
        );

        self::assertSame(['url' => 'https://cdn.test/a.png'], $result);
        self::assertSame(2, $harness->http->requestCount());
        self::assertSame([1.0], $harness->pauses);
        foreach ($harness->http->requests() as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame('/assets', parse_url($request->url, PHP_URL_PATH));
            self::assertSame($raw, $request->body);
            self::assertSame('multipart/form-data; boundary=GistAPI-abc', $request->headers['Content-Type'] ?? null);
            self::assertSame((string) strlen($raw), $request->headers['Content-Length'] ?? null);
        }
    }

    public function testResourceBaseListMethodReturnsPageAndUsesRecordsMarker(): void
    {
        $harness = new Harness();
        $probe = new ProbeResource($harness->transport);
        $harness->http->json(200, [
            'contacts' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/contacts?page=2'],
        ]);

        $page = $probe->listCall('/contacts', ['page' => 1], 'contacts');

        self::assertInstanceOf(Page::class, $page);
        self::assertSame([['id' => 1]], $page->toArray());
        self::assertTrue($page->hasNextPage());
        self::assertSame('https://api.getgist.com/contacts?page=1', $harness->http->lastRequest()->url);

        $harness->http->raw(200, '{"errors":["x"]}');
        try {
            $probe->listCall('/contacts', null, 'contacts');
            self::fail('Expected UnprocessableEntityError');
        } catch (\Gist\Api\UnprocessableEntityError) {
            self::addToAssertionCount(1);
        }
    }

    public function testResourceBaseListMethodPassesPostBodyForSearchAndPageFollowsIt(): void
    {
        $harness = new Harness();
        $probe = new ProbeResource($harness->transport);
        $harness->http->json(200, [
            'conversations' => [['id' => 1]],
            'pages' => ['next' => 'https://api.getgist.com/conversations/search?page=2'],
        ]);
        $harness->http->json(200, ['conversations' => [['id' => 2]], 'pages' => (object) []]);
        $body = ['filter_query' => [['field' => 'state', 'operator' => '=', 'value' => 'open']]];

        $page = $probe->listCall('/conversations/search', ['per_page' => 1], 'conversations', 'POST', $body);
        $next = $page->nextPage();

        self::assertInstanceOf(Page::class, $next);
        self::assertSame([['id' => 2]], $next->toArray());
        self::assertSame(2, $harness->http->requestCount());
        foreach ($harness->http->requests() as $request) {
            self::assertSame('POST', $request->method);
            self::assertSame('{"filter_query":[{"field":"state","operator":"=","value":"open"}]}', $request->body);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
        }
        self::assertSame(
            'https://api.getgist.com/conversations/search?page=2',
            $harness->http->lastRequest()->url,
        );
    }

    public function testPageFallsBackToPageWhenRawJsonPagesIsAList(): void
    {
        $transport = (new Harness())->transport;
        $rawBody = json_decode(
            '{"teams":[],"pages":[],"page":{"next":"https://api.getgist.com/teams?page=2"}}',
            false,
            512,
            JSON_THROW_ON_ERROR,
        );

        $page = new Page($transport, $rawBody, 'teams');

        self::assertSame(['next' => 'https://api.getgist.com/teams?page=2'], $page->pages);
        self::assertTrue($page->hasNextPage());
    }

    public function testPageTreatsRawJsonEmptyPagesObjectAsPresentMetadata(): void
    {
        $transport = (new Harness())->transport;
        $rawBody = json_decode(
            '{"teams":[],"pages":{},"page":{"next":"https://api.getgist.com/teams?page=2"}}',
            false,
            512,
            JSON_THROW_ON_ERROR,
        );

        $page = new Page($transport, $rawBody, 'teams');

        self::assertSame([], $page->pages);
        self::assertFalse($page->hasNextPage());
    }

    public function testResourceBaseGetLinkFollowsForeignLinkAgainstBaseAndWrapsWholeBody(): void
    {
        $harness = new Harness();
        $probe = new ProbeResource($harness->transport);
        $harness->http->json(200, ['teams' => [['id' => 2]]]);

        $result = $probe->getLinkCall('https://evil.example/teams?page=2');

        self::assertSame(['teams' => [['id' => 2]]], $result);
        self::assertSame('https://api.getgist.com/teams?page=2', $harness->http->lastRequest()->url);
    }

    public function testTokenAndBaseUrlValidationNormalisesAndRejectsInvalidInputs(): void
    {
        self::assertSame('tok', \Gist\Api\Internal\Validation::normalizeToken(' Bearer   tok '));
        self::assertSame('Bearer:tok', \Gist\Api\Internal\Validation::normalizeToken('Bearer:tok'));
        self::assertSame('https://x.test/api', \Gist\Api\Internal\Validation::normalizeBaseUrl('https://x.test/api/'));

        foreach (['Bearer Bearer tok', "tok\tmore", 'é'] as $token) {
            try {
                \Gist\Api\Internal\Validation::normalizeToken($token);
                self::fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('access_token contains invalid characters', $exception->getMessage());
            }
        }
        try {
            \Gist\Api\Internal\Validation::normalizeToken(123);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }

        foreach ([
            'http://x.test:',
            'http://x.test:0',
            'http://x.test:65536',
            'http://x.test:abc',
            'http://',
            'http:///path',
            'https://x .test',
            'https://x.test/%zz',
            'https://x.test/path\\evil',
        ] as $url) {
            try {
                \Gist\Api\Internal\Validation::normalizeBaseUrl($url);
                self::fail('Expected InvalidArgumentException for ' . $url);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('base_url must be an http(s) URL', $exception->getMessage());
            }
        }
        self::assertSame('http://[::1]:8080', \Gist\Api\Internal\Validation::normalizeBaseUrl('http://[::1]:8080'));
        self::assertSame('https://x.test:8443/api', \Gist\Api\Internal\Validation::normalizeBaseUrl('https://x.test:8443/api/'));
        try {
            \Gist\Api\Internal\Validation::normalizeBaseUrl(5);
            self::fail('Expected TypeError');
        } catch (TypeError) {
            self::addToAssertionCount(1);
        }
    }

    public function testClientUnknownPropertiesDoNotExposeTokenOrTriggerResourceStubs(): void
    {
        $client = new \Gist\Api\Client('tok');

        self::assertFalse(isset($client->bogus));
        try {
            $value = $client->bogus;
            unset($value);
            self::fail('Expected Error');
        } catch (\Error $error) {
            self::assertStringNotContainsString('tok', $error->getMessage());
        }
        self::assertTrue(isset($client->contacts));
    }

    public function testErrorParserFallsThroughErrorsObjectToTopLevelMessage(): void
    {
        $error = \Gist\Api\ApiError::fromResponse(400, [], '{"errors":{"email":["bad"]},"message":"Bad request"}');

        self::assertSame('Bad request', $error->getMessage());
        self::assertSame([], $error->errors);
    }
}
