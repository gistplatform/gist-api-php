<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

use DOMDocument;
use DOMElement;
use RuntimeException;

final class JunitReport
{
    /**
     * @param list<array{
     *     name: string,
     *     baseName: string,
     *     class: ?string,
     *     file: ?string,
     *     executed: bool
     * }> $testcases
     */
    public function __construct(public readonly array $testcases)
    {
    }

    public static function parseFile(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(
                'JUnit report not found: ' . $path . ' (run vendor/bin/phpunit --log-junit build/junit.xml)'
            );
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('JUnit report could not be read: ' . $path);
        }

        return self::parse($contents);
    }

    public static function parse(string $xml): self
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            throw new RuntimeException('JUnit report is not valid XML');
        }

        $testcases = [];
        foreach ($document->getElementsByTagName('testcase') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $name = $node->getAttribute('name');
            $baseName = preg_replace('/\s+with data set\b.*$/s', '', $name) ?? $name;
            $class = $node->getAttribute('class');
            $file = $node->getAttribute('file');
            $executed = true;
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->localName, ['skipped', 'failure', 'error'], true)) {
                    $executed = false;
                    break;
                }
            }
            if ($node->hasAttribute('skipped')) {
                $skippedValue = strtolower(trim($node->getAttribute('skipped')));
                if ($skippedValue !== '' && $skippedValue !== '0' && $skippedValue !== 'false') {
                    $executed = false;
                }
            }
            if ($executed && $node->hasAttribute('assertions')) {
                $assertions = trim($node->getAttribute('assertions'));
                if ($assertions !== '' && is_numeric($assertions) && (int) $assertions <= 0) {
                    $executed = false;
                }
            }
            $testcases[] = [
                'name' => $name,
                'baseName' => $baseName,
                'class' => $class === '' ? null : $class,
                'file' => $file === '' ? null : $file,
                'executed' => $executed,
            ];
        }

        return new self($testcases);
    }
}
