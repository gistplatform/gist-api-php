<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Articles extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/articles', $filters, 'articles');
    }

    public function find(mixed $id): mixed
    {
        $articleId = $this->requireId($id);

        return $this->httpGet($this->path('articles', $articleId), null, 'article');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPost('/articles', $body, 'article');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $articleId = $this->requireId($id);
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('articles', $articleId), $body, 'article');
    }

    public function delete(mixed $id): mixed
    {
        $articleId = $this->requireId($id);

        return $this->httpDelete($this->path('articles', $articleId), null, null, null, 'message');
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function search(array $filters = []): Page
    {
        return $this->listAt('/articles/search', $filters, 'articles');
    }

    public function settings(): mixed
    {
        return $this->httpGet('/articles/settings', null, 'knowledgebase_setting');
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function normalizeTranslations(array $body): array
    {
        if (!array_key_exists('translations', $body)) {
            return $body;
        }
        $translations = $body['translations'];
        if (!is_array($translations)) {
            return $body;
        }
        if ($translations === []) {
            $body['translations'] = (object) [];

            return $body;
        }
        foreach ($translations as $locale => $translation) {
            if ($translation === []) {
                $translations[$locale] = (object) [];
            }
        }
        $body['translations'] = $translations;

        return $body;
    }
}
