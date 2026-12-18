<?php

declare(strict_types=1);

namespace Gist\Api\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class PackageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__);
    }

    public function testComposerDeclaresLibraryMetadataAndRuntimeConstraints(): void
    {
        $composer = $this->readJson('composer.json');

        self::assertSame('gistplatform/gist-api', $composer['name'] ?? null);
        self::assertSame('library', $composer['type'] ?? null);
        self::assertContains('MIT', (array) ($composer['license'] ?? []));
        self::assertArrayNotHasKey('version', $composer);

        $require = $composer['require'] ?? null;
        self::assertIsArray($require);
        ksort($require);
        self::assertSame(['ext-curl' => '*', 'php' => '>=8.1'], $require);
    }

    public function testComposerDeclaresDevelopmentTooling(): void
    {
        $composer = $this->readJson('composer.json');
        $requireDev = $composer['require-dev'] ?? null;

        self::assertIsArray($requireDev);
        self::assertArrayHasKey('phpunit/phpunit', $requireDev);
        self::assertArrayHasKey('phpstan/phpstan', $requireDev);
    }

    public function testLicenseIsMitForGist2022(): void
    {
        $license = file_get_contents($this->root . '/LICENSE');
        self::assertIsString($license);
        self::assertStringStartsWith("MIT License\n", $license);
        self::assertMatchesRegularExpression('/^Copyright \(c\) 2022 Gist\b/m', $license);
        self::assertStringContainsString('Permission is hereby granted, free of charge', $license);
        self::assertStringContainsString('THE SOFTWARE IS PROVIDED "AS IS"', $license);
    }

    public function testComposerAutoloadResolvesPublicAndTestClassesInTemporaryFixture(): void
    {
        $fixture = sys_get_temp_dir() . '/gist-api-php-autoload-' . bin2hex(random_bytes(8));

        mkdir($fixture . '/src', 0777, true);
        mkdir($fixture . '/tests', 0777, true);

        try {
            self::assertTrue(copy($this->root . '/composer.json', $fixture . '/composer.json'));
            file_put_contents(
                $fixture . '/src/PackageProbe.php',
                "<?php\n\ndeclare(strict_types=1);\n\nnamespace Gist\\Api;\n\nfinal class PackageProbe\n{\n}\n"
            );
            file_put_contents(
                $fixture . '/tests/PackageProbeTest.php',
                "<?php\n\ndeclare(strict_types=1);\n\nnamespace Gist\\Api\\Tests;\n\nfinal class PackageProbeTest\n{\n}\n"
            );

            $this->dumpAutoload($fixture);
            require $fixture . '/vendor/autoload.php';

            self::assertTrue(class_exists('Gist\\Api\\PackageProbe'));
            self::assertTrue(class_exists('Gist\\Api\\Tests\\PackageProbeTest'));
        } finally {
            $this->removeDirectory($fixture);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        $contents = file_get_contents($this->root . '/' . $path);
        self::assertIsString($contents, $path . ' should be readable');

        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    private function dumpAutoload(string $fixture): void
    {
        $command = ['composer', 'dump-autoload', '--dev', '--no-interaction', '--no-plugins', '--working-dir=' . $fixture];
        $pipes = [];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $fixture
        );
        self::assertIsResource($process, 'composer must be available on PATH');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, "composer dump-autoload failed:\n" . $stdout . $stderr);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
