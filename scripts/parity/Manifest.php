<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

use JsonException;
use RuntimeException;

final class Manifest
{
    /**
     * @return array{
     *     operations: list<string>,
     *     cases: list<string>,
     *     operation_tests: array<string, list<string>>,
     *     contract_sha256: ?string
     * }
     */
    public static function parseFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Coverage manifest not found: ' . $path);
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Coverage manifest could not be read: ' . $path);
        }

        return self::parse($contents);
    }

    /**
     * @return array{
     *     operations: list<string>,
     *     cases: list<string>,
     *     operation_tests: array<string, list<string>>,
     *     contract_sha256: ?string
     * }
     */
    public static function parse(string $contents): array
    {
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Coverage manifest is not valid JSON: ' . $exception->getMessage());
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Coverage manifest must be a JSON object');
        }

        $operations = self::stringList($decoded['operations'] ?? null, 'operations');
        self::rejectDuplicates($operations, 'operations');
        $cases = self::stringList($decoded['cases'] ?? null, 'cases');
        self::rejectDuplicates($cases, 'cases');

        $rawMappings = $decoded['operation_tests'] ?? [];
        if (!is_array($rawMappings)) {
            throw new RuntimeException('Coverage manifest operation_tests must be an object');
        }
        $operationTests = [];
        foreach ($rawMappings as $operation => $names) {
            if (!is_string($operation) || $operation === '') {
                throw new RuntimeException('Coverage manifest operation_tests keys must be non-empty strings');
            }
            if (is_string($names)) {
                $names = [$names];
            }
            $operationTests[$operation] = self::stringList($names, 'operation_tests[' . $operation . ']');
        }

        $hash = $decoded['contract_sha256'] ?? null;
        if ($hash !== null && !is_string($hash)) {
            throw new RuntimeException('Coverage manifest contract_sha256 must be a string');
        }

        return [
            'operations' => $operations,
            'cases' => $cases,
            'operation_tests' => $operationTests,
            'contract_sha256' => $hash,
        ];
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException('Coverage manifest ' . $field . ' must be an array of strings');
        }
        $result = [];
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new RuntimeException('Coverage manifest ' . $field . ' must contain only non-empty strings');
            }
            $result[] = $item;
        }

        return $result;
    }

    /**
     * @param list<string> $values
     */
    private static function rejectDuplicates(array $values, string $field): void
    {
        $seen = [];
        $duplicates = [];
        foreach ($values as $value) {
            if (isset($seen[$value])) {
                $duplicates[$value] = true;
            }
            $seen[$value] = true;
        }
        if ($duplicates !== []) {
            throw new RuntimeException(
                'Coverage manifest ' . $field . ' contains duplicates: ' . implode(', ', array_keys($duplicates))
            );
        }
    }
}
