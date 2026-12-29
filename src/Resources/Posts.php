<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Posts extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/posts', $filters, 'posts');
    }

    public function find(mixed $id): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpGet($this->path('posts', $postId), null, 'post');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost('/posts', $this->attributes($attrs, $kwargs), 'post');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPatch($this->path('posts', $postId), $this->attributes($attrs, $kwargs), 'post');
    }

    public function preview(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPost(
            $this->path('posts', $postId, 'preview'),
            $this->attributes($attrs, $kwargs),
            'preview',
        );
    }

    public function publish(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPost(
            $this->path('posts', $postId, 'publish'),
            $this->attributes($attrs, $kwargs),
            'post',
        );
    }

    public function unpublish(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPost(
            $this->path('posts', $postId, 'unpublish'),
            $this->attributes($attrs, $kwargs),
            'post',
        );
    }

    public function statusPreview(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPost(
            $this->path('posts', $postId, 'status_preview'),
            $this->attributes($attrs, $kwargs),
            'preview',
        );
    }

    public function changeStatus(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $postId = $this->requireId($id);

        return $this->httpPost(
            $this->path('posts', $postId, 'change_status'),
            $this->attributes($attrs, $kwargs),
            'post',
        );
    }
}
