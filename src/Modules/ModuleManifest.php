<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use InvalidArgumentException;

final readonly class ModuleManifest
{
    /**
     * @param list<string> $dependencies
     * @param list<string> $dictionaries
     * @param array{physical: list<string>, logical: list<string>, projections: list<string>} $cds
     * @param list<array{physical: string, table: string}> $observations
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $directory,
        public string $entrypoint,
        public array $dependencies,
        public array $dictionaries,
        public array $cds,
        public array $observations,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data, string $directory): self
    {
        $allowed = ['id', 'name', 'version', 'entrypoint', 'dependencies', 'arp'];
        foreach (array_keys($data) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw new InvalidArgumentException("Unknown module manifest property: {$key}");
            }
        }
        $id = $data['id'] ?? null;
        $name = $data['name'] ?? null;
        $version = $data['version'] ?? null;
        $entrypoint = $data['entrypoint'] ?? null;
        $dependencies = $data['dependencies'] ?? [];
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]*$/D', $id)) {
            throw new InvalidArgumentException('Invalid module id');
        }
        if (basename($directory) !== $id) {
            throw new InvalidArgumentException("Module id '{$id}' must equal its directory name");
        }
        if (!is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException("Invalid module name for '{$id}'");
        }
        if (!is_string($version) || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version)) {
            throw new InvalidArgumentException("Invalid module version for '{$id}'");
        }
        if (!is_string($entrypoint) || !preg_match('/^[a-zA-Z0-9_-]+\.php$/D', $entrypoint)) {
            throw new InvalidArgumentException("Unsafe module entrypoint for '{$id}'");
        }
        if (!is_file($directory . DIRECTORY_SEPARATOR . $entrypoint)) {
            throw new InvalidArgumentException("Entrypoint missing for '{$id}'");
        }
        if (!is_array($dependencies) || !array_is_list($dependencies)) {
            throw new InvalidArgumentException("Invalid dependencies for '{$id}'");
        }
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency) || !preg_match('/^[a-z][a-z0-9_-]*$/D', $dependency) || $dependency === $id) {
                throw new InvalidArgumentException("Invalid dependency for '{$id}'");
            }
        }
        if (count($dependencies) !== count(array_unique($dependencies))) {
            throw new InvalidArgumentException("Duplicate dependencies for '{$id}'");
        }
        $arp = self::arp($data, $id);
        return new self(
            $id,
            $name,
            $version,
            $directory,
            $entrypoint,
            $dependencies,
            $arp['dictionaries'],
            $arp['cds'],
            $arp['observations'],
        );
    }

    /**
     * @param array<mixed> $data
     * @return array{
     *     dictionaries: list<string>,
     *     cds: array{physical: list<string>, logical: list<string>, projections: list<string>},
     *     observations: list<array{physical: string, table: string}>
     * }
     */
    private static function arp(array $data, string $id): array
    {
        $result = [
            'dictionaries' => [],
            'cds' => ['physical' => [], 'logical' => [], 'projections' => []],
            'observations' => [],
        ];
        if (!array_key_exists('arp', $data)) {
            return $result;
        }
        $arp = $data['arp'];
        if (!is_array($arp) || ($arp !== [] && array_is_list($arp))) {
            throw new InvalidArgumentException("Invalid arp configuration for '{$id}'");
        }
        foreach (array_keys($arp) as $key) {
            if (!in_array($key, ['dictionaries', 'cds'], true)) {
                throw new InvalidArgumentException("Unknown arp configuration property: {$key}");
            }
        }
        $result['dictionaries'] = self::sourcePaths(
            $arp['dictionaries'] ?? [],
            $id,
            'dictionaries',
            'dictionary',
        );
        if (!array_key_exists('cds', $arp)) {
            return $result;
        }
        $cds = $arp['cds'];
        if (!is_array($cds) || ($cds !== [] && array_is_list($cds))) {
            throw new InvalidArgumentException("Invalid cds configuration for '{$id}'");
        }
        foreach (array_keys($cds) as $key) {
            if (!in_array($key, ['physical', 'logical', 'projections', 'observations'], true)) {
                throw new InvalidArgumentException("Unknown cds configuration property: {$key}");
            }
        }
        foreach (['physical', 'logical', 'projections'] as $kind) {
            $result['cds'][$kind] = self::sourcePaths(
                $cds[$kind] ?? [],
                $id,
                'cds ' . $kind,
                'cds ' . $kind,
            );
        }
        $result['observations'] = self::observations($cds['observations'] ?? [], $id);
        return $result;
    }

    /**
     * @param mixed $value
     * @return list<array{physical: string, table: string}>
     */
    private static function observations(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException("Invalid cds observations for '{$id}'");
        }
        $result = [];
        $physicalIds = [];
        $tables = [];
        foreach ($value as $observation) {
            if (!is_array($observation) || ($observation !== [] && array_is_list($observation))) {
                throw new InvalidArgumentException("Invalid cds observation for '{$id}'");
            }
            foreach (array_keys($observation) as $key) {
                if (!in_array($key, ['physical', 'table'], true)) {
                    throw new InvalidArgumentException("Unknown cds observation property: {$key}");
                }
            }
            $physical = $observation['physical'] ?? null;
            $table = $observation['table'] ?? null;
            if (!is_string($physical)) {
                throw new InvalidArgumentException("Invalid cds observation physical id for '{$id}'");
            }
            if (
                strlen($physical) > 128
                || preg_match('/^[A-Za-z][A-Za-z0-9_-]*(\.[A-Za-z][A-Za-z0-9_-]*)+$/D', $physical) !== 1
            ) {
                throw new InvalidArgumentException("Invalid cds observation physical id for '{$id}'");
            }
            if (!is_string($table) || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $table) !== 1) {
                throw new InvalidArgumentException("Invalid cds observation table for '{$id}'");
            }
            if (in_array($physical, $physicalIds, true)) {
                throw new InvalidArgumentException("Duplicate cds observation physical id for '{$id}': {$physical}");
            }
            if (in_array($table, $tables, true)) {
                throw new InvalidArgumentException("Duplicate cds observation table for '{$id}': {$table}");
            }
            $physicalIds[] = $physical;
            $tables[] = $table;
            $result[] = ['physical' => $physical, 'table' => $table];
        }
        return $result;
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function sourcePaths(mixed $value, string $id, string $plural, string $singular): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException("Invalid {$plural} for '{$id}'");
        }
        $result = [];
        foreach ($value as $path) {
            if (!is_string($path)) {
                throw new InvalidArgumentException("Invalid {$singular} path for '{$id}'");
            }
            self::assertSafeSourcePath($path, $id, $singular);
            if (in_array($path, $result, true)) {
                throw new InvalidArgumentException("Duplicate {$singular} path for '{$id}': {$path}");
            }
            $result[] = $path;
        }
        return $result;
    }

    private static function assertSafeSourcePath(string $path, string $id, string $label): void
    {
        if ($path === '' || strlen($path) > 255 || !preg_match('~^[A-Za-z0-9._/-]+$~D', $path)) {
            throw new InvalidArgumentException("Unsafe {$label} path for '{$id}'");
        }
        if ($path[0] === '/') {
            throw new InvalidArgumentException("Unsafe {$label} path for '{$id}'");
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException("Unsafe {$label} path for '{$id}'");
            }
        }
    }
}
