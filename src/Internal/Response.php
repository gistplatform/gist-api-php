<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

final class Response
{
    public static function plain(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $result = [];
            foreach (get_object_vars($value) as $key => $item) {
                $result[(string) $key] = self::plain($item);
            }

            return $result;
        }

        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                $result[$key] = self::plain($item);
            }

            return $result;
        }

        return $value;
    }

    public static function unwrap(mixed $raw, ?string $envelope): mixed
    {
        if ($envelope !== null && $raw instanceof \stdClass && property_exists($raw, $envelope)) {
            return self::plain($raw->{$envelope});
        }

        return self::plain($raw);
    }

    public static function isErrorBody(mixed $raw, ?string $expect): bool
    {
        if ($expect === null || !$raw instanceof \stdClass || property_exists($raw, $expect)) {
            return false;
        }

        if (!property_exists($raw, 'errors')) {
            return false;
        }

        $errors = $raw->errors;
        if (is_string($errors)) {
            return trim($errors) !== '';
        }
        if (is_array($errors)) {
            return $errors !== [];
        }
        if ($errors instanceof \stdClass) {
            return get_object_vars($errors) !== [];
        }

        return false;
    }
}
