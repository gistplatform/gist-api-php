<?php

declare(strict_types=1);

namespace Gist\Api\Smoke;

use DateTimeImmutable;
use DateTimeZone;
use Gist\Api\ApiError;
use Gist\Api\AuthenticationError;
use Gist\Api\Client;
use Gist\Api\ConnectionError;
use Gist\Api\NotFoundError;
use Gist\Api\Page;
use Throwable;

final class SkipSignal extends \RuntimeException
{
}

final class StepFailure extends \RuntimeException
{
}

final class Smoke
{
    private const PNG_BASE64 =
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private Client $client;

    private string $runId;

    /** @var \Closure(int|float): void */
    private \Closure $sleep;

    /** @var \Closure(): Client */
    private \Closure $badClientFactory;

    /** @var \Closure(): Client */
    private \Closure $unreachableClientFactory;

    private int $failures = 0;

    private int $passed = 0;

    /** @var list<array{0: string, 1: string, 2: ?string}> */
    private array $events = [];

    /** @var list<array{0: string, 1: string}> */
    private array $skips = [];

    /** @var list<string> */
    private array $failedSteps = [];

    /** @var array<string, true> */
    private array $skippedSteps = [];

    private string $email;

    private int|string|null $teammateId = null;

    private ?string $teammateEmail = null;

    private bool $teammatesListOk = false;

    private bool $teammatesEmpty = false;

    private int|string|null $contactId = null;

    private int|string|null $conversationId = null;

    private int|string|null $messageId = null;

    private int|string|null $smokeTagId = null;

    private int|string|null $conversationTagId = null;

    private int|string|null $companyId = null;

    private int|string|null $pipelineId = null;

    private bool $campaignForUnsubscribeOk = false;

    private bool $campaignForUnsubscribeEmpty = false;

    public function __construct(
        Client $client,
        ?string $runId = null,
        ?callable $sleep = null,
        ?callable $badClientFactory = null,
        ?callable $unreachableClientFactory = null,
    ) {
        $this->client = $client;
        $this->runId = $runId === null || $runId === ''
            ? dechex(hrtime(true)) . bin2hex(random_bytes(4))
            : $runId;
        $this->sleep = $sleep !== null
            ? \Closure::fromCallable($sleep)
            : static function (int|float $seconds): void {
                if ($seconds > 0) {
                    sleep((int) $seconds);
                }
            };
        $this->badClientFactory = $badClientFactory !== null
            ? \Closure::fromCallable($badClientFactory)
            : static fn (): Client => new Client('bad', Guard::BASE_URL);
        $this->unreachableClientFactory = $unreachableClientFactory !== null
            ? \Closure::fromCallable($unreachableClientFactory)
            : static fn (): Client => self::defaultUnreachableClient();
        $this->email = $this->name('contact') . '@example.com';
    }

    private function name(string $case): string
    {
        return 't3test-php-' . $this->runId . '-' . $case;
    }

    public function passedCount(): int
    {
        return $this->passed;
    }

    public function failureCount(): int
    {
        return $this->failures;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function skips(): array
    {
        return $this->skips;
    }

    /**
     * @return list<string>
     */
    public function failedSteps(): array
    {
        return $this->failedSteps;
    }

    public function report(): string
    {
        $lines = [];
        foreach ($this->events as $event) {
            if ($event[0] === 'SKIP') {
                $lines[] = 'SKIP ' . $event[1] . ': ' . ($event[2] ?? '');
            } elseif ($event[0] === 'FAIL') {
                $lines[] = 'FAIL ' . $event[1] . ($event[2] === null ? '' : ' (HTTP ' . $event[2] . ')');
            } else {
                $lines[] = 'OK   ' . $event[1];
            }
        }
        $lines[] = sprintf(
            'counts: passed=%d failed=%d skipped=%d',
            $this->passed,
            $this->failures,
            count($this->skips),
        );

        return implode("\n", $lines);
    }

    public function run(): void
    {
        $this->checkTeams();
        $this->checkResources();
        $this->checkContacts();
        $this->checkPagination();
        $this->checkEvent();
        $this->checkConversations();
        $this->checkMore();
        $this->checkTags();
        $this->checkContactDelete();
        $this->checkErrors();
    }

    public function step(string $name, callable $action): mixed
    {
        try {
            $result = $action();
        } catch (SkipSignal $skip) {
            $this->recordSkip($name, $skip->getMessage());
            return null;
        } catch (Throwable $error) {
            $this->recordFailure($name, $error instanceof ApiError ? $error->status : null);
            return null;
        }
        $this->passed++;
        $this->events[] = ['OK', $name, null];

        return $result;
    }

    /**
     * @param class-string<Throwable> $errorType
     */
    public function expectError(string $name, string $errorType, callable $action): mixed
    {
        return $this->step($name, function () use ($errorType, $action): void {
            try {
                $action();
            } catch (Throwable $error) {
                if ($error instanceof $errorType) {
                    return;
                }
                throw $error;
            }
            throw new StepFailure('expected error was not raised');
        });
    }

    private function recordFailure(string $name, ?int $status = null): void
    {
        $this->failures++;
        $this->failedSteps[] = $name;
        $this->events[] = ['FAIL', $name, $status === null ? null : (string) $status];
    }

    private function recordSkip(string $name, string $reason): void
    {
        $this->skips[] = [$name, $reason];
        $this->skippedSteps[$name] = true;
        $this->events[] = ['SKIP', $name, $reason];
    }

    private function need(
        mixed $value,
        string $reason,
        bool $absent = false,
        ?string $producer = null,
    ): mixed {
        $missing = $value === null || (is_string($value) && trim($value) === '');
        if (!$missing) {
            return $value;
        }
        if ($absent || ($producer !== null && isset($this->skippedSteps[$producer]))) {
            throw new SkipSignal($reason);
        }
        throw new StepFailure($reason);
    }

    private function responseId(mixed $response): int|string|null
    {
        if (!is_array($response) || !array_key_exists('id', $response)) {
            return null;
        }
        $value = $response['id'];

        return is_string($value) || is_int($value) ? $value : null;
    }

    private function teammateIdRequired(): int|string
    {
        if ($this->teammateId !== null) {
            return $this->teammateId;
        }
        if ($this->teammatesEmpty) {
            throw new SkipSignal('no teammate is available');
        }
        throw new StepFailure('no teammate is available');
    }

    private function messageIdRequired(): int|string
    {
        $value = $this->need($this->messageId, 'no message is available');
        if (!is_string($value) && !is_int($value)) {
            throw new StepFailure('no message is available');
        }

        return $value;
    }

    private function conversationIdRequired(): int|string
    {
        $value = $this->need($this->conversationId, 'conversation was not created');
        if (!is_string($value) && !is_int($value)) {
            throw new StepFailure('conversation was not created');
        }

        return $value;
    }

    public function checkTeams(): void
    {
        $teammates = $this->step('teammates.list', fn () => $this->client->teammates->list()->toArray());
        $this->teammatesListOk = $teammates !== null;
        $this->teammatesEmpty = $teammates === [];
        $teams = $this->step('teams.list', fn () => $this->client->teams->list()->toArray());
        $this->teammateId = $this->findFirst('teammates', $teammates, $this->client->teammates);
        if (is_array($teammates) && isset($teammates[0]) && is_array($teammates[0])) {
            $email = $teammates[0]['email'] ?? null;
            if (is_string($email)) {
                $this->teammateEmail = $email;
            }
        }
        $this->findFirst('teams', $teams, $this->client->teams);
    }

    public function findFirst(string $name, mixed $records, object $resource): int|string|null
    {
        if ($records === null || !is_array($records)) {
            $this->recordFailure($name . '.find');
            return null;
        }
        if (count($records) === 0) {
            $this->recordSkip($name . '.find', 'the list is empty');
            return null;
        }
        $first = $records[0] ?? null;
        if (!is_array($first) || !array_key_exists('id', $first)) {
            $this->recordFailure($name . '.find');
            return null;
        }
        $identifier = $first['id'];
        $this->step($name . '.find', fn () => $resource->find($identifier));

        return is_string($identifier) || is_int($identifier) ? $identifier : null;
    }

    public function listAndFind(string $name, object $resource): void
    {
        $records = $this->step($name . '.list', fn () => $resource->list()->toArray());
        $this->findFirst($name, $records, $resource);
    }

    public function checkResources(): void
    {
        $this->listAndFind('segments', $this->client->segments);
        $this->listAndFind('forms', $this->client->forms);
        $this->listAndFind('campaigns', $this->client->campaigns);
        $this->listAndFind('subscription_types', $this->client->subscriptionTypes);
        $this->step(
            'events.list',
            fn () => $this->client->events->list(['event_type' => 'all'])->toArray(),
        );
    }

    public function checkContacts(): void
    {
        $contact = $this->step(
            'contacts.create',
            fn () => $this->client->contacts->create(
                email: $this->email,
                name: $this->name('contact'),
            ),
        );
        $this->contactId = $this->responseId($contact);

        $this->step('contacts.find', function (): void {
            $identifier = $this->need($this->contactId, 'contact was not created');
            $found = $this->client->contacts->find($identifier);
            if (!is_array($found) || ($found['id'] ?? null) !== $identifier) {
                throw new StepFailure('find returned a different id');
            }
        });

        $this->step('contacts.find_by', function (): void {
            $identifier = $this->need($this->contactId, 'contact was not created');
            $found = $this->client->contacts->findBy(email: $this->email);
            if (!is_array($found) || ($found['id'] ?? null) !== $identifier) {
                throw new StepFailure('find_by returned a different id');
            }
        });

        $this->step('contacts.create upsert', function (): void {
            $identifier = $this->need($this->contactId, 'contact was not created');
            $updatedName = $this->name('contact-updated');
            $updated = $this->client->contacts->create(id: $identifier, name: $updatedName);
            if (!is_array($updated) || ($updated['id'] ?? null) !== $identifier) {
                throw new StepFailure('upsert returned a different id');
            }
            $found = $this->client->contacts->findBy(email: $this->email);
            if (!is_array($found) || ($found['id'] ?? null) !== $identifier || ($found['name'] ?? null) !== $updatedName) {
                throw new StepFailure('upsert did not persist the expected name');
            }
            if (($updated['name'] ?? null) !== $updatedName) {
                throw new StepFailure('upsert did not return the new name');
            }
        });
    }

    public function checkPagination(): void
    {
        $page = $this->step(
            'contacts.list',
            fn () => $this->client->contacts->list(['per_page' => 2]),
        );
        if (!$page instanceof Page) {
            $this->recordFailure('contacts.list next_page');
            return;
        }
        if (!$page->hasNextPage()) {
            $this->recordSkip('contacts.list next_page', 'there is no next page');
            return;
        }

        $this->step('contacts.list next_page', function () use ($page): void {
            $following = $page->nextPage();
            if (!$following instanceof Page) {
                throw new StepFailure('next_page did not return a Page');
            }
            $records = $following->toArray();
            $firstRecords = $page->toArray();
            if (count($records) === 0 || ($records[0] ?? null) === null) {
                throw new StepFailure('next page is empty');
            }
            if (
                !is_array($records[0])
                || !array_key_exists('id', $records[0])
                || !is_array($firstRecords[0] ?? null)
                || !array_key_exists('id', $firstRecords[0])
            ) {
                throw new StepFailure('next page has no id');
            }
            if ($records[0]['id'] === $firstRecords[0]['id']) {
                throw new StepFailure('next page starts with the same contact id');
            }
        });
    }

    public function checkEvent(): void
    {
        $this->step('events.track', function (): void {
            $this->need($this->contactId, 'contact was not created');
            $this->client->events->track(
                event_name: $this->name('event'),
                email: $this->email,
            );
        });
    }

    public function checkConversations(): void
    {
        $conversation = $this->step('conversations.create', function (): mixed {
            $this->need($this->contactId, 'contact was not created');
            return $this->client->conversations->create(
                from: ['email' => $this->email],
                body: 'Smoke test',
            );
        });
        $this->conversationId = $this->responseId($conversation);
        $this->checkConversationActions();
        $this->checkConversationMessages();
    }

    private function checkConversationActions(): void
    {
        $this->step('conversations.reply', function (): void {
            $identifier = $this->conversationIdRequired();
            $teammate = $this->teammateIdRequired();
            $this->client->conversations->reply(
                $identifier,
                message_type: 'reply',
                from: ['type' => 'teammate', 'teammate_id' => $teammate],
                body: 'Smoke reply',
            );
        });

        $this->step('conversations.note', function (): void {
            $noteFrom = [
                'type' => 'teammate',
                'teammate_id' => $this->teammateIdRequired(),
            ];
            $this->client->conversations->reply(
                $this->conversationIdRequired(),
                message_type: 'note',
                from: $noteFrom,
                body: 'Smoke note',
            );
        });

        $this->step('conversations.assign', function (): void {
            $identifier = $this->conversationIdRequired();
            $teammate = $this->teammateIdRequired();
            $this->client->conversations->assign(
                $identifier,
                teammate_id: $teammate,
                assignee_id: $teammate,
                assignee_type: 'teammate',
            );
        });

        $this->step('conversations.unassign', function (): void {
            $this->client->conversations->unassign(
                $this->conversationIdRequired(),
                teammate_id: $this->teammateIdRequired(),
            );
        });

        $this->step('conversations.update close', function (): void {
            $this->client->conversations->update(
                $this->conversationIdRequired(),
                state: 'closed',
                teammate_id: $this->teammateIdRequired(),
            );
        });
    }

    private function checkConversationMessages(): void
    {
        $this->step('conversations.messages', function (): void {
            $identifier = $this->conversationIdRequired();
            $records = $this->client->conversations
                ->messages($identifier, ['with_notes' => true])
                ->toArray();
            if (count($records) < 3) {
                throw new StepFailure('expected at least 3 messages');
            }
            $first = $records[0] ?? null;
            if (!is_array($first) || !array_key_exists('id', $first)) {
                throw new StepFailure('message has no id');
            }
            $this->messageId = $first['id'];
        });

        $this->step('conversations.tag', function (): void {
            $identifier = $this->conversationIdRequired();
            $messageId = $this->messageIdRequired();
            $tagName = $this->name('conversation-tag');
            $conversation = $this->client->conversations->tag(
                $identifier,
                message_id: $messageId,
                tags: $tagName,
            );
            $found = null;
            if (is_array($conversation) && is_array($conversation['tags'] ?? null)) {
                foreach ($conversation['tags'] as $record) {
                    if (is_array($record) && ($record['name'] ?? null) === $tagName) {
                        $found = $record;
                        break;
                    }
                }
            }
            if ($found === null) {
                throw new StepFailure('tag is missing from the conversation');
            }
            $this->conversationTagId = $found['id'] ?? null;
        });

        $this->step('conversations.untag', function (): void {
            $identifier = $this->conversationIdRequired();
            $messageId = $this->messageIdRequired();
            $tagId = $this->need($this->conversationTagId, 'the conversation was not tagged');
            $this->client->conversations->untag(
                $identifier,
                message_id: $messageId,
                tag_id: $tagId,
            );
        });
    }

    public function checkMore(): void
    {
        $this->checkWorkspace();
        $this->checkCompanies();
        $this->checkNotes();
        $this->checkDeals();
        $this->checkAssets();
        $this->checkHelpCenter();
        $this->checkNews();
        $this->checkEcommerce();
        $this->checkSearch();
        $this->checkLookups();
    }

    public function checkWorkspace(): void
    {
        $this->step('token_info', function (): void {
            $info = $this->client->tokenInfo();
            if (
                !is_array($info)
                || !array_key_exists('workspace_id', $info)
                || $info['workspace_id'] === null
                || $info['workspace_id'] === ''
            ) {
                throw new StepFailure('token_info has no workspace_id');
            }
        });
        $this->step(
            'company_properties.list',
            fn () => $this->client->companyProperties->list()->toArray(),
        );
    }

    public function checkCompanies(): void
    {
        $externalId = $this->name('company-external');
        $companyName = $this->name('company');
        $domain = $this->name('company') . '.example.com';
        $company = $this->step(
            'companies.create',
            fn () => $this->client->companies->create(
                external_id: $externalId,
                name: $companyName,
                domain: $domain,
            ),
        );
        $this->companyId = $this->responseId($company);

        $this->step('companies.find', function (): void {
            $this->client->companies->find($this->need($this->companyId, 'company was not created'));
        });

        $this->step('companies.find_by', function () use ($externalId): void {
            $identifier = $this->need($this->companyId, 'company was not created');
            $found = $this->client->companies->findBy(externalId: $externalId);
            if (!is_array($found) || ($found['id'] ?? null) !== $identifier) {
                throw new StepFailure('find_by returned a different id');
            }
        });

        $this->step('companies.update', function (): void {
            $identifier = $this->need($this->companyId, 'company was not created');
            $updatedName = $this->name('company-updated');
            $updated = $this->client->companies->update($identifier, name: $updatedName);
            if (!is_array($updated) || ($updated['name'] ?? null) !== $updatedName) {
                throw new StepFailure('update did not return the new name');
            }
        });

        $this->step(
            'companies.list',
            fn () => $this->client->companies->list(['per_page' => 5])->toArray(),
        );
        $this->checkContactCompanies();
    }

    private function checkContactCompanies(): void
    {
        $this->step('contacts.add_company', function (): void {
            $contactId = $this->need($this->contactId, 'contact was not created');
            $companyId = $this->need($this->companyId, 'company was not created');
            $this->client->contacts->addCompany($contactId, ['id' => $companyId]);
        });

        $this->step('contacts.companies', function (): void {
            $contactId = $this->need($this->contactId, 'contact was not created');
            $companyId = $this->need($this->companyId, 'company was not created');
            $records = $this->client->contacts->companies($contactId)->toArray();
            $ids = [];
            foreach ($records as $company) {
                if (is_array($company) && array_key_exists('id', $company)) {
                    $ids[] = $company['id'];
                }
            }
            if (!in_array($companyId, $ids, true)) {
                throw new StepFailure('contact companies do not include the company');
            }
        });

        $this->step('companies.contacts', function (): void {
            $companyId = $this->need($this->companyId, 'company was not created');
            $contactId = $this->need($this->contactId, 'contact was not created');
            $records = $this->client->companies->contacts($companyId)->toArray();
            $ids = [];
            foreach ($records as $contact) {
                if (is_array($contact) && array_key_exists('id', $contact)) {
                    $ids[] = $contact['id'];
                }
            }
            if (!in_array($contactId, $ids, true)) {
                throw new StepFailure('company contacts do not include the contact');
            }
        });

        $this->step('contacts.remove_company', function (): void {
            $contactId = $this->need($this->contactId, 'contact was not created');
            $companyId = $this->need($this->companyId, 'company was not created');
            $this->client->contacts->removeCompany($contactId, $companyId);
        });
    }

    public function checkNotes(): void
    {
        $this->checkNotesOn(
            'contact_notes',
            $this->client->contactNotes,
            fn (): mixed => $this->need($this->contactId, 'contact was not created'),
        );
        $this->checkNotesOn(
            'company_notes',
            $this->client->companyNotes,
            fn (): mixed => $this->need($this->companyId, 'company was not created'),
        );
    }

    private function checkNotesOn(string $name, object $notes, callable $parentId): void
    {
        $producer = $name . '.create';
        $note = $this->step($producer, function () use ($notes, $parentId): mixed {
            return $notes->create(
                $parentId(),
                content: 'Smoke note',
                author_id: $this->teammateIdRequired(),
            );
        });
        $noteId = $this->responseId($note);

        $noteIdRequired = function () use ($noteId, $producer): mixed {
            return $this->need($noteId, 'note was not created', false, $producer);
        };

        $this->step($name . '.find', function () use ($notes, $parentId, $noteIdRequired): void {
            $notes->find($parentId(), $noteIdRequired());
        });

        $this->step($name . '.update', function () use ($notes, $parentId, $noteIdRequired): void {
            $notes->update($parentId(), $noteIdRequired(), content: 'Smoke note 2');
        });

        $this->step(
            $name . '.list',
            fn () => $notes->list($parentId())->toArray(),
        );

        $this->step($name . '.delete', function () use ($notes, $parentId, $noteIdRequired): void {
            $notes->delete($parentId(), $noteIdRequired());
        });
    }

    public function checkDeals(): void
    {
        $pipeline = $this->step(
            'pipelines.create',
            fn () => $this->client->pipelines->create(
                name: $this->name('pipeline'),
                stages: [[
                    'name' => $this->name('pipeline-stage'),
                    'probability' => 10,
                ]],
            ),
        );
        $this->pipelineId = $this->responseId($pipeline);

        $this->step(
            'pipelines.find',
            fn () => $this->client->pipelines->find(
                $this->need($this->pipelineId, 'pipeline was not created'),
            ),
        );

        $this->step('pipelines.update', function (): void {
            $this->client->pipelines->update(
                $this->need($this->pipelineId, 'pipeline was not created'),
                name: $this->name('pipeline-updated'),
            );
        });

        $this->step('pipelines.list', fn () => $this->client->pipelines->list()->toArray());
        $stageId = $this->checkStages($this->pipelineId);
        $this->checkDealRecords($this->pipelineId, $stageId);

        $this->step('stages.delete', function () use ($stageId): void {
            $pipelineId = $this->need($this->pipelineId, 'pipeline was not created');
            $this->client->stages->delete(
                $pipelineId,
                $this->need($stageId, 'stage was not created'),
            );
        });
        $this->step(
            'pipelines.delete',
            fn () => $this->client->pipelines->delete(
                $this->need($this->pipelineId, 'pipeline was not created'),
            ),
        );
    }

    private function checkStages(mixed $pipelineId): int|string|null
    {
        $stage = $this->step(
            'stages.create',
            fn () => $this->client->stages->create(
                $this->need($pipelineId, 'pipeline was not created'),
                name: $this->name('stage'),
                probability: 50,
            ),
        );
        $stageId = $this->responseId($stage);

        $this->step(
            'stages.find',
            fn () => $this->client->stages->find(
                $pipelineId,
                $this->need($stageId, 'stage was not created'),
            ),
        );

        $this->step('stages.update', function () use ($pipelineId, $stageId): void {
            $this->client->stages->update(
                $pipelineId,
                $this->need($stageId, 'stage was not created'),
                name: $this->name('stage-updated'),
            );
        });

        $this->step(
            'stages.list',
            fn () => $this->client->stages->list(
                $this->need($pipelineId, 'pipeline was not created'),
            )->toArray(),
        );

        return $stageId;
    }

    private function checkDealRecords(mixed $pipelineId, mixed $stageId): void
    {
        $externalId = $this->name('deal-external');
        $deal = $this->step('deals.create', function () use ($pipelineId, $stageId, $externalId): mixed {
            $this->need($pipelineId, 'pipeline was not created');
            return $this->client->deals->create(
                external_id: $externalId,
                name: $this->name('deal'),
                stage_id: $this->need($stageId, 'no stage'),
            );
        });
        $dealId = $this->responseId($deal);

        $this->step('deals.find_by', function () use ($dealId, $externalId): void {
            $found = $this->client->deals->findBy(externalId: $externalId);
            $identifier = $this->need($dealId, 'deal was not created');
            if (!is_array($found) || ($found['id'] ?? null) !== $identifier) {
                throw new StepFailure('find_by returned a different id');
            }
        });

        $this->step(
            'deals.find',
            fn () => $this->client->deals->find($this->need($dealId, 'deal was not created')),
        );

        $this->step('deals.update', function () use ($dealId): void {
            $this->client->deals->update(
                $this->need($dealId, 'deal was not created'),
                name: $this->name('deal-updated'),
            );
        });

        $this->step(
            'deals.list',
            fn () => $this->client->deals->list(['pipeline_id' => $pipelineId])->toArray(),
        );
        $this->step(
            'deals.delete',
            fn () => $this->client->deals->delete($this->need($dealId, 'deal was not created')),
        );
    }

    public function checkAssets(): void
    {
        $this->step('assets.upload', function (): void {
            $png = base64_decode(self::PNG_BASE64, true);
            if (!is_string($png)) {
                throw new StepFailure('PNG fixture is invalid');
            }
            $stream = fopen('php://memory', 'r+');
            if ($stream === false) {
                throw new StepFailure('unable to create upload stream');
            }
            try {
                fwrite($stream, $png);
                rewind($stream);
                $asset = $this->client->assets->upload(
                    $stream,
                    filename: $this->name('asset') . '.png',
                    contentType: 'image/png',
                );
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            if (!is_array($asset) || !str_starts_with((string) ($asset['url'] ?? ''), 'https://')) {
                throw new StepFailure('upload returned no https url');
            }
        });
    }

    public function checkHelpCenter(): void
    {
        $collection = $this->step(
            'collections.create',
            fn () => $this->client->collections->create(
                translations: ['en' => ['name' => $this->name('collection')]],
            ),
        );
        $collectionId = $this->responseId($collection);
        $this->step(
            'collections.find',
            fn () => $this->client->collections->find(
                $this->need($collectionId, 'collection was not created'),
            ),
        );
        $this->recordSkip(
            'collections.update',
            'the API returns 500 until convertfox-external-api#97 is fixed',
        );
        $this->step('collections.list', fn () => $this->client->collections->list()->toArray());
        $this->checkArticles($collectionId);
        $this->step(
            'collections.delete',
            fn () => $this->client->collections->delete(
                $this->need($collectionId, 'collection was not created'),
            ),
        );
    }

    private function checkArticles(mixed $collectionId): void
    {
        $translation = function (string $title): array {
            return [
                'title' => $title,
                'description' => 'Smoke',
                'html_text' => '<p>Smoke test</p>',
                'status' => 'draft',
                'author_id' => $this->teammateIdRequired(),
            ];
        };

        $producer = 'articles.create';
        $article = $this->step($producer, function () use ($collectionId, $translation): mixed {
            $parentId = $this->need($collectionId, 'collection was not created');
            return $this->client->articles->create(
                parent_id: $parentId,
                translations: ['en' => $translation($this->name('article'))],
            );
        });
        $articleId = $this->responseId($article);

        $articleIdRequired = function () use ($articleId, $producer): mixed {
            return $this->need($articleId, 'article was not created', false, $producer);
        };

        $this->step(
            'articles.find',
            fn () => $this->client->articles->find($articleIdRequired()),
        );

        $this->step('articles.update', function () use ($articleIdRequired, $translation): void {
            $identifier = $articleIdRequired();
            $this->client->articles->update(
                $identifier,
                translations: ['en' => $translation($this->name('article-updated'))],
            );
        });

        $this->step('articles.list', fn () => $this->client->articles->list()->toArray());
        $this->step(
            'articles.search',
            fn () => $this->client->articles->search(
                ['search_text' => $this->name('article')],
            )->toArray(),
        );
        $this->step('articles.settings', fn () => $this->client->articles->settings());
        $this->step(
            'articles.delete',
            fn () => $this->client->articles->delete($articleIdRequired()),
        );
    }

    public function checkNews(): void
    {
        $centers = $this->step(
            'news_centers.list',
            fn () => $this->client->newsCenters->list()->toArray(),
        );
        if ($centers === null) {
            $this->recordFailure('news_items');
            return;
        }
        if (count($centers) === 0) {
            $this->recordSkip('news_items', 'there is no news center');
            return;
        }
        $centerId = is_array($centers[0] ?? null) ? ($centers[0]['id'] ?? null) : null;
        $this->step(
            'news_centers.find',
            fn () => $this->client->newsCenters->find($centerId),
        );

        $producer = 'news_items.create';
        $item = $this->step($producer, fn () => $this->client->newsItems->create(
            $centerId,
            author_id: $this->teammateIdRequired(),
            status: 'draft',
            translations: [
                'en' => [
                    'title' => $this->name('news'),
                    'content' => '<p>Smoke</p>',
                ],
            ],
        ));
        $itemId = $this->responseId($item);

        $itemIdRequired = function () use ($itemId, $producer): mixed {
            return $this->need($itemId, 'news item was not created', false, $producer);
        };

        $this->step(
            'news_items.find',
            fn () => $this->client->newsItems->find($centerId, $itemIdRequired()),
        );

        $this->step('news_items.update', function () use ($centerId, $itemIdRequired): void {
            $identifier = $itemIdRequired();
            $this->client->newsItems->update(
                $centerId,
                $identifier,
                translations: [
                    'en' => [
                        'title' => $this->name('news-updated'),
                        'content' => '<p>Smoke</p>',
                    ],
                ],
            );
        });

        $this->step(
            'news_items.list',
            fn () => $this->client->newsItems->list($centerId)->toArray(),
        );
        $this->step(
            'news_items.delete',
            fn () => $this->client->newsItems->delete($centerId, $itemIdRequired()),
        );
    }

    public function checkEcommerce(): void
    {
        $storeName = $this->name('store');
        $stores = $this->step(
            'ecommerce.stores.list',
            fn () => $this->client->ecommerce->stores->list()->toArray(),
        );
        if ($stores === null) {
            $this->recordFailure('ecommerce');
            return;
        }
        $storeId = null;
        $foundExisting = false;
        foreach ($stores as $store) {
            if (is_array($store) && ($store['name'] ?? null) === $storeName) {
                $storeId = $store['store_id'] ?? null;
                $foundExisting = true;
                break;
            }
        }
        if (!$foundExisting) {
            $created = $this->step(
                'ecommerce.stores.create',
                fn () => $this->client->ecommerce->stores->create(
                    name: $storeName,
                    domain: 'https://' . $this->name('store') . '.example.com',
                    currency_code: 'USD',
                ),
            );
            if (is_array($created)) {
                $storeId = $created['store_id'] ?? null;
            }
        }
        if ($storeId === null || (is_string($storeId) && trim($storeId) === '')) {
            $this->recordFailure('ecommerce');
            return;
        }

        $this->step(
            'ecommerce.stores.find',
            fn () => $this->client->ecommerce->stores->find($storeId),
        );
        $this->step(
            'ecommerce.stores.update',
            fn () => $this->client->ecommerce->stores->update($storeId, name: $storeName),
        );
        $customerId = $this->checkEcommerceCustomer($storeId);
        $productId = $this->checkEcommerceCatalog($storeId);
        $this->checkEcommerceCartAndOrder($storeId, $customerId, $productId);
    }

    private function checkEcommerceCustomer(mixed $storeId): string
    {
        $customerId = $this->name('customer');
        $email = $this->name('customer') . '@example.com';
        $this->step(
            'ecommerce.customers.create',
            fn () => $this->client->ecommerce->customers->create(
                $storeId,
                customer_id: $customerId,
                email_address: $email,
                first_name: $this->name('customer-first'),
            ),
        );
        $this->step(
            'ecommerce.customers.find',
            fn () => $this->client->ecommerce->customers->find($storeId, $customerId),
        );
        $this->step(
            'ecommerce.customers.update',
            fn () => $this->client->ecommerce->customers->update(
                $storeId,
                $customerId,
                last_name: $this->name('customer-last'),
            ),
        );

        return $customerId;
    }

    private function checkEcommerceCatalog(mixed $storeId): string
    {
        $ecommerce = $this->client->ecommerce;
        $categoryId = $this->name('category');
        $this->step(
            'ecommerce.categories.create',
            fn () => $ecommerce->categories->create(
                $storeId,
                category_id: $categoryId,
                name: $this->name('category'),
            ),
        );
        $this->step(
            'ecommerce.categories.find',
            fn () => $ecommerce->categories->find($storeId, $categoryId),
        );
        $this->step(
            'ecommerce.categories.update',
            fn () => $ecommerce->categories->update(
                $storeId,
                $categoryId,
                name: $this->name('category-updated'),
            ),
        );
        $productId = $this->name('product');
        $this->step(
            'ecommerce.products.create',
            fn () => $ecommerce->products->create(
                $storeId,
                product_id: $productId,
                title: $this->name('product'),
                price: 1000,
            ),
        );
        $this->step(
            'ecommerce.products.find',
            fn () => $ecommerce->products->find($storeId, $productId),
        );
        $this->step(
            'ecommerce.products.update',
            fn () => $ecommerce->products->update(
                $storeId,
                $productId,
                title: $this->name('product-updated'),
            ),
        );
        $this->checkEcommerceVariant($storeId, $productId);

        return $productId;
    }

    private function checkEcommerceVariant(mixed $storeId, mixed $productId): void
    {
        $variants = $this->client->ecommerce->variants;
        $variantId = $this->name('variant');
        $this->step(
            'ecommerce.variants.create',
            fn () => $variants->create(
                $storeId,
                $productId,
                product_variant_id: $variantId,
                title: $this->name('variant'),
                price: 1000,
            ),
        );
        $this->step(
            'ecommerce.variants.find',
            fn () => $variants->find($storeId, $productId, $variantId),
        );
        $this->step(
            'ecommerce.variants.update',
            fn () => $variants->update(
                $storeId,
                $productId,
                $variantId,
                title: $this->name('variant-updated'),
            ),
        );
    }

    private function checkEcommerceCartAndOrder(
        mixed $storeId,
        mixed $customerId,
        mixed $productId,
    ): void {
        $ecommerce = $this->client->ecommerce;
        $lineItems = [[
            'product_id' => $productId,
            'product_variant_id' => $this->name('variant'),
            'quantity' => 1,
            'price' => 1000,
        ]];
        $this->step(
            'ecommerce.carts.create',
            fn () => $ecommerce->carts->create(
                $storeId,
                $customerId,
                currency_code: 'USD',
                order_total: 1000,
                line_items: $lineItems,
                checkout_url: 'https://' . $this->name('checkout') . '.example.com/cart',
            ),
        );
        $this->step(
            'ecommerce.carts.delete',
            fn () => $ecommerce->carts->delete($storeId, $customerId),
        );
        $orderId = $this->name('order');
        $processedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s');
        $this->step(
            'ecommerce.orders.create',
            fn () => $ecommerce->orders->create(
                $storeId,
                order_id: $orderId,
                customer_id: $customerId,
                currency_code: 'USD',
                order_total: 1000,
                financial_status: 'pending',
                line_items: $lineItems,
                processed_at: $processedAt,
            ),
        );
        $this->step(
            'ecommerce.orders.update',
            fn () => $ecommerce->orders->update(
                $storeId,
                $orderId,
                financial_status: 'paid',
                line_items: $lineItems,
            ),
        );
    }

    public function checkSearch(): void
    {
        $filterQuery = [[
            'criteria' => [[
                'key' => 'state',
                'operator' => 'IN',
                'value' => ['open', 'closed'],
            ]],
        ]];
        $first = $this->step(
            'conversations.search',
            fn () => $this->client->conversations->search($filterQuery, ['per_page' => 1]),
        );
        if (!$first instanceof Page) {
            $this->recordFailure('conversations.search next_page');
            return;
        }
        if (!$first->hasNextPage()) {
            $this->recordSkip('conversations.search next_page', 'there is no next page');
            return;
        }

        $this->step('conversations.search next_page', function () use ($first): void {
            $following = $first->nextPage();
            if (!$following instanceof Page) {
                throw new StepFailure('next_page did not return a Page');
            }
            $records = $following->toArray();
            $firstRecords = $first->toArray();
            if (count($records) === 0 || ($records[0] ?? null) === null) {
                throw new StepFailure('next page is empty');
            }
            if (
                !is_array($records[0])
                || !array_key_exists('id', $records[0])
                || !is_array($firstRecords[0] ?? null)
                || !array_key_exists('id', $firstRecords[0])
            ) {
                throw new StepFailure('next page has no id');
            }
            if ($records[0]['id'] === $firstRecords[0]['id']) {
                throw new StepFailure('next page starts with the same conversation');
            }
        });
    }

    public function checkLookups(): void
    {
        $this->step('teammates.find_by', function (): void {
            $email = $this->teammateEmail;
            if ($email === null || trim($email) === '') {
                if ($this->teammatesListOk) {
                    throw new SkipSignal('no teammate email');
                }
                throw new StepFailure('no teammate email');
            }
            $teammateId = $this->teammateIdRequired();
            $found = $this->client->teammates->findBy(email: $email);
            if (!is_array($found) || ($found['id'] ?? null) !== $teammateId) {
                throw new StepFailure('find_by returned a different teammate');
            }
        });

        $campaign = $this->step('campaigns.list for unsubscribe', function (): mixed {
            $page = $this->client->campaigns->list();
            $records = $page->toArray();
            $this->campaignForUnsubscribeOk = true;
            $this->campaignForUnsubscribeEmpty = count($records) === 0;

            return $records[0] ?? null;
        });

        $campaignIdRequired = function () use ($campaign): mixed {
            if ($campaign === null) {
                if ($this->campaignForUnsubscribeOk && $this->campaignForUnsubscribeEmpty) {
                    throw new SkipSignal('no campaign');
                }
                throw new StepFailure('no campaign');
            }
            if (!is_array($campaign) || !array_key_exists('id', $campaign)) {
                throw new StepFailure('no campaign');
            }

            return $campaign['id'];
        };

        $this->step(
            'campaigns.subscribe',
            fn () => $this->client->campaigns->subscribe($campaignIdRequired(), email: $this->email),
        );
        $this->step(
            'campaigns.unsubscribe',
            fn () => $this->client->campaigns->unsubscribe($campaignIdRequired(), email: $this->email),
        );
    }

    public function checkTags(): void
    {
        $tagName = $this->name('tag');
        $tag = $this->step(
            'tags.create',
            fn () => $this->client->tags->create(name: $tagName),
        );
        $this->smokeTagId = $this->responseId($tag);
        $params = [
            'name' => $tagName,
            'contacts' => [['email' => $this->email]],
        ];

        $this->step('tags.tag_contacts', function () use ($params): void {
            $this->need($this->contactId, 'contact was not created');
            $this->need($this->smokeTagId, 'tag was not created');
            $this->client->tags->tagContacts($params);
        });

        $this->step('tags.untag_contacts', function () use ($params): void {
            $this->need($this->contactId, 'contact was not created');
            $this->need($this->smokeTagId, 'tag was not created');
            $this->client->tags->untagContacts($params);
        });

        $this->step(
            'tags.delete',
            fn () => $this->client->tags->delete($this->need($this->smokeTagId, 'tag was not created')),
        );
    }

    public function checkContactDelete(): void
    {
        $deleted = $this->step(
            'contacts.delete',
            fn () => $this->client->contacts->delete(
                $this->need($this->contactId, 'contact was not created'),
            ),
        );
        if ($deleted === null) {
            $this->recordFailure('contacts.find after delete');
            return;
        }

        $this->expectError('contacts.find after delete', NotFoundError::class, function (): void {
            $contactId = $this->need($this->contactId, 'contact was not created');
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $this->client->contacts->find($contactId);
                ($this->sleep)(2);
            }
            throw new StepFailure('expected NotFoundError to be raised');
        });
    }

    public function checkErrors(): void
    {
        $this->expectError('bad access token', AuthenticationError::class, function (): void {
            $client = ($this->badClientFactory)();
            $client->teammates->list();
        });

        $this->expectError('unreachable base_url', ConnectionError::class, function (): void {
            $client = ($this->unreachableClientFactory)();
            $client->teammates->list();
        });
    }

    private static function defaultUnreachableClient(): Client
    {
        $url = 'https://127.0.0.1:1';
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
        if (is_resource($server)) {
            $name = stream_socket_get_name($server, false);
            fclose($server);
            if (is_string($name) && preg_match('/:([0-9]+)$/', $name, $matches) === 1) {
                $url = 'https://127.0.0.1:' . $matches[1];
            }
        }

        return new Client('x', $url, openTimeout: 1);
    }
}
