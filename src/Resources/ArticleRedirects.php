<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class ArticleRedirects extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/article_redirects', $filters, 'redirects');
    }

    public function find(mixed $id): mixed
    {
        $redirectId = $this->requireId($id);

        return $this->httpGet($this->path('article_redirects', $redirectId), null, 'redirect');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        return $this->httpPost('/article_redirects', $this->attributes($attrs, $kwargs), 'redirect');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $redirectId = $this->requireId($id);

        return $this->httpPatch(
            $this->path('article_redirects', $redirectId),
            $this->attributes($attrs, $kwargs),
            'redirect',
        );
    }

    public function delete(mixed $id): mixed
    {
        $redirectId = $this->requireId($id);

        return $this->httpDelete($this->path('article_redirects', $redirectId), null, null, null, 'deleted');
    }
}
