<?php

declare(strict_types=1);

namespace Gist\Api\Resources;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;
use InvalidArgumentException;
use TypeError;

final class Tags extends ResourceBase
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function list(array $params = []): Page
    {
        return $this->listAt('/tags', $params, 'tags');
    }

    public function create(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $attributes = $this->attributes($attrs, $kwargs);
        $name = $this->requireName($attributes['name'] ?? null);

        return $this->httpPost('/tags', ['name' => $name], 'tag');
    }

    public function update(mixed $id, mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $this->requireId($id);
        $attributes = $this->attributes($attrs, $kwargs);
        $name = $this->requireName($attributes['name'] ?? null);
        unset($attributes['id'], $attributes['name']);
        $body = $this->forced($attributes, ['id' => $id, 'name' => $name]);

        return $this->httpPost('/tags', $body, 'tag');
    }

    public function tagContacts(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $attributes = $this->attributes($attrs, $kwargs);
        $name = $this->requireName($attributes['name'] ?? null);
        $contacts = $this->requireContacts($attributes['contacts'] ?? null);
        if (array_key_exists('id', $attributes) && $attributes['id'] === null) {
            unset($attributes['id']);
        }
        $attributes['name'] = $name;
        $attributes['contacts'] = $contacts;

        return $this->httpPost('/tags', $attributes, 'tag');
    }

    public function untagContacts(mixed $attrs = null, mixed ...$kwargs): mixed
    {
        $attributes = $this->attributes($attrs, $kwargs);
        $name = $this->requireName($attributes['name'] ?? null);
        $contacts = $this->requireContacts($attributes['contacts'] ?? null);
        $prepared = [];
        foreach ($contacts as $contact) {
            $copy = [];
            foreach ($contact as $key => $value) {
                $stringKey = (string) $key;
                if ($stringKey === 'untag') {
                    continue;
                }
                $copy[$stringKey] = $value;
            }
            $prepared[] = $this->forced($copy, ['untag' => true]);
        }
        if (array_key_exists('id', $attributes) && $attributes['id'] === null) {
            unset($attributes['id']);
        }
        $attributes['name'] = $name;
        $attributes['contacts'] = $prepared;

        return $this->httpPost('/tags', $attributes, 'tag');
    }

    public function delete(mixed $id): mixed
    {
        $tagId = $this->requireId($id);

        return $this->httpDelete($this->path('tags', $tagId), null, null, 'tag');
    }

    private function requireName(mixed $value): string
    {
        if ($value === null) {
            throw new InvalidArgumentException('name is required');
        }
        if (!is_string($value)) {
            throw new TypeError('name must be a string');
        }
        if (trim($value) === '') {
            throw new InvalidArgumentException('name is required');
        }

        return $value;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function requireContacts(mixed $contacts): array
    {
        if (!is_array($contacts) || $contacts === []) {
            throw new InvalidArgumentException('contacts must be a non-empty array');
        }
        $result = [];
        foreach ($contacts as $contact) {
            if (!is_array($contact) || $contact === [] || array_is_list($contact)) {
                throw new InvalidArgumentException('each contact must be a map');
            }
            $result[] = $contact;
        }

        return $result;
    }
}
