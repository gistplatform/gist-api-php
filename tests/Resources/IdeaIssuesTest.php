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

    public function testRES_381_idea_issues_update_patches_sync_false_with_explicit_confirmation_and_returns_the_whole_updated_list_result(): void
    {
        $client = new TestClient();
        $body = $this->updatedList();
        $client->http->json(200, $body);

        $result = $client->ideaIssues->update(42, 7, sync: false, confirm: true);

        self::assertSame($body, $result);
        self::assertSame([$this->providerSummary()], $result['providers']);
        self::assertSame($this->githubDestination(), $result['github_destination']);
        self::assertSame($this->jiraDestination(), $result['jira_destination']);
        self::assertSame('kept', $result['extra']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"sync":false,"confirm":true}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_382_idea_issues_update_maps_missing_permission_and_read_only_refusals_without_retrying(): void
    {
        $readonly = new TestClient('sk-gist-read-only');
        $client = new TestClient();
        $readOnlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $readonly->http->json(403, $readOnlyError);
        $client->http->json(403, $forbidden);

        try {
            $readonly->ideaIssues->update(42, 7, sync: true, confirm: true);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
            self::assertSame($readOnlyError['errors'], $error->errors);
        }
        try {
            $client->ideaIssues->update(43, 7, sync: true, confirm: true);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
            self::assertSame($forbidden['errors'], $error->errors);
        }

        self::assertSame([], $readonly->pauses);
        self::assertSame([], $client->pauses);
        $readonlyRequest = $this->assertSingleRequest(
            $readonly,
            'PATCH',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"sync":true,"confirm":true}',
            'Bearer sk-gist-read-only',
        );
        self::assertSame('Bearer sk-gist-read-only', $readonlyRequest->headers['Authorization'] ?? null);
        $request = $this->assertSingleRequest(
            $client,
            'PATCH',
            'https://api.getgist.com/ideas/43/issues/7',
            '{"sync":true,"confirm":true}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
    }

    public function testRES_383_idea_issues_refresh_posts_no_attributes_and_returns_the_whole_updated_list_result(): void
    {
        $client = new TestClient();
        $body = $this->updatedList();
        $client->http->json(200, $body);

        $result = $client->ideaIssues->refresh(42, 7);

        self::assertSame($body, $result);
        self::assertSame([$this->providerSummary()], $result['providers']);
        self::assertSame($this->githubDestination(), $result['github_destination']);
        self::assertSame($this->jiraDestination(), $result['jira_destination']);
        self::assertSame('kept', $result['extra']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/refresh',
            null,
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertArrayNotHasKey('Content-Type', $request->headers);
        self::assertArrayNotHasKey('Content-Length', $request->headers);
    }

    public function testRES_384_idea_issues_refresh_makes_one_post_and_surfaces_provider_503_without_retry(): void
    {
        $client = new TestClient(maxRetries: 2);
        $unavailable = [
            'errors' => [[
                'code' => 'service_unavailable',
                'message' => 'The issue provider is temporarily unavailable',
            ]],
        ];
        $client->http->json(503, $unavailable);

        try {
            $client->ideaIssues->refresh(42, 8);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('service_unavailable', $error->apiCode);
            self::assertSame('The issue provider is temporarily unavailable', $error->getMessage());
            self::assertSame($unavailable['errors'], $error->errors);
        }

        self::assertSame([], $client->pauses);
        $request = $this->assertSingleRequest(
            $client,
            'POST',
            'https://api.getgist.com/ideas/42/issues/8/refresh',
            null,
        );
        self::assertArrayNotHasKey('Content-Type', $request->headers);
    }

    public function testRES_385_idea_issues_status_event_posts_the_caller_event_and_returns_the_whole_accepted_body(): void
    {
        $provider = new TestClient('oauth-provider-27');
        $body = ['accepted' => true, 'detail' => 'kept'];
        $provider->http->json(200, $body);

        $result = $provider->ideaIssues->statusEvent(
            42,
            7,
            delivery_id: '123e4567-e89b-12d3-a456-426614174000',
            timestamp: 1_800_000_000,
            external_id: 'ext-7',
            state_type: 'completed',
        );

        self::assertSame($body, $result);
        self::assertTrue($result['accepted']);
        self::assertSame('kept', $result['detail']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $provider,
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/status',
            '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}',
            'Bearer oauth-provider-27',
        );
        self::assertSame('Bearer oauth-provider-27', $request->headers['Authorization'] ?? null);
    }

    public function testRES_386_idea_issues_status_event_preserves_fixed_delivery_input_for_duplicates_and_separates_workspace_other_oauth_and_matching_grants(): void
    {
        $provider = new TestClient('oauth-provider-27');
        $workspace = new TestClient();
        $other = new TestClient('oauth-other-app');
        $attrs = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $original = $attrs;
        $body = '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}';
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $provider->http->json(200, ['accepted' => true]);
        $provider->http->json(200, ['accepted' => true]);
        $workspace->http->json(403, $forbidden);
        $other->http->json(403, $forbidden);

        self::assertSame(['accepted' => true], $provider->ideaIssues->statusEvent(42, 7, $attrs));
        self::assertSame(['accepted' => true], $provider->ideaIssues->statusEvent(42, 7, $attrs));
        foreach ([[$workspace, 43], [$other, 44]] as [$client, $ideaId]) {
            try {
                $client->ideaIssues->statusEvent($ideaId, 7, $attrs);
                self::fail('Expected PermissionError');
            } catch (PermissionError $error) {
                self::assertSame(403, $error->status);
                self::assertSame('action_forbidden', $error->apiCode);
                self::assertSame('Feedback access denied', $error->getMessage());
                self::assertSame($forbidden['errors'], $error->errors);
            }
        }

        self::assertSame($original, $attrs);
        self::assertSame(2, $provider->http->requestCount());
        foreach ($provider->http->requests() as $request) {
            $this->assertRequest(
                $request,
                'POST',
                'https://api.getgist.com/ideas/42/issues/7/status',
                $body,
                'Bearer oauth-provider-27',
            );
        }
        $workspaceRequest = $this->assertSingleRequest(
            $workspace,
            'POST',
            'https://api.getgist.com/ideas/43/issues/7/status',
            $body,
            'Bearer tok',
        );
        self::assertSame('Bearer tok', $workspaceRequest->headers['Authorization'] ?? null);
        $otherRequest = $this->assertSingleRequest(
            $other,
            'POST',
            'https://api.getgist.com/ideas/44/issues/7/status',
            $body,
            'Bearer oauth-other-app',
        );
        self::assertSame('Bearer oauth-other-app', $otherRequest->headers['Authorization'] ?? null);
        self::assertSame([], $provider->pauses);
        self::assertSame([], $workspace->pauses);
        self::assertSame([], $other->pauses);
    }

    public function testRES_387_idea_issues_unlink_sends_confirm_in_the_delete_json_body_and_returns_the_whole_updated_list_result(): void
    {
        $client = new TestClient();
        $body = $this->updatedList();
        $client->http->json(200, $body);

        $result = $client->ideaIssues->unlink(42, 7, confirm: true);

        self::assertSame($body, $result);
        self::assertSame([$this->providerSummary()], $result['providers']);
        self::assertSame($this->githubDestination(), $result['github_destination']);
        self::assertSame($this->jiraDestination(), $result['jira_destination']);
        self::assertSame('kept', $result['extra']);
        self::assertNotInstanceOf(Page::class, $result);
        self::assertArrayNotHasKey('next_page', $result);
        $request = $this->assertSingleRequest(
            $client,
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"confirm":true}',
        );
        self::assertSame('Bearer tok', $request->headers['Authorization'] ?? null);
        self::assertStringNotContainsString('?', $request->url);
    }

    public function testRES_388_idea_issues_unlink_keeps_confirmation_in_the_delete_body_and_surfaces_server_validation_without_local_inference(): void
    {
        $client = new TestClient();
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $attrs = ['confirm' => false];
        $original = $attrs;
        $client->http->json(422, $invalid);
        $client->http->json(422, $invalid);

        foreach ([
            fn () => $client->ideaIssues->unlink(42, 8, $attrs),
            fn () => $client->ideaIssues->unlink(42, 9),
        ] as $call) {
            try {
                $call();
                self::fail('Expected UnprocessableEntityError');
            } catch (UnprocessableEntityError $error) {
                self::assertSame(422, $error->status);
                self::assertSame('invalid_record', $error->apiCode);
                self::assertSame('Invalid Feedback parameters', $error->getMessage());
                self::assertSame($invalid['errors'], $error->errors);
            }
        }

        self::assertSame($original, $attrs);
        $requests = $client->http->requests();
        self::assertCount(2, $requests);
        $this->assertRequest(
            $requests[0],
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/8',
            '{"confirm":false}',
            'Bearer tok',
        );
        $this->assertRequest(
            $requests[1],
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/9',
            '{}',
            'Bearer tok',
        );
        foreach ($requests as $request) {
            self::assertStringNotContainsString('?', $request->url);
        }
        self::assertSame([], $client->pauses);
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
        $event = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];

        foreach ([null, '', ' ', '.', '..'] as $invalid) {
            $required = in_array($invalid, [null, '', ' '], true);
            $ideaMessage = $required ? 'idea_id is required' : 'idea_id is invalid';
            $issueMessage = $required ? 'issue_id is required' : 'issue_id is invalid';
            $this->assertInvalidArgument(fn () => $client->ideaIssues->list($invalid), $ideaMessage);
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->search($invalid, provider: 'app-27', query: 'Export'),
                $ideaMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->create($invalid, identifier: 'ENG-7'),
                $ideaMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->update($invalid, 7, sync: false, confirm: true),
                $ideaMessage,
            );
            $this->assertInvalidArgument(fn () => $client->ideaIssues->refresh($invalid, 7), $ideaMessage);
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->statusEvent($invalid, 7, $event),
                $ideaMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->unlink($invalid, 7, confirm: true),
                $ideaMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->update(42, $invalid, sync: false, confirm: true),
                $issueMessage,
            );
            $this->assertInvalidArgument(fn () => $client->ideaIssues->refresh(42, $invalid), $issueMessage);
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->statusEvent(42, $invalid, $event),
                $issueMessage,
            );
            $this->assertInvalidArgument(
                fn () => $client->ideaIssues->unlink(42, $invalid, confirm: true),
                $issueMessage,
            );
        }
        $this->assertInvalidArgument(
            fn () => $client->ideaIssues->update('.', '.', sync: false, confirm: true),
            'idea_id is invalid',
        );
        $this->assertTypeError(
            fn () => $client->ideaIssues->create(true, identifier: 'ENG-7'),
            'idea_id must be a string or integer',
        );
        $this->assertTypeError(
            fn () => $client->ideaIssues->update(42, true, sync: false, confirm: true),
            'issue_id must be a string or integer',
        );
        foreach ([
            fn () => $client->ideaIssues->search(42, 'bad'),
            fn () => $client->ideaIssues->create(42, 'bad'),
            fn () => $client->ideaIssues->update(42, 7, 'bad'),
            fn () => $client->ideaIssues->statusEvent(42, 7, 'bad'),
            fn () => $client->ideaIssues->unlink(42, 7, 'bad'),
        ] as $call) {
            $this->assertTypeError($call, 'attributes must be an associative array');
        }
        foreach ([
            fn () => $client->ideaIssues->search(42, ['not', 'a', 'map']),
            fn () => $client->ideaIssues->create(42, ['not', 'a', 'map']),
            fn () => $client->ideaIssues->update(42, 7, ['not', 'a', 'map']),
            fn () => $client->ideaIssues->statusEvent(42, 7, ['not', 'a', 'map']),
            fn () => $client->ideaIssues->unlink(42, 7, ['not', 'a', 'map']),
        ] as $call) {
            $this->assertInvalidArgument($call, 'attributes must be an associative array');
        }
        try {
            $client->ideaIssues->refresh(42, 7, confirm: true);
            self::fail('Expected Error');
        } catch (\Error $error) {
            self::assertStringContainsString('Unknown named parameter', $error->getMessage());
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
                'message' => "Couldn't find Idea_issue",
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
            self::assertSame("Couldn't find Idea_issue", $error->getMessage());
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

    public function testIdeaIssuesPercentEncodeBothIdsOnceForEveryMutation(): void
    {
        $client = new TestClient();
        $idea = 'proj/42 +@';
        $issue = '7.8/x';
        $base = 'https://api.getgist.com/ideas/proj%2F42%20%2B%40/issues/7%2E8%2Fx';
        $event = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $eventJson = '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}';
        $client->http->json(200, ['issues' => []]);
        $client->http->json(200, ['issues' => []]);
        $client->http->json(200, ['accepted' => true]);
        $client->http->json(200, ['issues' => []]);

        self::assertSame(
            ['issues' => []],
            $client->ideaIssues->update($idea, $issue, sync: false, confirm: true),
        );
        self::assertSame(['issues' => []], $client->ideaIssues->refresh($idea, $issue));
        self::assertSame(['accepted' => true], $client->ideaIssues->statusEvent($idea, $issue, $event));
        self::assertSame(['issues' => []], $client->ideaIssues->unlink($idea, $issue, confirm: true));

        self::assertSame(4, $client->http->requestCount());
        $requests = $client->http->requests();
        $this->assertRequest($requests[0], 'PATCH', $base, '{"sync":false,"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[1], 'POST', $base . '/refresh', null, 'Bearer tok');
        $this->assertRequest($requests[2], 'POST', $base . '/status', $eventJson, 'Bearer tok');
        $this->assertRequest($requests[3], 'DELETE', $base, '{"confirm":true}', 'Bearer tok');
    }

    public function testIdeaIssuesMergeAttributesWithKeywordOverridesWithoutMutatingCallerMaps(): void
    {
        $client = new TestClient();
        $updateAttrs = ['sync' => true, 'confirm' => false];
        $eventAttrs = [
            'delivery_id' => 'old-id',
            'timestamp' => 1,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $unlinkAttrs = ['confirm' => false];
        $updateOriginal = $updateAttrs;
        $eventOriginal = $eventAttrs;
        $unlinkOriginal = $unlinkAttrs;
        $client->http->json(200, ['issues' => []]);
        $client->http->json(200, ['accepted' => true]);
        $client->http->json(200, ['issues' => []]);

        self::assertSame(
            ['issues' => []],
            $client->ideaIssues->update(42, 7, $updateAttrs, sync: false, confirm: true),
        );
        self::assertSame(
            ['accepted' => true],
            $client->ideaIssues->statusEvent(
                42,
                7,
                $eventAttrs,
                delivery_id: '123e4567-e89b-12d3-a456-426614174000',
                timestamp: 1_800_000_000,
            ),
        );
        self::assertSame(['issues' => []], $client->ideaIssues->unlink(42, 8, $unlinkAttrs, confirm: true));

        self::assertSame($updateOriginal, $updateAttrs);
        self::assertSame($eventOriginal, $eventAttrs);
        self::assertSame($unlinkOriginal, $unlinkAttrs);
        self::assertSame(3, $client->http->requestCount());
        $requests = $client->http->requests();
        $this->assertRequest(
            $requests[0],
            'PATCH',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"sync":false,"confirm":true}',
            'Bearer tok',
        );
        $this->assertRequest(
            $requests[1],
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/status',
            '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}',
            'Bearer tok',
        );
        $this->assertRequest(
            $requests[2],
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/8',
            '{"confirm":true}',
            'Bearer tok',
        );
    }

    public function testIdeaIssuesMapReadOnlyPermissionValidationNotFoundConflictAndHttp200ErrorsForSyncOperations(): void
    {
        $readonly = new TestClient('sk-gist-read-only');
        $provider = new TestClient('oauth-provider-27');
        $oauthWrite = new TestClient('oauth-write-ideas');
        $retrying = new TestClient(maxRetries: 2);
        $workspace = new TestClient();
        $readonlyError = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'This API key is read only']],
        ];
        $forbidden = [
            'errors' => [['code' => 'action_forbidden', 'message' => 'Feedback access denied']],
        ];
        $invalid = [
            'errors' => [['code' => 'invalid_record', 'message' => 'Invalid Feedback parameters']],
        ];
        $conflict = [
            'errors' => [[
                'code' => 'not_valid',
                'field' => 'issue',
                'value' => null,
                'message' => 'Check the linked issues and request ID',
            ]],
        ];
        $notFound = [
            'errors' => [[
                'code' => 'not_found',
                'field' => null,
                'value' => null,
                'message' => "Couldn't find Idea_issue",
            ]],
        ];
        $sharedErrors = ['errors' => ['Something went wrong. Please try again later.']];
        $validEvent = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $validEventJson = '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}';
        $invalidUpdateAttrs = ['sync' => 'no', 'confirm' => false];
        $invalidUpdateOriginal = $invalidUpdateAttrs;
        $invalidEventAttrs = [
            'delivery_id' => 'not-a-uuid',
            'timestamp' => 'now',
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $invalidEventOriginal = $invalidEventAttrs;

        $readonly->http->json(403, $readonlyError);
        $readonly->http->json(403, $readonlyError);
        $oauthWrite->http->json(403, $forbidden);
        $workspace->http->json(422, $invalid);
        $workspace->http->json(404, $notFound);
        $workspace->http->json(200, $sharedErrors);
        $provider->http->json(422, $invalid);
        $provider->http->json(200, $sharedErrors);
        $retrying->http->json(409, $conflict);

        try {
            $readonly->ideaIssues->refresh(42, 7);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $readonly->ideaIssues->unlink(42, 7, confirm: true);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('This API key is read only', $error->getMessage());
        }
        try {
            $oauthWrite->ideaIssues->refresh(43, 7);
            self::fail('Expected PermissionError');
        } catch (PermissionError $error) {
            self::assertSame(403, $error->status);
            self::assertSame('action_forbidden', $error->apiCode);
            self::assertSame('Feedback access denied', $error->getMessage());
        }
        try {
            $workspace->ideaIssues->update(44, 7, $invalidUpdateAttrs);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        self::assertSame($invalidUpdateOriginal, $invalidUpdateAttrs);
        try {
            $provider->ideaIssues->statusEvent(45, 7, $invalidEventAttrs);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(422, $error->status);
            self::assertSame('invalid_record', $error->apiCode);
            self::assertSame('Invalid Feedback parameters', $error->getMessage());
        }
        self::assertSame($invalidEventOriginal, $invalidEventAttrs);
        try {
            $retrying->ideaIssues->refresh(46, 7);
            self::fail('Expected ApiError');
        } catch (ApiError $error) {
            self::assertSame(ApiError::class, $error::class);
            self::assertSame(409, $error->status);
            self::assertSame('not_valid', $error->apiCode);
            self::assertSame('Check the linked issues and request ID', $error->getMessage());
            self::assertSame($conflict['errors'], $error->errors);
        }
        try {
            $workspace->ideaIssues->refresh(47, 7);
            self::fail('Expected NotFoundError');
        } catch (NotFoundError $error) {
            self::assertSame(404, $error->status);
            self::assertSame('not_found', $error->apiCode);
            self::assertSame("Couldn't find Idea_issue", $error->getMessage());
            self::assertSame($notFound['errors'], $error->errors);
        }
        try {
            $workspace->ideaIssues->update(48, 7, sync: false, confirm: true);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }
        try {
            $provider->ideaIssues->statusEvent(49, 7, $validEvent);
            self::fail('Expected UnprocessableEntityError');
        } catch (UnprocessableEntityError $error) {
            self::assertSame(200, $error->status);
            self::assertSame('Something went wrong. Please try again later.', $error->getMessage());
        }

        self::assertSame([], $retrying->pauses);
        $readonlyRequests = $readonly->http->requests();
        self::assertCount(2, $readonlyRequests);
        $this->assertRequest(
            $readonlyRequests[0],
            'POST',
            'https://api.getgist.com/ideas/42/issues/7/refresh',
            null,
            'Bearer sk-gist-read-only',
        );
        $this->assertRequest(
            $readonlyRequests[1],
            'DELETE',
            'https://api.getgist.com/ideas/42/issues/7',
            '{"confirm":true}',
            'Bearer sk-gist-read-only',
        );
        $oauthRequests = $oauthWrite->http->requests();
        self::assertCount(1, $oauthRequests);
        $this->assertRequest(
            $oauthRequests[0],
            'POST',
            'https://api.getgist.com/ideas/43/issues/7/refresh',
            null,
            'Bearer oauth-write-ideas',
        );
        $workspaceRequests = $workspace->http->requests();
        self::assertCount(3, $workspaceRequests);
        $this->assertRequest(
            $workspaceRequests[0],
            'PATCH',
            'https://api.getgist.com/ideas/44/issues/7',
            '{"sync":"no","confirm":false}',
            'Bearer tok',
        );
        $this->assertRequest(
            $workspaceRequests[1],
            'POST',
            'https://api.getgist.com/ideas/47/issues/7/refresh',
            null,
            'Bearer tok',
        );
        $this->assertRequest(
            $workspaceRequests[2],
            'PATCH',
            'https://api.getgist.com/ideas/48/issues/7',
            '{"sync":false,"confirm":true}',
            'Bearer tok',
        );
        $providerRequests = $provider->http->requests();
        self::assertCount(2, $providerRequests);
        $this->assertRequest(
            $providerRequests[0],
            'POST',
            'https://api.getgist.com/ideas/45/issues/7/status',
            '{"delivery_id":"not-a-uuid","timestamp":"now","external_id":"ext-7","state_type":"completed"}',
            'Bearer oauth-provider-27',
        );
        $this->assertRequest(
            $providerRequests[1],
            'POST',
            'https://api.getgist.com/ideas/49/issues/7/status',
            $validEventJson,
            'Bearer oauth-provider-27',
        );
        $retryingRequests = $retrying->http->requests();
        self::assertCount(1, $retryingRequests);
        $this->assertRequest(
            $retryingRequests[0],
            'POST',
            'https://api.getgist.com/ideas/46/issues/7/refresh',
            null,
            'Bearer tok',
        );
    }

    public function testIdeaIssuesRetry429SyncWritesWithIdenticalBodiesAndNeverReplayUncertainWrites(): void
    {
        $retrying = new TestClient(maxRetries: 2);
        $provider = new TestClient('oauth-provider-27', maxRetries: 2);
        $eventAttrs = [
            'delivery_id' => '123e4567-e89b-12d3-a456-426614174000',
            'timestamp' => 1_800_000_000,
            'external_id' => 'ext-7',
            'state_type' => 'completed',
        ];
        $eventOriginal = $eventAttrs;
        $eventJson = '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-7","state_type":"completed"}';
        $event9Json = '{"delivery_id":"123e4567-e89b-12d3-a456-426614174000","timestamp":1800000000,'
            . '"external_id":"ext-9","state_type":"completed"}';
        $rateLimit = ['message' => 'Too many requests'];
        $unavailable = ['status' => 'error', 'errors' => 'Unavailable'];
        $updated = $this->updatedList();
        $refreshCause = new RuntimeException('refresh read timed out');
        $unlinkCause = new RuntimeException('unlink read timed out');

        $retrying->http->json(429, $rateLimit);
        $retrying->http->json(200, $updated);
        $retrying->http->json(429, $rateLimit);
        $retrying->http->json(200, $updated);
        $retrying->http->json(429, $rateLimit);
        $retrying->http->json(200, $updated);
        $retrying->http->json(503, $unavailable);
        $retrying->http->fail(TransportFailure::readTimeout($refreshCause));
        $retrying->http->fail(TransportFailure::readTimeout($unlinkCause));
        $provider->http->json(429, $rateLimit);
        $provider->http->json(200, ['accepted' => true]);
        $provider->http->json(503, $unavailable);

        self::assertSame($updated, $retrying->ideaIssues->update(42, 7, sync: false, confirm: true));
        self::assertSame($updated, $retrying->ideaIssues->refresh(42, 7));
        self::assertSame(['accepted' => true], $provider->ideaIssues->statusEvent(42, 7, $eventAttrs));
        self::assertSame($updated, $retrying->ideaIssues->unlink(42, 8, confirm: true));
        try {
            $retrying->ideaIssues->update(42, 9, sync: true, confirm: true);
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $retrying->ideaIssues->refresh(42, 9);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($refreshCause, $error->cause);
        }
        try {
            $provider->ideaIssues->statusEvent(42, 9, array_merge($eventAttrs, ['external_id' => 'ext-9']));
            self::fail('Expected ServerError');
        } catch (ServerError $error) {
            self::assertSame(503, $error->status);
            self::assertSame('Unavailable', $error->getMessage());
        }
        try {
            $retrying->ideaIssues->unlink(42, 10, confirm: true);
            self::fail('Expected ConnectionError');
        } catch (ConnectionError $error) {
            self::assertSame($unlinkCause, $error->cause);
        }

        self::assertSame($eventOriginal, $eventAttrs);
        self::assertSame([1.0, 1.0, 1.0], $retrying->pauses);
        self::assertSame([1.0], $provider->pauses);
        $requests = $retrying->http->requests();
        self::assertCount(9, $requests);
        $this->assertRequest($requests[0], 'PATCH', 'https://api.getgist.com/ideas/42/issues/7', '{"sync":false,"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[1], 'PATCH', 'https://api.getgist.com/ideas/42/issues/7', '{"sync":false,"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[2], 'POST', 'https://api.getgist.com/ideas/42/issues/7/refresh', null, 'Bearer tok');
        $this->assertRequest($requests[3], 'POST', 'https://api.getgist.com/ideas/42/issues/7/refresh', null, 'Bearer tok');
        $this->assertRequest($requests[4], 'DELETE', 'https://api.getgist.com/ideas/42/issues/8', '{"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[5], 'DELETE', 'https://api.getgist.com/ideas/42/issues/8', '{"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[6], 'PATCH', 'https://api.getgist.com/ideas/42/issues/9', '{"sync":true,"confirm":true}', 'Bearer tok');
        $this->assertRequest($requests[7], 'POST', 'https://api.getgist.com/ideas/42/issues/9/refresh', null, 'Bearer tok');
        $this->assertRequest($requests[8], 'DELETE', 'https://api.getgist.com/ideas/42/issues/10', '{"confirm":true}', 'Bearer tok');
        $providerRequests = $provider->http->requests();
        self::assertCount(3, $providerRequests);
        $this->assertRequest($providerRequests[0], 'POST', 'https://api.getgist.com/ideas/42/issues/7/status', $eventJson, 'Bearer oauth-provider-27');
        $this->assertRequest($providerRequests[1], 'POST', 'https://api.getgist.com/ideas/42/issues/7/status', $eventJson, 'Bearer oauth-provider-27');
        $this->assertRequest($providerRequests[2], 'POST', 'https://api.getgist.com/ideas/42/issues/9/status', $event9Json, 'Bearer oauth-provider-27');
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
