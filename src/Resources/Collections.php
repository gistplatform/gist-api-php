<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class Collections extends ResourceBase
{
    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): Page
    {
        return $this->listAt('/collections', $filters, 'collections');
    }

    public function find(mixed $id): mixed
    {
        $collectionId = $this->requireId($id);

        return $this->httpGet($this->path('collections', $collectionId), null, 'collection');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPost('/collections', $body, 'collection');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $collectionId = $this->requireId($id);
        $body = $this->normalizeTranslations($this->attributes($attrs, $kwargs));

        return $this->httpPatch($this->path('collections', $collectionId), $body, 'collection');
    }

    public function delete(mixed $id): mixed
    {
        $collectionId = $this->requireId($id);

        return $this->httpDelete($this->path('collections', $collectionId), null, null, null, 'message');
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
