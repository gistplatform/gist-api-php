<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

use RuntimeException;

final class Contract
{
    /**
     * @return array{operations: list<string>, cases: list<string>, sha256: string}
     */
    public static function parseFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Contract file not found: ' . $path);
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Contract file could not be read: ' . $path);
        }

        return self::parse($contents);
    }

    /**
     * @return array{operations: list<string>, cases: list<string>, sha256: string}
     */
    public static function parse(string $contents): array
    {
        $operations = self::sectionRows(
            $contents,
            'Operation inventory',
            [],
            static fn (string $first): bool => preg_match('/^(?:[a-z][a-z0-9_]*\.)+[a-z][a-z0-9_]*$/', $first) === 1
        );
        $cases = self::sectionRows(
            $contents,
            'Named behavioural cases',
            ['Shared client cases', 'Resource cases'],
            static fn (string $first): bool => preg_match('/^(?:CORE|RES)-\d{3}$/', $first) === 1
        );

        return [
            'operations' => $operations,
            'cases' => $cases,
            'sha256' => hash('sha256', $contents),
        ];
    }

    /**
     * @param list<string> $childHeadings
     * @param callable(string): bool $matches
     * @return list<string>
     */
    private static function sectionRows(
        string $markdown,
        string $heading,
        array $childHeadings,
        callable $matches
    ): array {
        if (preg_match('/^## ' . preg_quote($heading, '/') . '[ \t]*$/m', $markdown, $match, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Contract section not found: ' . $heading);
        }
        $start = $match[0][1] + strlen($match[0][0]);
        $rest = substr($markdown, $start);
        $section = $rest;
        $offset = 0;
        while (preg_match('/^## ([^\r\n]+)$/m', $rest, $nextMatch, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $nextHeading = trim($nextMatch[1][0]);
            $nextOffset = $nextMatch[0][1];
            if (!in_array($nextHeading, $childHeadings, true)) {
                $section = substr($rest, 0, $nextOffset);
                break;
            }
            $offset = $nextOffset + strlen($nextMatch[0][0]);
        }

        $rows = [];
        foreach (preg_split('/\R/', $section) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] !== '|') {
                continue;
            }
            if (preg_match('/^\|\s*([^|]*?)\s*\|/', $line, $cell) !== 1) {
                continue;
            }
            $first = trim($cell[1]);
            if ($matches($first)) {
                $rows[] = $first;
            }
        }

        return $rows;
    }
}
