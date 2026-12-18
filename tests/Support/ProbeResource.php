<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Support;

use Gist\Api\Internal\ResourceBase;
use Gist\Api\Page;

final class ProbeResource extends ResourceBase
{
    /**
     * @param array<array-key, mixed>|null $query
     */
    public function getCall(string $path, ?array $query = null, ?string $envelope = null, ?string $expect = null): mixed
    {
        return $this->httpGet($path, $query, $envelope, $expect);
    }

    /**
     * @param array<string, mixed> $body
     */
    public function postCall(string $path, array $body, ?string $envelope = null, ?string $expect = null): mixed
    {
        return $this->httpPost($path, $body, $envelope, $expect);
    }

    /**
     * @param array<string, mixed> $body
     */
    public function patchCall(string $path, array $body, ?string $envelope = null, ?string $expect = null): mixed
    {
        return $this->httpPatch($path, $body, $envelope, $expect);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public function deleteCall(
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        return $this->httpDelete($path, $query, $body, $envelope, $expect);
    }

    public function postRawCall(
        string $path,
        string $rawBody,
        string $contentType,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        return $this->httpPostRaw($path, $rawBody, $contentType, $envelope, $expect);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public function listCall(
        string $path,
        ?array $query,
        string $recordsKey,
        string $method = 'GET',
        mixed $body = null,
    ): Page {
        return $this->listAt($path, $query, $recordsKey, $method, $body);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public function requestCall(
        string $method,
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $expect = null,
    ): mixed {
        return $this->request($method, $path, $query, $body, $expect);
    }

    /**
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    public function attributesCall(mixed $attrs = null, array $kwargs = []): array
    {
        return $this->attributes($attrs, $kwargs);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $forced
     * @return array<string, mixed>
     */
    public function forcedCall(array $body, array $forced): array
    {
        return $this->forced($body, $forced);
    }

    public function idCall(mixed $value, string $name = 'id'): string
    {
        return $this->requireId($value, $name);
    }

    public function notBlankCall(string $name, mixed $value): mixed
    {
        return $this->requireNotBlank($name, $value);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $names
     * @return array<string, mixed>
     */
    public function exactlyOneCall(array $values, array $names): array
    {
        return $this->requireExactlyOne($values, $names);
    }

    /**
     * @param array<array-key, mixed> $params
     * @param list<string> $names
     */
    public function rejectLookupCall(array $params, array $names, string $instead): void
    {
        $this->rejectLookupParams($params, $names, $instead);
    }

    public function pathCall(mixed ...$segments): string
    {
        return $this->path(...$segments);
    }

    public function getLinkCall(string $url, ?string $expect = null): mixed
    {
        return $this->getLink($url, $expect);
    }
}
