<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

use Gist\Api\Page;

abstract class ResourceBase
{
    public function __construct(protected readonly Transport $transport)
    {
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    protected function request(
        string $method,
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $expect = null,
    ): mixed {
        return Response::plain($this->transport->requestRaw($method, $path, $query, $body, $expect));
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    protected function httpGet(
        string $path,
        ?array $query = null,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        $raw = $this->transport->requestRaw(
            'GET',
            $path,
            $query,
            null,
            $expect ?? $envelope,
        );

        return Response::unwrap($raw, $envelope);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function httpPost(
        string $path,
        array $body,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        $raw = $this->transport->requestRaw(
            'POST',
            $path,
            null,
            $body,
            $expect ?? $envelope,
        );

        return Response::unwrap($raw, $envelope);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function httpPatch(
        string $path,
        array $body,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        $raw = $this->transport->requestRaw(
            'PATCH',
            $path,
            null,
            $body,
            $expect ?? $envelope,
        );

        return Response::unwrap($raw, $envelope);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    protected function httpDelete(
        string $path,
        ?array $query = null,
        mixed $body = null,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        $raw = $this->transport->requestRaw(
            'DELETE',
            $path,
            $query,
            $body,
            $expect ?? $envelope,
        );

        return Response::unwrap($raw, $envelope);
    }

    protected function httpPostRaw(
        string $path,
        string $rawBody,
        string $contentType,
        ?string $envelope = null,
        ?string $expect = null,
    ): mixed {
        $raw = $this->transport->requestRaw(
            'POST',
            $path,
            null,
            null,
            $expect ?? $envelope,
            $rawBody,
            $contentType,
        );

        return Response::unwrap($raw, $envelope);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    protected function listAt(
        string $path,
        ?array $query,
        string $recordsKey,
        string $method = 'GET',
        mixed $body = null,
    ): Page {
        $raw = $this->transport->requestRaw(
            $method,
            $path,
            $query,
            $body,
            $recordsKey,
        );

        return new Page($this->transport, $raw, $recordsKey, $method, $body);
    }

    protected function getLink(string $url, ?string $expect = null): mixed
    {
        return Response::plain($this->transport->getLink($url, $expect));
    }

    /**
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    protected function attributes(mixed $attrs = null, array $kwargs = []): array
    {
        return Validation::attributes($attrs, $kwargs);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $forced
     * @return array<string, mixed>
     */
    protected function forced(array $body, array $forced): array
    {
        return Validation::mergeForced($body, $forced);
    }

    protected function requireId(mixed $value, string $name = 'id'): string
    {
        return Validation::requireId($value, $name);
    }

    protected function requireNotBlank(string $name, mixed $value): mixed
    {
        return Validation::requireNotBlank($name, $value);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $names
     * @return array<string, mixed>
     */
    protected function requireExactlyOne(array $values, array $names): array
    {
        return Validation::requireExactlyOne($values, $names);
    }

    /**
     * @param array<array-key, mixed> $params
     * @param list<string> $names
     */
    protected function rejectLookupParams(array $params, array $names, string $instead): void
    {
        Validation::rejectLookupParams($params, $names, $instead);
    }

    protected function path(mixed ...$segments): string
    {
        return Validation::path(...$segments);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['resource' => static::class];
    }

    public function __toString(): string
    {
        return sprintf('#<%s>', static::class);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    protected function normalizeTranslations(array $body): array
    {
        $translations = $body['translations'] ?? null;
        if (is_array($translations)) {
            foreach ($translations as $locale => $translation) {
                if ($translation === []) {
                    $translations[$locale] = (object) [];
                }
            }
            $body['translations'] = (object) $translations;
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    protected function normalizeTicketWriteMaps(array $body): array
    {
        $message = $body['message'] ?? null;
        if (is_array($message) && array_key_exists('from', $message) && $message['from'] === []) {
            $message['from'] = (object) [];
            $body['message'] = $message;
        }
        foreach (['contact', 'message', 'fields', 'from'] as $field) {
            if (array_key_exists($field, $body) && $body[$field] === []) {
                $body[$field] = (object) [];
            }
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    protected function normalizeAddressMaps(array $body): array
    {
        foreach (['billing_address', 'shipping_address'] as $field) {
            if (is_array($body[$field] ?? null)) {
                $body[$field] = (object) $body[$field];
            }
        }

        return $body;
    }
}
