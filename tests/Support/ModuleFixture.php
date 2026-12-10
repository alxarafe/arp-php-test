<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class ModuleFixture
{
    public readonly string $directory;

    public function __construct()
    {
        $this->directory = sys_get_temp_dir() . '/arp-php-test-modules-' . bin2hex(random_bytes(8));
        if (!mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException("Cannot create fixture directory: {$this->directory}");
        }
    }

    /**
     * @param list<string> $dependencies
     * @param list<string>|null $dictionaries
     * @param array{physical?: list<string>, logical?: list<string>, projections?: list<string>}|null $cds
     * @param list<array{physical: string, table: string}>|null $observations
     * @param list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>|null $readTargets
     */
    public static function manifest(
        string $id,
        array $dependencies = [],
        string $version = '1.0.0',
        string $entrypoint = 'bootstrap.php',
        ?array $dictionaries = null,
        ?array $cds = null,
        ?array $observations = null,
        ?array $readTargets = null,
    ): string {
        $manifest = "id: {$id}\n"
            . "name: Fixture {$id}\n"
            . "version: {$version}\n"
            . "entrypoint: {$entrypoint}\n";
        if ($dependencies === []) {
            $manifest .= "dependencies: []\n";
        } else {
            $manifest .= "dependencies:\n";
            foreach ($dependencies as $dependency) {
                $manifest .= "  - {$dependency}\n";
            }
        }
        $arp = [];
        if ($dictionaries !== null) {
            if ($dictionaries === []) {
                $arp[] = "  dictionaries: []";
            } else {
                $arp[] = "  dictionaries:";
                foreach ($dictionaries as $dictionary) {
                    $arp[] = "    - {$dictionary}";
                }
            }
        }
        if ($cds !== null || $observations !== null) {
            $arp[] = "  cds:";
            foreach (['physical', 'logical', 'projections'] as $kind) {
                $paths = $cds[$kind] ?? [];
                if ($paths === []) {
                    $arp[] = "    {$kind}: []";
                    continue;
                }
                $arp[] = "    {$kind}:";
                foreach ($paths as $path) {
                    $arp[] = "      - {$path}";
                }
            }
            if ($observations === null) {
                $arp[] = "    observations: []";
            } else {
                $arp[] = "    observations:";
                foreach ($observations as $observation) {
                    $arp[] = "      - physical: {$observation['physical']}";
                    $arp[] = "        table: {$observation['table']}";
                }
            }
        }
        if ($readTargets !== null) {
            if ($readTargets === []) {
                $arp[] = "  read:";
                $arp[] = "    targets: []";
            } else {
                $arp[] = "  read:";
                $arp[] = "    targets:";
                foreach ($readTargets as $target) {
                    $arp[] = "      - id: {$target['id']}";
                    $arp[] = "        projection: {$target['projection']}";
                    $arp[] = "        fields:";
                    foreach ($target['fields'] as $field) {
                        $arp[] = "          - {$field}";
                    }
                    $arp[] = "        operations:";
                    foreach ($target['operations'] as $operation) {
                        $arp[] = "          - {$operation}";
                    }
                    $arp[] = "        defaultLimit: {$target['defaultLimit']}";
                    $arp[] = "        maxLimit: {$target['maxLimit']}";
                }
            }
        }
        if ($arp !== []) {
            $manifest .= "arp:\n" . implode("\n", $arp) . "\n";
        }
        return $manifest;
    }

    public function addModule(string $id, string $manifest, ?string $bootstrap = null): void
    {
        $directory = $this->directory . '/' . $id;
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create module directory: {$directory}");
        }
        $this->write($id, 'module.yaml', $manifest);
        if ($bootstrap !== null) {
            $this->write($id, 'bootstrap.php', $bootstrap);
        }
    }

    public function write(string $moduleId, string $relativePath, string $contents): void
    {
        $path = $this->modulePath($moduleId, $relativePath);
        $parent = dirname($path);
        if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
            throw new RuntimeException("Cannot create fixture path: {$parent}");
        }
        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException("Cannot write fixture file: {$path}");
        }
    }

    public function modulePath(string $moduleId, string $relativePath = ''): string
    {
        return $this->directory . '/' . $moduleId . ($relativePath === '' ? '' : '/' . $relativePath);
    }

    public function removeModule(string $moduleId): void
    {
        $this->removeDirectory($this->modulePath($moduleId));
    }

    public function cleanup(): void
    {
        $this->removeDirectory($this->directory);
    }

    public function __destruct()
    {
        $this->cleanup();
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($path);
    }
}
