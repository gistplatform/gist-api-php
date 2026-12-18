<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

final class TestCallScanner
{
    /** @var array<string, array<string, string>> */
    private static array $methodCache = [];

    /**
     * @param list<string> $operations
     * @return array<string, true>
     */
    public static function findOperationsInFileMethod(string $file, string $methodName, array $operations): array
    {
        $methods = self::methodsForFile($file);
        if (!isset($methods[$methodName])) {
            return [];
        }
        $found = [];
        $visited = [];
        self::scanMethod($methodName, $methods, $operations, $found, $visited);

        return $found;
    }

    /**
     * @param array<string, string> $methods
     * @param list<string> $operations
     * @param array<string, true> $found
     * @param array<string, true> $visited
     */
    private static function scanMethod(
        string $method,
        array $methods,
        array $operations,
        array &$found,
        array &$visited
    ): void {
        if (isset($visited[$method])) {
            return;
        }
        $visited[$method] = true;
        $canonical = $methods[$method];
        foreach (self::findOperations($canonical, $operations) as $operation => $_) {
            $found[$operation] = true;
        }
        if (preg_match_all('/(?:\$this->|self::|static::|parent::)([A-Za-z_][A-Za-z0-9_]*)\(/', $canonical, $matches) > 0) {
            foreach ($matches[1] as $helper) {
                if (isset($methods[$helper]) && !str_starts_with($helper, 'test')) {
                    self::scanMethod($helper, $methods, $operations, $found, $visited);
                }
            }
        }
    }

    /**
     * @param list<string> $operations
     * @return array<string, true>
     */
    public static function findOperations(string $canonical, array $operations): array
    {
        $aliases = self::aliases($canonical);
        $found = [];
        foreach ($operations as $operation) {
            $parts = explode('.', $operation);
            if (count($parts) === 2 && $parts[0] === 'client') {
                $method = self::camel($parts[1]);
                if (preg_match('/(?:->|\?->)' . preg_quote($method, '/') . '\(/', $canonical) === 1) {
                    $found[$operation] = true;
                }
                continue;
            }

            if (count($parts) === 2) {
                $resource = self::camel($parts[0]);
                $method = self::camel($parts[1]);
                $pattern = '/(?:->|\?->)' . preg_quote($resource, '/') . '(?:\(\))?(?:->|\?->)'
                    . preg_quote($method, '/') . '\(/';
                if (preg_match($pattern, $canonical) === 1) {
                    $found[$operation] = true;
                    continue;
                }
                foreach ($aliases as $variable => $path) {
                    if ($path === $resource
                        && preg_match('/' . preg_quote($variable, '/') . '(?:->|\?->)' . preg_quote($method, '/') . '\(/', $canonical) === 1
                    ) {
                        $found[$operation] = true;
                        break;
                    }
                }
                continue;
            }

            if (count($parts) === 3 && $parts[0] === 'ecommerce') {
                $subresource = self::camel($parts[1]);
                $method = self::camel($parts[2]);
                $pattern = '/(?:->|\?->)ecommerce(?:\(\))?(?:->|\?->)'
                    . preg_quote($subresource, '/') . '(?:\(\))?(?:->|\?->)' . preg_quote($method, '/') . '\(/';
                if (preg_match($pattern, $canonical) === 1) {
                    $found[$operation] = true;
                    continue;
                }
                foreach ($aliases as $variable => $path) {
                    if ($path === 'ecommerce.' . $subresource
                        && preg_match('/' . preg_quote($variable, '/') . '(?:->|\?->)' . preg_quote($method, '/') . '\(/', $canonical) === 1
                    ) {
                        $found[$operation] = true;
                        break;
                    }
                    if ($path === 'ecommerce'
                        && preg_match(
                            '/' . preg_quote($variable, '/') . '(?:->|\?->)' . preg_quote($subresource, '/')
                            . '(?:\(\))?(?:->|\?->)' . preg_quote($method, '/') . '\(/',
                            $canonical
                        ) === 1
                    ) {
                        $found[$operation] = true;
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, string> variable name (with $) => resource path
     */
    private static function aliases(string $canonical): array
    {
        $aliases = [];
        if (preg_match_all('/(\$[A-Za-z_][A-Za-z0-9_]*)=([^;]*);/', $canonical, $matches, PREG_SET_ORDER) === false) {
            return [];
        }
        foreach ($matches as $match) {
            $variable = $match[1];
            $rhs = $match[2];
            if (preg_match('/(?:->|\?->)ecommerce(?:\(\))?(?:->|\?->)([A-Za-z_][A-Za-z0-9_]*)(?:\(\))?$/', $rhs, $sub) === 1) {
                $aliases[$variable] = 'ecommerce.' . $sub[1];
                continue;
            }
            if (preg_match('/(?:->|\?->)ecommerce(?:\(\))?$/', $rhs) === 1) {
                $aliases[$variable] = 'ecommerce';
                continue;
            }
            if (preg_match('/(?:->|\?->)([A-Za-z_][A-Za-z0-9_]*)(?:\(\))?$/', $rhs, $resource) === 1) {
                $aliases[$variable] = $resource[1];
            }
        }

        return $aliases;
    }

    /**
     * @return array<string, string>
     */
    private static function methodsForFile(string $file): array
    {
        if (isset(self::$methodCache[$file])) {
            return self::$methodCache[$file];
        }
        if (!is_file($file) || !is_readable($file)) {
            return self::$methodCache[$file] = [];
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            return self::$methodCache[$file] = [];
        }

        $tokens = token_get_all($contents);
        $count = count($tokens);
        $methods = [];
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $j++;
            }
            if ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                $name = $tokens[$j][1];
            } else {
                continue;
            }

            $k = $j + 1;
            while ($k < $count) {
                $candidate = $tokens[$k];
                if (is_array($candidate) && in_array($candidate[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $k++;
                    continue;
                }
                if ($candidate === '{' || $candidate === ';') {
                    break;
                }
                $k++;
            }
            if ($k >= $count || $tokens[$k] !== '{') {
                continue;
            }

            $depth = 0;
            $end = null;
            for ($m = $k; $m < $count; $m++) {
                $candidate = $tokens[$m];
                if ($candidate === '{' || (is_array($candidate) && in_array($candidate[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($candidate === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $m;
                        break;
                    }
                }
            }
            if ($end === null) {
                continue;
            }
            $body = array_slice($tokens, $k, $end - $k + 1);
            $methods[$name] = self::canonical($body);
            $i = $end;
        }

        return self::$methodCache[$file] = $methods;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function canonical(array $tokens): string
    {
        $out = '';
        $inDoubleString = false;
        $inBacktick = false;
        $inHeredoc = false;
        foreach ($tokens as $token) {
            if (is_array($token)) {
                [$id, $text] = $token;
                if ($id === T_START_HEREDOC) {
                    $inHeredoc = true;
                    continue;
                }
                if ($id === T_END_HEREDOC) {
                    $inHeredoc = false;
                    continue;
                }
                if ($inHeredoc) {
                    continue;
                }
                if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML, T_OPEN_TAG, T_CLOSE_TAG, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    continue;
                }
                if ($inDoubleString || $inBacktick) {
                    continue;
                }
                if ($id === T_OBJECT_OPERATOR) {
                    $out .= '->';
                    continue;
                }
                if ($id === T_NULLSAFE_OBJECT_OPERATOR) {
                    $out .= '?->';
                    continue;
                }
                if ($id === T_DOUBLE_COLON) {
                    $out .= '::';
                    continue;
                }
                $out .= $text;
                continue;
            }
            if ($token === '"') {
                $inDoubleString = !$inDoubleString;
                continue;
            }
            if ($token === '`') {
                $inBacktick = !$inBacktick;
                continue;
            }
            if ($inDoubleString || $inBacktick) {
                continue;
            }
            $out .= $token;
        }

        return $out;
    }

    private static function camel(string $snake): string
    {
        $parts = explode('_', $snake);
        $first = array_shift($parts);
        return $first . implode('', array_map(static fn (string $part): string => ucfirst($part), $parts));
    }
}
