<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

use ReflectionMethod;
use ReflectionProperty;
use Throwable;

final class Checker
{
    /** @var array<string, bool> */
    private static array $autoloaders = [];

    /**
     * @param array{
     *     operations: list<string>,
     *     cases: list<string>,
     *     operation_tests: array<string, list<string>>,
     *     contract_sha256: ?string
     * } $manifest
     * @param array{operations: list<string>, cases: list<string>, sha256: string}|null $contract
     * @return array{
     *     ok: bool,
     *     operations: list<string>,
     *     cases: list<string>,
     *     callable_operations: int,
     *     covered_operations: int,
     *     covered_cases: int,
     *     missing_operations: array<string, string>,
     *     untested_operations: list<string>,
     *     missing_cases: list<string>,
     *     stale_test_ids: array<string, list<string>>,
     *     manifest_drift: list<string>,
     *     mapping_errors: list<string>
     * }
     */
    public static function check(string $root, array $manifest, ?array $contract, JunitReport $junit): array
    {
        $operations = $manifest['operations'];
        $cases = $manifest['cases'];
        $manifestDrift = $contract === null ? [] : self::manifestDrift($manifest, $contract);
        if ($contract !== null) {
            $duplicateOperations = self::duplicates($contract['operations']);
            if ($duplicateOperations !== []) {
                $manifestDrift[] = 'Contract operation inventory contains duplicates: ' . implode(', ', $duplicateOperations);
            }
            $duplicateCases = self::duplicates($contract['cases']);
            if ($duplicateCases !== []) {
                $manifestDrift[] = 'Contract named cases contain duplicates: ' . implode(', ', $duplicateCases);
            }
        }

        $missingOperations = self::discoverOperations($root, $operations);
        $callable = array_fill_keys(array_values(array_diff($operations, array_keys($missingOperations))), true);

        $executed = array_values(array_filter($junit->testcases, static fn (array $testcase): bool => $testcase['executed']));
        $staleTestIds = self::staleTestIds($junit->testcases, $cases);
        $coveredCases = [];
        foreach ($executed as $testcase) {
            $caseId = self::caseIdFromTestName($testcase['baseName']);
            if ($caseId !== null && in_array($caseId, $cases, true)) {
                $coveredCases[$caseId] = true;
            }
        }
        $missingCases = array_values(array_filter($cases, static fn (string $caseId): bool => !isset($coveredCases[$caseId])));

        $mappingErrors = [];
        $explicitCovered = [];
        foreach ($manifest['operation_tests'] as $operation => $testNames) {
            if (!in_array($operation, $operations, true)) {
                $mappingErrors[] = 'operation_tests maps unknown operation "' . $operation . '"';
                continue;
            }
            foreach ($testNames as $testName) {
                if (!self::testReferenceExecuted($testName, $executed)) {
                    $mappingErrors[] = sprintf(
                        'operation_tests[%s] references test "%s" that is not executed',
                        $operation,
                        $testName
                    );
                    continue;
                }
                $explicitCovered[$operation] = true;
            }
        }

        $staticallyReferenced = [];
        foreach ($executed as $testcase) {
            $file = $testcase['file'];
            if ($file === null || $file === '') {
                continue;
            }
            $resolved = self::resolveTestFile($file, $root);
            if ($resolved === null) {
                continue;
            }
            foreach (TestCallScanner::findOperationsInFileMethod($resolved, $testcase['baseName'], $operations) as $operation => $_) {
                $staticallyReferenced[$operation] = true;
            }
        }

        $untestedOperations = [];
        $coveredCount = 0;
        foreach ($operations as $operation) {
            $tested = isset($staticallyReferenced[$operation]) || isset($explicitCovered[$operation]);
            if ($tested && isset($callable[$operation])) {
                $coveredCount++;
            }
            if (isset($callable[$operation]) && !$tested) {
                $untestedOperations[] = $operation;
            }
        }

        $ok = $missingOperations === []
            && $untestedOperations === []
            && $missingCases === []
            && $staleTestIds === []
            && $manifestDrift === []
            && $mappingErrors === [];

        return [
            'ok' => $ok,
            'operations' => $operations,
            'cases' => $cases,
            'callable_operations' => count($callable),
            'covered_operations' => $coveredCount,
            'covered_cases' => count($coveredCases),
            'missing_operations' => $missingOperations,
            'untested_operations' => $untestedOperations,
            'missing_cases' => $missingCases,
            'stale_test_ids' => $staleTestIds,
            'manifest_drift' => $manifestDrift,
            'mapping_errors' => $mappingErrors,
        ];
    }

    /**
     * @param array{
     *     ok: bool,
     *     operations: list<string>,
     *     cases: list<string>,
     *     callable_operations: int,
     *     covered_operations: int,
     *     covered_cases: int,
     *     missing_operations: array<string, string>,
     *     untested_operations: list<string>,
     *     missing_cases: list<string>,
     *     stale_test_ids: array<string, list<string>>,
     *     manifest_drift: list<string>,
     *     mapping_errors: list<string>
     * } $result
     */
    public static function render(array $result): string
    {
        $lines = [];
        $status = $result['ok'] ? 'Parity check passed' : 'Parity check failed';
        $lines[] = sprintf(
            '%s: %d/%d operations callable, %d/%d operations covered (callable and exercised), %d/%d cases covered.',
            $status,
            $result['callable_operations'],
            count($result['operations']),
            $result['covered_operations'],
            count($result['operations']),
            $result['covered_cases'],
            count($result['cases'])
        );
        $lines[] = sprintf(
            'Gaps: %d missing callable operations, %d untested callable operations, %d missing cases, %d stale test IDs, %d manifest drift issues, %d operation mapping errors.',
            count($result['missing_operations']),
            count($result['untested_operations']),
            count($result['missing_cases']),
            count($result['stale_test_ids']),
            count($result['manifest_drift']),
            count($result['mapping_errors'])
        );

        if ($result['missing_operations'] !== []) {
            $lines[] = sprintf('Missing callable operations (%d):', count($result['missing_operations']));
            foreach ($result['missing_operations'] as $operation => $reason) {
                $lines[] = '  ' . $operation . ': ' . $reason;
            }
        }
        if ($result['untested_operations'] !== []) {
            $lines[] = sprintf('Untested callable operations (%d):', count($result['untested_operations']));
            foreach ($result['untested_operations'] as $operation) {
                $lines[] = '  ' . $operation;
            }
        }
        if ($result['missing_cases'] !== []) {
            $lines[] = sprintf('Missing executed cases (%d):', count($result['missing_cases']));
            foreach ($result['missing_cases'] as $caseId) {
                $lines[] = '  ' . $caseId;
            }
        }
        if ($result['stale_test_ids'] !== []) {
            $lines[] = sprintf('Stale test IDs (%d):', count($result['stale_test_ids']));
            foreach ($result['stale_test_ids'] as $caseId => $testNames) {
                $lines[] = '  ' . $caseId . ': ' . implode(', ', $testNames);
            }
        }
        if ($result['manifest_drift'] !== []) {
            $lines[] = sprintf('Manifest drift (%d):', count($result['manifest_drift']));
            foreach ($result['manifest_drift'] as $issue) {
                $lines[] = '  ' . $issue;
            }
        }
        if ($result['mapping_errors'] !== []) {
            $lines[] = sprintf('Operation mapping errors (%d):', count($result['mapping_errors']));
            foreach ($result['mapping_errors'] as $issue) {
                $lines[] = '  ' . $issue;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array{
     *     operations: list<string>,
     *     cases: list<string>,
     *     operation_tests: array<string, list<string>>,
     *     contract_sha256: ?string
     * } $manifest
     * @param array{operations: list<string>, cases: list<string>, sha256: string} $contract
     * @return list<string>
     */
    private static function manifestDrift(array $manifest, array $contract): array
    {
        $issues = [];
        $missingOperations = array_values(array_diff($contract['operations'], $manifest['operations']));
        if ($missingOperations !== []) {
            $issues[] = 'Contract operations missing from manifest: ' . implode(', ', $missingOperations);
        }
        $staleOperations = array_values(array_diff($manifest['operations'], $contract['operations']));
        if ($staleOperations !== []) {
            $issues[] = 'Stale manifest operations not in contract: ' . implode(', ', $staleOperations);
        }
        $missingCases = array_values(array_diff($contract['cases'], $manifest['cases']));
        if ($missingCases !== []) {
            $issues[] = 'Contract cases missing from manifest: ' . implode(', ', $missingCases);
        }
        $staleCases = array_values(array_diff($manifest['cases'], $contract['cases']));
        if ($staleCases !== []) {
            $issues[] = 'Stale manifest case IDs not in contract: ' . implode(', ', $staleCases);
        }
        if ($manifest['contract_sha256'] !== $contract['sha256']) {
            $issues[] = 'Manifest contract_sha256 is stale; regenerate it from the contract';
        }

        return $issues;
    }

    /**
     * @param list<string> $operations
     * @return array<string, string> operation => reason
     */
    private static function discoverOperations(string $root, array $operations): array
    {
        self::registerAutoloader($root);
        try {
            $client = new \Gist\Api\Client('parity-local-probe');
        } catch (Throwable $exception) {
            $missing = [];
            foreach ($operations as $operation) {
                $missing[$operation] = 'Client unavailable: ' . $exception->getMessage();
            }
            return $missing;
        }
        if (!is_object($client)) {
            $missing = [];
            foreach ($operations as $operation) {
                $missing[$operation] = 'Client is not an object';
            }
            return $missing;
        }

        $resourceCache = [];
        $missing = [];
        foreach ($operations as $operation) {
            $reason = self::operationMissingReason($client, $operation, $resourceCache);
            if ($reason !== null) {
                $missing[$operation] = $reason;
            }
        }

        return $missing;
    }

    /**
     * @param array<string, array{0: ?object, 1: ?string}> $resourceCache
     */
    private static function operationMissingReason(object $client, string $operation, array &$resourceCache): ?string
    {
        $parts = explode('.', $operation);
        if (count($parts) === 2 && $parts[0] === 'client') {
            return self::methodMissingReason($client, self::camel($parts[1]));
        }
        if (count($parts) === 2) {
            [$resource, $reason] = self::resource($client, [self::camel($parts[0])], $resourceCache);
            if ($resource === null) {
                return $reason;
            }
            return self::methodMissingReason($resource, self::camel($parts[1]));
        }
        if (count($parts) === 3 && $parts[0] === 'ecommerce') {
            [$resource, $reason] = self::resource(
                $client,
                ['ecommerce', self::camel($parts[1])],
                $resourceCache
            );
            if ($resource === null) {
                return $reason;
            }
            return self::methodMissingReason($resource, self::camel($parts[2]));
        }

        return 'unsupported operation name';
    }

    /**
     * @param list<string> $readers
     * @param array<string, array{0: ?object, 1: ?string}> $cache
     * @return array{0: ?object, 1: ?string}
     */
    private static function resource(object $client, array $readers, array &$cache): array
    {
        $key = implode('.', $readers);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $object = $client;
        $traversed = [];
        foreach ($readers as $reader) {
            $traversed[] = $reader;
            $stepKey = implode('.', $traversed);
            if (!array_key_exists($stepKey, $cache)) {
                $result = self::readReader($object, $reader);
                if ($result['ok']) {
                    if (!is_object($result['value'])) {
                        $cache[$stepKey] = [null, 'resource reader "' . $reader . '" did not return an object'];
                    } else {
                        $cache[$stepKey] = [$result['value'], null];
                    }
                } else {
                    $cache[$stepKey] = [null, $result['reason']];
                }
            }
            $next = $cache[$stepKey][0];
            if ($next === null) {
                return $cache[$key] = $cache[$stepKey];
            }
            $object = $next;
        }

        return $cache[$key] = [$object, null];
    }

    /**
     * @return array{ok: bool, value?: mixed, reason?: string}
     */
    private static function readReader(object $object, string $reader): array
    {
        try {
            if (property_exists($object, $reader)) {
                $property = new ReflectionProperty($object, $reader);
                if ($property->isPublic()) {
                    return ['ok' => true, 'value' => $object->{$reader}];
                }
            }
            if (method_exists($object, '__get')) {
                return ['ok' => true, 'value' => $object->{$reader}];
            }
            if (method_exists($object, $reader)) {
                $method = new ReflectionMethod($object, $reader);
                if ($method->isPublic() && !$method->isStatic() && $method->getNumberOfRequiredParameters() === 0) {
                    return ['ok' => true, 'value' => $object->{$reader}()];
                }
            }
        } catch (Throwable $exception) {
            return ['ok' => false, 'reason' => $exception->getMessage()];
        }

        return [
            'ok' => false,
            'reason' => sprintf('resource reader "%s" is not available on %s', $reader, get_class($object)),
        ];
    }

    private static function methodMissingReason(object $object, string $method): ?string
    {
        if (!method_exists($object, $method)) {
            return sprintf('method %s::%s() is missing', get_class($object), $method);
        }
        try {
            $reflection = new ReflectionMethod($object, $method);
        } catch (Throwable $exception) {
            return sprintf('method %s::%s() is not callable: %s', get_class($object), $method, $exception->getMessage());
        }
        if (!$reflection->isPublic()) {
            return sprintf('method %s::%s() is not public', get_class($object), $method);
        }
        if ($reflection->isStatic()) {
            return sprintf('method %s::%s() is static, not an instance operation', get_class($object), $method);
        }

        return null;
    }

    private static function registerAutoloader(string $root): void
    {
        $root = rtrim($root, '/');
        if (isset(self::$autoloaders[$root])) {
            return;
        }
        self::$autoloaders[$root] = true;
        spl_autoload_register(static function (string $class) use ($root): void {
            $prefix = 'Gist\\Api\\';
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $file = $root . '/src/' . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    /**
     * @param list<array{name: string, baseName: string, class: ?string, file: ?string, executed: bool}> $testcases
     * @param list<string> $cases
     * @return array<string, list<string>>
     */
    private static function staleTestIds(array $testcases, array $cases): array
    {
        $expected = array_fill_keys($cases, true);
        $stale = [];
        foreach ($testcases as $testcase) {
            $caseId = self::caseIdFromTestName($testcase['baseName']);
            if ($caseId === null || isset($expected[$caseId])) {
                continue;
            }
            $stale[$caseId][] = $testcase['name'];
        }
        foreach ($stale as $caseId => $names) {
            $stale[$caseId] = array_values(array_unique($names));
        }

        return $stale;
    }

    private static function caseIdFromTestName(string $name): ?string
    {
        if (preg_match('/^test(CORE|RES)_(\d{3})(?:_|$)/', $name, $match) !== 1) {
            return null;
        }

        return $match[1] . '-' . $match[2];
    }

    /**
     * @param list<array{name: string, baseName: string, class: ?string, file: ?string, executed: bool}> $executed
     */
    private static function testReferenceExecuted(string $reference, array $executed): bool
    {
        if (str_contains($reference, '::')) {
            [$class, $method] = explode('::', $reference, 2);
            foreach ($executed as $testcase) {
                $classMatches = $testcase['class'] === $class;
                if (!$classMatches && $testcase['class'] !== null) {
                    $classParts = explode('\\', $testcase['class']);
                    $classMatches = end($classParts) === $class;
                }
                if ($classMatches
                    && ($testcase['baseName'] === $method || $testcase['name'] === $method)
                ) {
                    return true;
                }
            }
            return false;
        }
        foreach ($executed as $testcase) {
            if ($testcase['baseName'] === $reference || $testcase['name'] === $reference) {
                return true;
            }
        }

        return false;
    }

    private static function resolveTestFile(string $file, string $root): ?string
    {
        if (is_file($file)) {
            return $file;
        }
        if ($file !== '' && $file[0] !== '/' && is_file($root . '/' . $file)) {
            return $root . '/' . $file;
        }

        return null;
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function duplicates(array $values): array
    {
        $seen = [];
        $duplicates = [];
        foreach ($values as $value) {
            if (isset($seen[$value])) {
                $duplicates[$value] = true;
            }
            $seen[$value] = true;
        }

        return array_keys($duplicates);
    }

    private static function camel(string $snake): string
    {
        $parts = explode('_', $snake);
        $first = array_shift($parts);
        return $first . implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));
    }
}
