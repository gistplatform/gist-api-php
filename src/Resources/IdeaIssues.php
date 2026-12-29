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
}
