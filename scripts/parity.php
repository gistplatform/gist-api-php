<?php

declare(strict_types=1);

namespace Gist\Api\Parity;

require_once __DIR__ . '/parity/Contract.php';
require_once __DIR__ . '/parity/Manifest.php';
require_once __DIR__ . '/parity/JunitReport.php';
require_once __DIR__ . '/parity/TestCallScanner.php';
require_once __DIR__ . '/parity/Checker.php';

function parityUsage(): string
{
    return <<<'TEXT'
Usage: php scripts/parity.php [contract.md] [--junit=PATH] [--manifest=PATH] [--root=PATH]

Checks the SDK's callable operations and executed PHPUnit cases against the
checked coverage manifest. Pass a contract path to also verify the manifest
against docs/sdk/contract.md. Pass --junit to use a PHPUnit JUnit report
(default: build/junit.xml).
TEXT;
}

$arguments = array_slice($argv, 1);
$contractPath = null;
$junitPath = null;
$manifestPath = null;
$root = dirname(__DIR__);

for ($i = 0; $i < count($arguments); $i++) {
    $argument = $arguments[$i];
    if ($argument === '--help' || $argument === '-h') {
        echo parityUsage() . "\n";
        exit(0);
    }
    if (str_starts_with($argument, '--junit=')) {
        $junitPath = substr($argument, strlen('--junit='));
        continue;
    }
    if ($argument === '--junit') {
        $i++;
        if (!isset($arguments[$i])) {
            fwrite(STDERR, "Parity check failed: --junit requires a path\n");
            exit(1);
        }
        $junitPath = $arguments[$i];
        continue;
    }
    if (str_starts_with($argument, '--manifest=')) {
        $manifestPath = substr($argument, strlen('--manifest='));
        continue;
    }
    if ($argument === '--manifest') {
        $i++;
        if (!isset($arguments[$i])) {
            fwrite(STDERR, "Parity check failed: --manifest requires a path\n");
            exit(1);
        }
        $manifestPath = $arguments[$i];
        continue;
    }
    if (str_starts_with($argument, '--root=')) {
        $root = substr($argument, strlen('--root='));
        continue;
    }
    if ($argument === '--root') {
        $i++;
        if (!isset($arguments[$i])) {
            fwrite(STDERR, "Parity check failed: --root requires a path\n");
            exit(1);
        }
        $root = $arguments[$i];
        continue;
    }
    if (str_starts_with($argument, '-')) {
        fwrite(STDERR, 'Parity check failed: unknown option ' . $argument . "\n");
        fwrite(STDERR, parityUsage() . "\n");
        exit(1);
    }
    if ($contractPath !== null) {
        fwrite(STDERR, "Parity check failed: multiple contract paths given\n");
        exit(1);
    }
    $contractPath = $argument;
}

$root = rtrim($root, '/');
if ($root === '') {
    $root = '/';
}
$junitPath ??= $root . '/build/junit.xml';
$manifestPath ??= $root . '/scripts/parity/manifest.json';

try {
    if (!is_dir($root)) {
        throw new \RuntimeException('SDK root directory not found: ' . $root);
    }
    $manifest = Manifest::parseFile($manifestPath);
    $contract = $contractPath === null ? null : Contract::parseFile($contractPath);
    $junit = JunitReport::parseFile($junitPath);
    $result = Checker::check($root, $manifest, $contract, $junit);
} catch (\Throwable $exception) {
    fwrite(STDERR, 'Parity check failed: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo Checker::render($result);
exit($result['ok'] ? 0 : 1);
