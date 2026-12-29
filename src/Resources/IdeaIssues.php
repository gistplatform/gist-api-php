<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;

final class IdeaIssues extends ResourceBase
{
    public function list(mixed $ideaId): mixed
    {
        $id = $this->requireId($ideaId, 'idea_id');

        return $this->httpGet($this->path('ideas', $id, 'issues'), null, null, 'issues');
    }

    public function search(mixed $ideaId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ideaId, 'idea_id');

        return $this->httpPost(
            $this->path('ideas', $id, 'issues', 'search'),
            $this->attributes($attrs, $kwargs),
            null,
            'issues',
        );
    }

    public function create(mixed $ideaId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $id = $this->requireId($ideaId, 'idea_id');
        $body = $this->attributes($attrs, $kwargs);
        if (array_key_exists('fields', $body) && $body['fields'] === []) {
            $body['fields'] = (object) [];
        }

        return $this->httpPost($this->path('ideas', $id, 'issues'), $body, null, 'issues');
    }

    public function update(mixed $ideaId, mixed $issueId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPatch(
            $this->issuePath($ideaId, $issueId),
            $this->attributes($attrs, $kwargs),
            null,
            'issues',
        );
    }

    public function refresh(mixed $ideaId, mixed $issueId): mixed
    {
        return $this->request(
            'POST',
            $this->issuePath($ideaId, $issueId) . '/refresh',
            null,
            null,
            'issues',
        );
    }

    public function statusEvent(mixed $ideaId, mixed $issueId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost(
            $this->issuePath($ideaId, $issueId) . '/status',
            $this->attributes($attrs, $kwargs),
            null,
            'accepted',
        );
    }

    public function unlink(mixed $ideaId, mixed $issueId, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpDelete(
            $this->issuePath($ideaId, $issueId),
            null,
            $this->attributes($attrs, $kwargs),
            null,
            'issues',
        );
    }

    private function issuePath(mixed $ideaId, mixed $issueId): string
    {
        $idea = $this->requireId($ideaId, 'idea_id');
        $issue = $this->requireId($issueId, 'issue_id');

        return $this->path('ideas', $idea, 'issues', $issue);
    }
}
