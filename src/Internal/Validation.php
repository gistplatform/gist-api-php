<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

use InvalidArgumentException;
use TypeError;

final class Validation
{
    public static function normalizeToken(#[\SensitiveParameter] mixed $value): string
    {
        if ($value === null) {
            throw new InvalidArgumentException('access_token is required');
        }
        if (!is_string($value)) {
            throw new TypeError('access_token must be a string');
        }

        $token = trim($value);
        $stripped = preg_replace('/^bearer\s+/i', '', $token, 1);
        $token = trim(is_string($stripped) ? $stripped : $token);
        if ($token === '') {
            throw new InvalidArgumentException('access_token is required');
        }
        if (preg_match('/^[\x21-\x7E]+$/D', $token) !== 1) {
            throw new InvalidArgumentException('access_token contains invalid characters');
        }

        return $token;
    }

    public static function normalizeBaseUrl(mixed $value): string
    {
        if (!is_string($value)) {
            throw new TypeError('base_url must be a string');
        }

        $url = rtrim($value, '/');
        $baseError = 'base_url must be an http(s) URL';
        $unsafeError = 'base_url must be an http(s) URL without credentials, query or fragment';
        if (
            $url === ''
            || preg_match('/[\x00-\x20\x7F]/', $url) === 1
            || str_contains($url, '\\')
            || !self::hasValidPercentEscapes($url)
        ) {
            throw new InvalidArgumentException($baseError);
        }
        if (str_contains($url, '?') || str_contains($url, '#')) {
            throw new InvalidArgumentException($unsafeError);
        }

        if (preg_match('~^([A-Za-z][A-Za-z0-9+.-]*)://([^/]*)(?:/.*)?$~D', $url, $matches) !== 1) {
            throw new InvalidArgumentException($baseError);
        }
        $scheme = strtolower($matches[1]);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException($baseError);
        }
        $authority = $matches[2];
        if (str_contains($authority, '@')) {
            throw new InvalidArgumentException($unsafeError);
        }
        self::validateAuthority($authority, $baseError);

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || $parts['host'] === '') {
            throw new InvalidArgumentException($baseError);
        }
        if (array_key_exists('user', $parts) || array_key_exists('pass', $parts)) {
            throw new InvalidArgumentException($unsafeError);
        }

        return $url;
    }

    public static function validateTimeout(string $name, mixed $value): float
    {
        if (is_bool($value) || (!is_int($value) && !is_float($value))) {
            throw new TypeError($name . ' must be a positive number');
        }
        $timeout = (float) $value;
        if (!is_finite($timeout) || $timeout <= 0.0) {
            throw new InvalidArgumentException($name . ' must be a positive number');
        }

        return $timeout;
    }

    public static function validateMaxRetries(mixed $value): int
    {
        if (!is_int($value)) {
            throw new TypeError('max_retries must be a non-negative integer');
        }
        if ($value < 0) {
            throw new InvalidArgumentException('max_retries must be a non-negative integer');
        }

        return $value;
    }

    public static function requireId(mixed $value, string $name = 'id'): string
    {
        if ($value === null) {
            throw new InvalidArgumentException($name . ' is required');
        }
        if (is_int($value)) {
            $text = (string) $value;
        } elseif (is_string($value)) {
            $text = $value;
        } else {
            throw new TypeError($name . ' must be a string or integer');
        }
        if (trim($text) === '') {
            throw new InvalidArgumentException($name . ' is required');
        }
        if ($text === '.' || $text === '..') {
            throw new InvalidArgumentException($name . ' is invalid');
        }

        return $text;
    }

    public static function requireNotBlank(string $name, mixed $value): mixed
    {
        if ($value === null) {
            throw new InvalidArgumentException($name . ' must not be blank');
        }
        if (!is_string($value) && !is_int($value)) {
            throw new TypeError($name . ' must be a string or integer');
        }
        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException($name . ' must not be blank');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $names
     * @return array<string, mixed>
     */
    public static function requireExactlyOne(array $values, array $names): array
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $values) && $values[$name] !== null) {
                self::requireNotBlank($name, $values[$name]);
            }
        }

        $provided = [];
        foreach ($names as $name) {
            if (array_key_exists($name, $values) && $values[$name] !== null) {
                $provided[$name] = $values[$name];
            }
        }
        if (count($provided) !== 1) {
            throw new InvalidArgumentException('pass exactly one of ' . implode(' or ', $names));
        }

        return $provided;
    }

    /**
     * @param array<array-key, mixed> $params
     * @param list<string> $names
     */
    public static function rejectLookupParams(array $params, array $names, string $instead): void
    {
        $given = [];
        foreach (array_keys($params) as $key) {
            $name = (string) $key;
            if (in_array($name, $names, true)) {
                $given[] = $name;
            }
        }
        if ($given !== []) {
            throw new InvalidArgumentException(
                implode(' and ', $given) . ' looks up one record; use ' . $instead
            );
        }
    }

    /**
     * @param mixed $attrs
     * @param array<array-key, mixed> $kwargs
     * @return array<string, mixed>
     */
    public static function attributes(mixed $attrs = null, array $kwargs = []): array
    {
        if ($attrs === null) {
            $result = [];
        } elseif (is_array($attrs)) {
            if ($attrs !== [] && array_is_list($attrs)) {
                throw new InvalidArgumentException('attributes must be an associative array');
            }
            $result = [];
            foreach ($attrs as $key => $value) {
                $result[(string) $key] = $value;
            }
        } else {
            throw new TypeError('attributes must be an associative array');
        }

        foreach ($kwargs as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $forced
     * @return array<string, mixed>
     */
    public static function mergeForced(array $body, array $forced): array
    {
        $result = $body;
        foreach ($forced as $key => $value) {
            $result[$key] = $value;
        }

        return $result;
    }

    public static function formEncode(string $value): string
    {
        $encoded = '';
        $length = strlen($value);
        for ($index = 0; $index < $length; $index++) {
            $character = $value[$index];
            $byte = ord($character);
            if (
                ($byte >= 0x30 && $byte <= 0x39)
                || ($byte >= 0x41 && $byte <= 0x5A)
                || ($byte >= 0x61 && $byte <= 0x7A)
                || $character === '*'
                || $character === '-'
                || $character === '.'
                || $character === '_'
            ) {
                $encoded .= $character;
            } elseif ($byte === 0x20) {
                $encoded .= '+';
            } else {
                $encoded .= sprintf('%%%02X', $byte);
            }
        }

        return $encoded;
    }

    public static function encodePathSegment(string $value): string
    {
        return str_replace(['+', '.'], ['%20', '%2E'], self::formEncode($value));
    }

    public static function path(mixed ...$segments): string
    {
        $encoded = [];
        foreach ($segments as $segment) {
            if (!is_string($segment) && !is_int($segment)) {
                throw new TypeError('path segments must be strings or integers');
            }
            $encoded[] = self::encodePathSegment((string) $segment);
        }

        return '/' . implode('/', $encoded);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public static function encodeQuery(?array $query): ?string
    {
        if ($query === null) {
            return null;
        }

        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            $encodedKey = self::formEncode((string) $key);
            $items = is_array($value) ? array_values($value) : [$value];
            foreach ($items as $item) {
                if ($item === null) {
                    continue;
                }
                $pairs[] = $encodedKey . '=' . self::formEncode(self::queryValue($item));
            }
        }

        return $pairs === [] ? null : implode('&', $pairs);
    }

    /**
     * @param array<array-key, mixed>|null $query
     */
    public static function appendQuery(string $path, ?array $query): string
    {
        $encoded = self::encodeQuery($query);
        if ($encoded === null) {
            return $path;
        }
        $separator = str_contains($path, '?') ? '&' : '?';

        return $path . $separator . $encoded;
    }

    private static function queryValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw new TypeError('query values must be strings, numbers, booleans or arrays');
    }

    private static function hasValidPercentEscapes(string $value): bool
    {
        return preg_match('/%(?![0-9A-Fa-f]{2})/', $value) !== 1;
    }

    private static function validateAuthority(string $authority, string $error): void
    {
        if ($authority === '') {
            throw new InvalidArgumentException($error);
        }
        if ($authority[0] === '[') {
            $closing = strpos($authority, ']');
            if ($closing === false || $closing <= 1) {
                throw new InvalidArgumentException($error);
            }
            $remainder = substr($authority, $closing + 1);
            if ($remainder === '') {
                return;
            }
            if ($remainder[0] !== ':') {
                throw new InvalidArgumentException($error);
            }
            self::validatePort(substr($remainder, 1), $error);

            return;
        }
        if (substr_count($authority, ':') > 1) {
            throw new InvalidArgumentException($error);
        }
        if (str_contains($authority, ':')) {
            [$host, $port] = explode(':', $authority, 2);
            if ($host === '') {
                throw new InvalidArgumentException($error);
            }
            self::validatePort($port, $error);

            return;
        }
    }

    private static function validatePort(string $port, string $error): void
    {
        if ($port === '' || preg_match('/^[0-9]+$/D', $port) !== 1) {
            throw new InvalidArgumentException($error);
        }
        $number = (int) $port;
        if ($number < 1 || $number > 65535) {
            throw new InvalidArgumentException($error);
        }
    }
}
