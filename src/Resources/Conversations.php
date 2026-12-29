<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Conversations extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/conversations', $filters, 'conversations');
    }

    /**
     * @param array<string, mixed> $params
     */
    public function search(mixed $filterQuery = null, array $params = []): Page
    {
        return $this->listAt(
            '/conversations/search',
            $params,
            'conversations',
            'POST',
            ['filter_query' => $filterQuery === null ? [] : $filterQuery],
        );
    }

    public function find(mixed $id): mixed
    {
        $conversationId = $this->requireId($id);

        return $this->httpGet($this->path('conversations', $conversationId), null, 'conversation');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->normalizeMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost('/conversations', $body, 'conversation');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->normalizeMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('conversations', $conversationId), $body, 'conversation');
    }

    public function convertToTicket(mixed $conversationId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($conversationId, 'conversation_id');
        $body = $this->normalizeTicketWriteMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost(
            $this->path('conversations', $conversationId, 'convert'),
            $body,
            'ticket',
        );
    }

    public function delete(mixed $id): mixed
    {
        $conversationId = $this->requireId($id);

        return $this->httpDelete($this->path('conversations', $conversationId), null, null, 'conversation');
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function messages(mixed $id, array $filters = []): Page
    {
        $conversationId = $this->requireId($id);

        return $this->listAt(
            $this->path('conversations', $conversationId, 'messages'),
            $filters,
            'messages',
        );
    }

    public function reply(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->normalizeMaps($this->attributes($attrs, $kwargs));

        return $this->httpPost(
            $this->path('conversations', $conversationId, 'messages'),
            $body,
            'message',
        );
    }

    public function assign(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->normalizeMaps($this->attributes($attrs, $kwargs));

        return $this->httpPatch(
            $this->path('conversations', $conversationId, 'assign'),
            $body,
            'conversation',
        );
    }

    public function unassign(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->normalizeMaps(
            $this->forced($this->attributes($attrs, $kwargs), ['assignee_id' => null]),
        );

        return $this->httpPatch(
            $this->path('conversations', $conversationId, 'assign'),
            $body,
            'conversation',
        );
    }

    public function prioritize(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPatch(
            $this->path('conversations', $conversationId, 'priority'),
            $body,
            'conversation',
        );
    }

    public function counts(): mixed
    {
        return $this->httpGet('/conversations/count', null, 'conversation_count');
    }

    public function teamCounts(): mixed
    {
        return $this->httpGet('/conversations/count/teams', null, 'conversation_count');
    }

    public function teammateCounts(): mixed
    {
        return $this->httpGet('/conversations/count/teammates', null, 'conversation_count');
    }

    public function tag(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpPost(
            $this->path('conversations', $conversationId, 'tags'),
            $body,
            'conversation',
        );
    }

    public function untag(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $conversationId = $this->requireId($id);
        $body = $this->attributes($attrs, $kwargs);

        return $this->httpDelete(
            $this->path('conversations', $conversationId, 'tags'),
            null,
            $body,
            'conversation',
        );
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function normalizeMaps(array $body): array
    {
        foreach (['from', 'custom_properties'] as $field) {
            if (array_key_exists($field, $body) && $body[$field] === []) {
                $body[$field] = (object) [];
            }
        }

        return $body;
    }
}
