<?php

declare(strict_types=1);

namespace Gist\Api;

use Gist\Api\Internal\Response;
use Gist\Api\Internal\Transport;
use InvalidArgumentException;

/**
 * @implements \IteratorAggregate<int, mixed>
 */
final class Page implements \Countable, \IteratorAggregate
{
    /** @var list<mixed> */
    public readonly array $records;

    /** @var array<string, mixed> */
    public readonly array $pages;

    private readonly string $recordsKey;

    private readonly string $method;

    private readonly mixed $requestBody;

    public function __construct(
        private readonly Transport $transport,
        mixed $body,
        string $recordsKey,
        string $method = 'GET',
        mixed $requestBody = null,
    ) {
        $this->recordsKey = $recordsKey;
        $this->method = strtoupper($method);
        if (!in_array($this->method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('unsupported HTTP method: ' . $method);
        }
        $this->requestBody = self::copyValue($requestBody);
        $this->records = self::extractRecords($body, $recordsKey);
        $this->pages = self::extractPages($body);
    }

    public function count(): int
    {
        return count($this->records);
    }

    public function size(): int
    {
        return count($this->records);
    }

    public function isEmpty(): bool
    {
        return $this->records === [];
    }

    /**
     * @return list<mixed>
     */
    public function toArray(): array
    {
        return $this->records;
    }

    /**
     * @return \Traversable<int, mixed>
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->records);
    }

    public function hasNextPage(): bool
    {
        return $this->nextLink() !== null;
    }

    public function nextPage(): ?self
    {
        $link = $this->nextLink();
        if ($link === null) {
            return null;
        }

        return $this->fetchPage($link);
    }

    /**
     * @return \Generator<int, mixed>
     */
    public function autoPagingIter(): \Generator
    {
        $page = $this;
        $seen = [];
        while (true) {
            foreach ($page->records as $record) {
                yield $record;
            }
            $link = $page->nextLink();
            if ($link === null || isset($seen[$link])) {
                return;
            }
            $seen[$link] = true;
            $page = $page->fetchPage($link);
        }
    }

    public function __toString(): string
    {
        return sprintf(
            '#<%s size=%d next_page=%s>',
            self::class,
            count($this->records),
            $this->hasNextPage() ? 'true' : 'false',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'size' => count($this->records),
            'next_page' => $this->hasNextPage(),
        ];
    }

    private function nextLink(): ?string
    {
        $link = $this->pages['next'] ?? null;

        return is_string($link) && $link !== '' ? $link : null;
    }

    private function fetchPage(string $link): self
    {
        $body = $this->transport->followLinkRaw(
            $link,
            $this->method,
            $this->requestBody,
            $this->recordsKey,
        );

        return new self(
            $this->transport,
            $body,
            $this->recordsKey,
            $this->method,
            $this->requestBody,
        );
    }

    /**
     * @return list<mixed>
     */
    private static function extractRecords(mixed $body, string $recordsKey): array
    {
        [$exists, $value] = self::lookup($body, $recordsKey);
        if (!$exists) {
            return [];
        }
        if ($body instanceof \stdClass) {
            if (!is_array($value)) {
                return [];
            }
        } elseif (!is_array($value) || !array_is_list($value)) {
            return [];
        }
        $plain = Response::plain($value);
        if (!is_array($plain)) {
            return [];
        }

        return array_values($plain);
    }

    /**
     * @return array<string, mixed>
     */
    private static function extractPages(mixed $body): array
    {
        $pages = self::extractObject($body, 'pages');
        if ($pages !== null) {
            return $pages;
        }
        $page = self::extractObject($body, 'page');
        if ($page !== null) {
            return $page;
        }

        return [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function extractObject(mixed $body, string $key): ?array
    {
        [$exists, $value] = self::lookup($body, $key);
        if (!$exists) {
            return null;
        }
        if ($body instanceof \stdClass) {
            if (!$value instanceof \stdClass) {
                return null;
            }
            $plain = Response::plain($value);
            if (is_array($plain)) {
                /** @var array<string, mixed> $plain */
                return $plain;
            }

            return [];
        }
        if (is_array($value) && ($value === [] || !array_is_list($value))) {
            $plain = Response::plain($value);
            if (is_array($plain)) {
                /** @var array<string, mixed> $plain */
                return $plain;
            }

            return [];
        }

        return null;
    }

    /**
     * @return array{0: bool, 1: mixed}
     */
    private static function lookup(mixed $body, string $key): array
    {
        if ($body instanceof \stdClass) {
            if (property_exists($body, $key)) {
                return [true, $body->{$key}];
            }

            return [false, null];
        }
        if (is_array($body) && ($body === [] || !array_is_list($body)) && array_key_exists($key, $body)) {
            return [true, $body[$key]];
        }

        return [false, null];
    }

    private static function copyValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $copy = new \stdClass();
            foreach (get_object_vars($value) as $key => $item) {
                $copy->{$key} = self::copyValue($item);
            }

            return $copy;
        }
        if (is_array($value)) {
            $copy = [];
            foreach ($value as $key => $item) {
                $copy[$key] = self::copyValue($item);
            }

            return $copy;
        }

        return $value;
    }
}
