<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Resources;

use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\ConnectionError;
use Gist\Api\Internal\HttpRequest;
use Gist\Api\Internal\TransportFailure;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Gist\Api\PermissionError;
use Gist\Api\Resources\IdeaIssues;
use Gist\Api\ServerError;
use Gist\Api\Tests\Support\TestClient;
use Gist\Api\UnprocessableEntityError;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class IdeaIssuesTest extends TestCase
{
    public function testRES_375_idea_issues_list_fetches_whole_issues_body_without_paging_or_unwrapping(): void
    {
        $client = new TestClient();
        $body = ['issues' => [$this->linearIssue()]];
        $client->http->json(200, $body);

        $result = $client->ideaIssues->list(42);

        self::assertSame($body, $result);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ideas/42/issues',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_376_idea_issues_list_preserves_providers_and_destinations_metadata_alongside_issues(): void
    {
        $client = new TestClient();
        $body = $this->updatedList();
        $client->http->json(200, $body);

        $result = $client->ideaIssues->list(42);

        self::assertSame($body, $result);
        self::assertSame([$this->providerSummary()], $result['providers']);
        self::assertSame($this->githubDestination(), $result['github_destination']);
        self::assertSame($this->jiraDestination(), $result['jira_destination']);
        self::assertSame('kept', $result['extra']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'GET',
            'https://api.getgist.com/ideas/42/issues',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_377_idea_issues_search_posts_provider_and_query_and_returns_the_whole_issues_body(): void
    {
        $client = new TestClient();
        $issue = [
            'external_id' => 'ext-7',
            'identifier' => 'ENG-7',
            'title' => 'Export report',
            'url' => 'https://issues.example/E-7',
            'state' => 'Open',
            'state_type' => 'open',
        ];
        $body = ['issues' => [$issue]];
        $client->http->json(200, $body);

        $result = $client->ideaIssues->search(42, provider: 'app-27', query: 'Export report');

        self::assertSame($body, $result);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/search',
            '{"provider":"app-27","query":"Export report"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_378_idea_issues_search_works_with_a_read_only_key_as_a_single_post_and_never_paginates(): void
    {
        $client = new TestClient('sk-gist-read-only');
        $attrs = ['provider' => 'app-27', 'query' => 'Export'];
        $original = $attrs;
        $secondIssue = array_merge($this->externalIssue(), [
            'id' => 12,
            'external_id' => 'ext-12',
            'identifier' => 'ENG-12',
        ]);
        $body = [
            'issues' => [$this->externalIssue(), $secondIssue],
            'providers' => [$this->providerSummary()],
            'extra' => 'kept',
        ];
        $client->http->json(200, $body);

        $result = $client->ideaIssues->search(42, $attrs);

        self::assertSame($body, $result);
        self::assertSame(['ext-7', 'ext-12'], array_column($result['issues'], 'external_id'));
        self::assertSame('kept', $result['extra']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        self::assertSame($original, $attrs);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/search',
            '{"provider":"app-27","query":"Export"}',
            'Bearer sk-gist-read-only',
        );
        self::assertSame('Bearer sk-gist-read-only', $request->headers['Authorization'] ?? null);
    }

    public function testRES_379_idea_issues_create_links_a_linear_issue_with_one_post_and_returns_the_whole_updated_list_result(): void
    {
        $client = new TestClient();
        $body = [
            'issues' => [$this->linearIssue()],
            'jira_destination' => ['revision' => 'jira-r1', 'required_fields' => []],
        ];
        $client->http->json(200, $body);

        $result = $client->ideaIssues->create(42, identifier: 'ENG-7');

        self::assertSame($body, $result);
        self::assertSame(['revision' => 'jira-r1', 'required_fields' => []], $result['jira_destination']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues',
            '{"identifier":"ENG-7"}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_380_idea_issues_create_links_and_creates_across_providers_and_surfaces_conflicts(): void
    {
        $client = new TestClient(maxRetries: 2);
        $updated = $this->updatedList();
        $url = 'https://api.getgist.com/ideas/42/issues';
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'issue',
                'value' => null,
                'message' => 'Check the linked issues and request ID',
            ]],
        ];
        for ($index = 0; $index < 7; $index++) {
            $client->http->json(200, $updated);
        }
        $client->http->json(409, $conflict);
        $client->http->json(409, $conflict);

        $linearPayload = [
            'title' => 'Export reports',
            'request_id' => 'create-1',
            'confirm' => true,
            'destination' => 'linear-destination-v1',
            'projects_developer_app_id' => 9,
        ];
        $linearAttrs = $linearPayload;
        $linearResult = $client->ideaIssues->create(42, $linearAttrs);
        self::assertSame($updated, $linearResult);
        self::assertSame($linearPayload, $linearAttrs);

        $githubLinkPayload = [
            'provider' => 'github',
            'identifier' => '#8',
            'github_revision' => 'gh-r1',
        ];
        $githubLink = $client->ideaIssues->create(
            42,
            provider: 'github',
            identifier: '#8',
            github_revision: 'gh-r1',
        );
        self::assertSame($updated, $githubLink);
        $destination = $githubLink['github_destination'];
        self::assertSame($this->githubDestination(), $destination);

        $githubCreatePayload = [
            'provider' => 'github',
            'title' => 'Export reports',
            'request_id' => 'gh-1',
            'confirm' => true,
            'repository' => $destination['repository'],
            'repository_id' => $destination['repository_id'],
            'visibility' => $destination['visibility'],
        ];
        self::assertSame($updated, $client->ideaIssues->create(
            42,
            provider: 'github',
            title: 'Export reports',
            request_id: 'gh-1',
            confirm: true,
            repository: $destination['repository'],
            repository_id: $destination['repository_id'],
            visibility: $destination['visibility'],
        ));

        $jiraLinkPayload = [
            'provider' => 'jira',
            'identifier' => 'ENG-7',
            'jira_revision' => 'jira-r1',
            'confirm' => true,
        ];
        self::assertSame($updated, $client->ideaIssues->create(
            42,
            provider: 'jira',
            identifier: 'ENG-7',
            jira_revision: 'jira-r1',
            confirm: true,
        ));

        $jiraFields = ['priority' => '3', 'customfield_1' => 2.5];
        $jiraFieldsOriginal = $jiraFields;
        $jiraCreatePayload = [
            'provider' => 'jira',
            'title' => 'Export reports',
            'request_id' => 'jira-1',
            'confirm' => true,
            'jira_revision' => 'jira-r1',
            'fields' => $jiraFields,
        ];
        self::assertSame($updated, $client->ideaIssues->create(
            42,
            provider: 'jira',
            title: 'Export reports',
            request_id: 'jira-1',
            confirm: true,
            jira_revision: 'jira-r1',
            fields: $jiraFields,
        ));
        self::assertSame($jiraFieldsOriginal, $jiraFields);

        $externalLinkPayload = [
            'provider' => 'app-27',
            'provider_revision' => 'r1',
            'identifier' => 'stable-id',
            'confirm' => true,
        ];
        self::assertSame($updated, $client->ideaIssues->create(
            42,
            provider: 'app-27',
            provider_revision: 'r1',
            identifier: 'stable-id',
            confirm: true,
        ));

        $externalCreatePayload = [
            'provider' => 'app-27',
            'provider_revision' => 'r1',
            'title' => 'Export reports',
            'request_id' => 'app-1',
            'confirm' => true,
        ];
        self::assertSame($updated, $client->ideaIssues->create(
            42,
            provider: 'app-27',
            provider_revision: 'r1',
            title: 'Export reports',
            request_id: 'app-1',
            confirm: true,
        ));

        $staleAttrs = [
            'provider' => 'jira',
            'title' => 'Export reports',
            'request_id' => 'jira-2',
            'confirm' => true,
            'jira_revision' => 'jira-stale',
            'fields' => [],
        ];
        $staleOriginal = $staleAttrs;
        try {
            $client->ideaIssues->create(42, $staleAttrs);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Check the linked issues and request ID', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
        }
        self::assertSame($staleOriginal, $staleAttrs);
        $reusedPayload = [
            'provider' => 'app-27',
            'provider_revision' => 'r1',
            'title' => 'Different title',
            'request_id' => 'app-1',
            'confirm' => true,
        ];
        $reusedAttrs = $reusedPayload;
        try {
            $client->ideaIssues->create(42, $reusedAttrs);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Check the linked issues and request ID', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
        }
        self::assertSame($reusedPayload, $reusedAttrs);
        self::assertSame([], $client->pauses);

        $expectedBodies = [
            $linearPayload,
            $githubLinkPayload,
            $githubCreatePayload,
            $jiraLinkPayload,
            [
                'provider' => 'jira',
                'title' => 'Export reports',
                'request_id' => 'jira-1',
                'confirm' => true,
                'jira_revision' => 'jira-r1',
                'fields' => ['priority' => '3', 'customfield_1' => 2.5],
            ],
            $externalLinkPayload,
            $externalCreatePayload,
            $staleOriginal,
            $reusedPayload,
        ];
        $requests = $client->http->requests();
        self::assertCount(9, $requests);
        foreach ($expectedBodies as $index => $payload) {
            $request = $requests[$index];
            self::assertSame('POST', $request->method, 'request ' . $index);
            self::assertSame($url, $request->url, 'request ' . $index);
            self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null, 'request ' . $index);
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null, 'request ' . $index);
            $decoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($payload, $decoded, 'request ' . $index);
        }
        self::assertSame(
            '{"provider":"jira","title":"Export reports","request_id":"jira-1","confirm":true,'
            . '"jira_revision":"jira-r1","fields":{"priority":"3","customfield_1":2.5}}',
            $requests[4]->body,
        );
        self::assertSame(
            '{"provider":"jira","title":"Export reports","request_id":"jira-2","confirm":true,'
            . '"jira_revision":"jira-stale","fields":{}}',
            $requests[7]->body,
        );
    }

    public function testIdeaIssuesExposesStableResourceWithoutLeakingCredentials(): void
    {
        $client = new TestClient();

        self::assertInstanceOf(IdeaIssues::class, $client->ideaIssues);
        self::assertSame($client->ideaIssues, $client->ideaIssues);
        self::assertStringNotContainsString('tok', (string) $client->ideaIssues);
        self::assertStringNotContainsString('tok', var_export($client->ideaIssues, true));
        self::assertStringNotContainsString('tok', print_r($client->ideaIssues, true));
        self::assertSame(0, $client->http->requestCount());
    }

    public function testIdeaIssuesRejectInvalidIdsAndNonMapAttributesBeforeIo(): void
    {
        $client = new TestClient();

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $message = in_array($invalid, [null, '', ' '], true) ? 'idea_id is required' : 'idea_id is invalid';
            $this->assertInvalidArgument(fn () => $client->ideaIssues->list($invalid), $message);
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->search($invalid, provider: 'app-27', query: 'Export'),
                $message,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->create($invalid, identifier: 'ENG-7'),
                $message,
            );
        }
        $this->assertTypeError(
            fn () => $client->ideaIssues->create(true, identifier: 'ENG-7'),
            'idea_id must be a string or integer',
        );
        foreach ([
            fn () => $client->ideaIssues->search(42, 'bad'),
            fn () => $client->ideaIssues->create(42, 'bad'),
        ] as $call) {
            $this->assertTypeError($call, 'attributes must be an associative array');
        }
        foreach ([
            fn () => $client->ideaIssues->search(42, ['not', 'a', 'map']),
            fn () => $client->ideaIssues->create(42, ['not', 'a', 'map']),
        ] as $call) {
            $this->assertInvalidArgument($call, 'attributes must be an associative array');
        }

        self::assertSame(0, $client->http->requestCount());
    }

    public function testIdeaIssuesPercentEncodeTheIdeaIdPathSegmentOnce(): void
    {
        $client = new TestClient();
        $client->http->json(200, ['issues' => []]);
        $client->http->json(200, ['issues' => []]);
        $client->http->json(200, ['issues' => []]);

        self::assertSame(['issues' => []], $client->ideaIssues->list('a/b'));
        self::assertSame(
            ['issues' => []],
            $client->ideaIssues->search('a/b', provider: 'app-27', query: 'Export'),
        );
        self::assertSame(['issues' => []], $client->ideaIssues->create('a/b', identifier: 'ENG-7'));

        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        self::assertSame('GET', $requests[0]->method);
        self::assertSame('https://api.getgist.com/ideas/a%2Fb/issues', $requests[0]->url);
        self::assertSame(
            'POST',
            $requests[1]->method,
        );
        self::assertSame('https://api.getgist.com/ideas/a%2Fb/issues/search', $requests[1]->url);
        self::assertSame('{"provider":"app-27","query":"Export"}', $requests[1]->body);
        self::assertSame('POST', $requests[2]->method);
        self::assertSame('https://api.getgist.com/ideas/a%2Fb/issues', $requests[2]->url);
        self::assertSame('{"identifier":"ENG-7"}', $requests[2]->body);
    }

    public function testIdeaIssuesMapScopeReadOnlyHiddenValidationAndProviderErrors(): void
    {
        $client = new TestClient();
        $readonly = new TestClient('sk-gist-read-only');
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $readOnlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $notFound = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find IdeaIssue",
            ]],
        ];
        $unavailable = [
            'errors' => [[
                'code' => 'service_unavailable',
                'message' => 'The issue provider is temporarily unavailable',
            ]],
        ];
        $confirmFalsePayload = [
            'provider' => 'jira',
            'identifier' => 'ENG-7',
            'jira_revision' => 'jira-r1',
            'confirm' => false,
        ];
        $nestedFields = ['team' => [1]];
        $nestedFieldsOriginal = $nestedFields;
        $nestedPayload = [
            'provider' => 'jira',
            'title' => 'Export',
            'request_id' => 'jira-1',
            'confirm' => true,
            'jira_revision' => 'jira-r1',
            'fields' => $nestedFields,
        ];
        $preserved = ['issues' => [], 'errors' => ['partial note'], 'extra' => 'kept'];

        $readonly->http->json(403, $readOnlyError);
        $client->http->json(403, $forbidden);
        $client->http->json(403, $forbidden);
        $client->http->json(404, $notFound);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);
        $client->http->json(401, [
            'errors' => [[
                'code' => 'authentication_failed',
                'message' => 'Access token is missing in the request',
            ]],
        ]);
        $client->http->json(503, $unavailable);
        $client->http->json(200, ['errors' => ['Something went wrong. Please try again later.']]);
        $client->http->json(200, $preserved);

        try {
            $readonly->ideaIssues->create(42, identifier: 'ENG-7');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $client->ideaIssues->create(43, identifier: 'ENG-7');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->ideaIssues->search(44, provider: 'app-27', query: 'Export');
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $client->ideaIssues->list(45);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find IdeaIssue", $error->getMessage());
            self::assertSame($notFound['errors'], $error->errors);
        }
        try {
            $client->ideaIssues->search(46, provider: 'linear', query: 'Export');
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->ideaIssues->create(47, $confirmFalsePayload);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        try {
            $client->ideaIssues->create(48, $nestedPayload);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        self::assertSame($nestedFieldsOriginal, $nestedFields);
        try {
            $client->ideaIssues->list(49);
            self::fail('Expected AuthenticationError');
        } catch (AuthenticationError $error) {
            self::assertSame(401, $error->status);
            self::assertSame('authentication_failed', $error->apiCode);
            self::assertSame('Access token is missing in the request', $error->getMessage());
        }
        try {
            $client->ideaIssues->create(50, identifier: 'ENG-7');
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('service_unavailable', $error->apiCode);
            self::assertSame('The issue provider is temporarily unavailable', $error->getMessage());
        }
        try {
            $client->ideaIssues->list(51);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }
        self::assertSame($preserved, $client->ideaIssues->list(52));

        self::assertSame([], $client->pauses);
        $readonlyRequests = $readonly->http->requests();
        self::assertCount(1, $readonlyRequests);
        $this->assertRequest(
            $readonlyRequests[0],
            'POST',
            'https://api.getgist.com/ideas/42/issues',
            '{"identifier":"ENG-7"}',
            'Bearer sk-gist-read-only',
        );

        $requests = $client->http->requests();
        self::assertCount(10, $requests);
        $expected = [
            ['POST', 'https://api.getgist.com/ideas/43/issues', '{"identifier":"ENG-7"}'],
            ['POST', 'https://api.getgist.com/ideas/44/issues/search', '{"provider":"app-27","query":"Export"}'],
            ['GET', 'https://api.getgist.com/ideas/45/issues', null],
            ['POST', 'https://api.getgist.com/ideas/46/issues/search', '{"provider":"linear","query":"Export"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/47/issues',
                '{"provider":"jira","identifier":"ENG-7","jira_revision":"jira-r1","confirm":false}',
            ],
            [
                'POST',
                'https://api.getgist.com/ideas/48/issues',
                '{"provider":"jira","title":"Export","request_id":"jira-1","confirm":true,'
                . '"jira_revision":"jira-r1","fields":{"team":[1]}}',
            ],
            ['GET', 'https://api.getgist.com/ideas/49/issues', null],
            ['POST', 'https://api.getgist.com/ideas/50/issues', '{"identifier":"ENG-7"}'],
            ['GET', 'https://api.getgist.com/ideas/51/issues', null],
            ['GET', 'https://api.getgist.com/ideas/52/issues', null],
        ];
        foreach ($expected as $index => [$method, $url, $body]) {
            $this->assertRequest($requests[$index], $method, $url, $body, 'Bearer tok');
        }
    }

    public function testIdeaIssuesRetryGetAnd429WritesButNeverReplayEitherPostAfterUncertainDelivery(): void
    {
        $client = new TestClient(maxRetries: 2);
        $linearIssue = $this->linearIssue();
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $search503 = ['provider' => 'app-27', 'query' => 'lost'];
        $searchTimeout = ['provider' => 'app-27', 'query' => 'timed-out'];
        $search429 = ['provider' => 'app-27', 'query' => 'rate-limited'];
        $create503 = ['identifier' => 'ENG-7'];
        $createTimeout = ['identifier' => 'ENG-8'];
        $create429 = ['identifier' => 'ENG-9'];
        $searchCause = new RuntimeException('search read timed out');
        $createCause = new RuntimeException('create read timed out');

        $client->http->json(503, $unavailable);
        $client->http->json(200, ['issues' => []]);
        $client->http->json(503, $unavailable);
        $client->http->fail(TransportFailure::readTimeout($searchCause));
        $client->http->json(503, $unavailable);
        $client->http->fail(TransportFailure::readTimeout($createCause));
        $client->http->json(429, ['message' => 'Too many requests']);
        $client->http->json(200, ['issues' => [$linearIssue]]);
        $client->http->json(429, ['message' => 'Too many requests']);
        $client->http->json(200, ['issues' => [$linearIssue]]);

        self::assertSame(['issues' => []], $client->ideaIssues->list(42));

        try {
            $client->ideaIssues->search(42, $search503);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $client->ideaIssues->search(42, $searchTimeout);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($searchCause, $error->cause);
        }
        try {
            $client->ideaIssues->create(42, $create503);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $client->ideaIssues->create(42, $createTimeout);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($createCause, $error->cause);
        }
        self::assertSame(['issues' => [$linearIssue]], $client->ideaIssues->create(42, $create429));
        self::assertSame(['issues' => [$linearIssue]], $client->ideaIssues->search(42, $search429));

        self::assertSame([0.5, 1.0, 1.0], $client->pauses);
        $requests = $client->http->requests();
        self::assertCount(10, $requests);
        $expected = [
            ['GET', 'https://api.getgist.com/ideas/42/issues', null],
            ['GET', 'https://api.getgist.com/ideas/42/issues', null],
            ['POST', 'https://api.getgist.com/ideas/42/issues/search', '{"provider":"app-27","query":"lost"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/42/issues/search',
                '{"provider":"app-27","query":"timed-out"}',
            ],
            ['POST', 'https://api.getgist.com/ideas/42/issues', '{"identifier":"ENG-7"}'],
            ['POST', 'https://api.getgist.com/ideas/42/issues', '{"identifier":"ENG-8"}'],
            ['POST', 'https://api.getgist.com/ideas/42/issues', '{"identifier":"ENG-9"}'],
            ['POST', 'https://api.getgist.com/ideas/42/issues', '{"identifier":"ENG-9"}'],
            [
                'POST',
                'https://api.getgist.com/ideas/42/issues/search',
                '{"provider":"app-27","query":"rate-limited"}',
            ],
            [
                'POST',
                'https://api.getgist.com/ideas/42/issues/search',
                '{"provider":"app-27","query":"rate-limited"}',
            ],
        ];
        foreach ($expected as $index => [$method, $url, $body]) {
            $this->assertRequest($requests[$index], $method, $url, $body, 'Bearer tok');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function linearIssue(): array
    {
        return [
            'id' => 7,
            'provider' => 'linear',
            'identifier' => 'ENG-7',
            'title' => 'Export reports',
            'url' => 'https://linear.app/acme/issue/ENG-7',
            'state' => 'In Progress',
            'state_type' => 'started',
            'sync' => false,
            'updated_at' => '2026-12-01T09:00:00.000Z',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function externalIssue(): array
    {
        return array_merge($this->linearIssue(), [
            'id' => 8,
            'provider' => 'app-27',
            'external_id' => 'ext-7',
            'url' => 'https://issues.example/E-7',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function githubIssue(): array
    {
        return array_merge($this->linearIssue(), [
            'id' => 9,
            'provider' => 'github',
            'identifier' => 'acme/widgets#8',
            'url' => 'https://github.com/acme/widgets/issues/8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function jiraIssue(): array
    {
        return array_merge($this->linearIssue(), [
            'id' => 10,
            'provider' => 'jira',
            'url' => 'https://acme.atlassian.net/browse/ENG-7',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function providerSummary(): array
    {
        return [
            'provider' => 'app-27',
            'name' => 'Acme Issues',
            'revision' => 'r1',
            'states' => ['open', 'started'],
            'enabled' => true,
            'mapping' => [],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function githubDestination(): array
    {
        return [
            'repository' => 'acme/widgets',
            'repository_id' => '33',
            'visibility' => 'private',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jiraDestination(): array
    {
        return [
            'site_id' => 'site-1',
            'project_id' => '100',
            'project_name' => 'ENG',
            'issue_type_id' => '10001',
            'issue_type_name' => 'Task',
            'create_enabled' => true,
            'required_fields' => [],
            'revision' => 'jira-r1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function updatedList(): array
    {
        return [
            'issues' => [
                $this->linearIssue(),
                $this->externalIssue(),
                $this->githubIssue(),
                $this->jiraIssue(),
            ],
            'providers' => [$this->providerSummary()],
            'github_destination' => $this->githubDestination(),
            'jira_destination' => $this->jiraDestination(),
            'extra' => 'kept',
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
        $this->assertRequest($request, $method, $url, $body, $authorization);

        return $request;
    }

    private function assertRequest(
        HttpRequest $request,
        string $method,
        string $url,
        ?string $body,
        string $authorization,
    ): void {
        self::assertSame($method, $request->method);
        self::assertSame($url, $request->url);
        self::assertSame($body, $request->body);
        self::assertSame($authorization, $request->headers['Authorization'] ?? null);
        if ($body === null) {
            self::assertArrayNotHasKey('Content-Type', $request->headers);
        } else {
            self::assertSame('application/json', $request->headers['Content-Type'] ?? null);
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
