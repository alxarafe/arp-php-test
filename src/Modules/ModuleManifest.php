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
     * @param list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $readTargets
     * @param list<string> $writeProjections
     * @param list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $writeTargets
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
        public array $readTargets,
        public array $writeProjections = [],
        public array $writeTargets = [],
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
            $arp['readTargets'],
            $arp['writeProjections'],
            $arp['writeTargets'],
        );
    }

    /**
     * @param array<mixed> $data
     * @return array{
     *     dictionaries: list<string>,
     *     cds: array{physical: list<string>, logical: list<string>, projections: list<string>},
     *     observations: list<array{physical: string, table: string}>,
     *     readTargets: list<array{
     *         id: string,
     *         projection: string,
     *         fields: list<string>,
     *         operations: list<string>,
     *         defaultLimit: int,
     *         maxLimit: int
     *     }>,
     *     writeProjections: list<string>,
     *     writeTargets: list<array{
     *         id: string,
     *         projection: string,
     *         fields: list<string>,
     *         operations: array<string, list<string>>,
     *         defaultLimit: int,
     *         maxLimit: int
     *     }>
     * }
     */
    private static function arp(array $data, string $id): array
    {
        $result = [
            'dictionaries' => [],
            'cds' => ['physical' => [], 'logical' => [], 'projections' => []],
            'observations' => [],
            'readTargets' => [],
            'writeProjections' => [],
            'writeTargets' => [],
        ];
        if (!array_key_exists('arp', $data)) {
            return $result;
        }
        $arp = $data['arp'];
        if (!is_array($arp) || ($arp !== [] && array_is_list($arp))) {
            throw new InvalidArgumentException("Invalid arp configuration for '{$id}'");
        }
        foreach (array_keys($arp) as $key) {
            if (!in_array($key, ['dictionaries', 'cds', 'read', 'write'], true)) {
                throw new InvalidArgumentException("Unknown arp configuration property: {$key}");
            }
        }
        $result['dictionaries'] = self::sourcePaths(
            $arp['dictionaries'] ?? [],
            $id,
            'dictionaries',
            'dictionary',
        );
        if (array_key_exists('read', $arp)) {
            $read = $arp['read'];
            if (!is_array($read) || ($read !== [] && array_is_list($read))) {
                throw new InvalidArgumentException("Invalid read configuration for '{$id}'");
            }
            foreach (array_keys($read) as $key) {
                if ($key !== 'targets') {
                    throw new InvalidArgumentException("Unknown read configuration property: {$key}");
                }
            }
            $result['readTargets'] = self::readTargets($read['targets'] ?? [], $id);
        }
        if (array_key_exists('write', $arp)) {
            $write = $arp['write'];
            if (!is_array($write) || ($write !== [] && array_is_list($write))) {
                throw new InvalidArgumentException("Invalid write configuration for '{$id}'");
            }
            foreach (array_keys($write) as $key) {
                if (!in_array($key, ['projections', 'targets'], true)) {
                    throw new InvalidArgumentException("Unknown write configuration property: {$key}");
                }
            }
            $result['writeProjections'] = self::sourcePaths(
                $write['projections'] ?? [],
                $id,
                'write projections',
                'write projection',
            );
            $result['writeTargets'] = self::writeTargets($write['targets'] ?? [], $id);
        }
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
     * @return list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function readTargets(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException("Invalid read targets for '{$id}'");
        }
        $result = [];
        $ids = [];
        foreach ($value as $target) {
            if (!is_array($target) || ($target !== [] && array_is_list($target))) {
                throw new InvalidArgumentException("Invalid read target for '{$id}'");
            }
            foreach (array_keys($target) as $key) {
                if (!in_array($key, ['id', 'projection', 'fields', 'operations', 'defaultLimit', 'maxLimit'], true)) {
                    throw new InvalidArgumentException("Unknown read target property: {$key}");
                }
            }
            $targetId = $target['id'] ?? null;
            if (!is_string($targetId) || !self::identifier($targetId)) {
                throw new InvalidArgumentException("Invalid read target id for '{$id}'");
            }
            if (in_array($targetId, $ids, true)) {
                throw new InvalidArgumentException("Duplicate read target id for '{$id}': {$targetId}");
            }
            $projection = $target['projection'] ?? null;
            if (!is_string($projection) || !self::identifier($projection)) {
                throw new InvalidArgumentException("Invalid read target projection for '{$id}'");
            }
            $fields = self::readTargetFields($target['fields'] ?? null, $id);
            $operations = self::readTargetOperations($target['operations'] ?? null, $id);
            $defaultLimit = $target['defaultLimit'] ?? null;
            $maxLimit = $target['maxLimit'] ?? null;
            if (
                !is_int($defaultLimit) || !is_int($maxLimit)
                || $defaultLimit < 1 || $defaultLimit > $maxLimit || $maxLimit > 100
            ) {
                throw new InvalidArgumentException("Invalid read target limits for '{$id}'");
            }
            $ids[] = $targetId;
            $result[] = [
                'id' => $targetId,
                'projection' => $projection,
                'fields' => $fields,
                'operations' => $operations,
                'defaultLimit' => $defaultLimit,
                'maxLimit' => $maxLimit,
            ];
        }
        return $result;
    }

    /**
     * @param mixed $value
     * @return list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function writeTargets(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException("Invalid write targets for '{$id}'");
        }
        $result = [];
        $ids = [];
        foreach ($value as $target) {
            if (!is_array($target) || ($target !== [] && array_is_list($target))) {
                throw new InvalidArgumentException("Invalid write target for '{$id}'");
            }
            foreach (array_keys($target) as $key) {
                if (!in_array($key, ['id', 'projection', 'fields', 'operations', 'defaultLimit', 'maxLimit'], true)) {
                    throw new InvalidArgumentException("Unknown write target property: {$key}");
                }
            }
            $targetId = $target['id'] ?? null;
            if (!is_string($targetId) || !self::identifier($targetId)) {
                throw new InvalidArgumentException("Invalid write target id for '{$id}'");
            }
            if (in_array($targetId, $ids, true)) {
                throw new InvalidArgumentException("Duplicate write target id for '{$id}': {$targetId}");
            }
            $projection = $target['projection'] ?? null;
            if (!is_string($projection) || !self::identifier($projection)) {
                throw new InvalidArgumentException("Invalid write target projection for '{$id}'");
            }
            $fields = self::writeTargetFields($target['fields'] ?? null, $id);
            $operations = self::writeTargetOperations($target['operations'] ?? null, $fields, $id);
            $defaultLimit = $target['defaultLimit'] ?? null;
            $maxLimit = $target['maxLimit'] ?? null;
            if (
                !is_int($defaultLimit) || !is_int($maxLimit)
                || $defaultLimit < 1 || $defaultLimit > $maxLimit || $maxLimit > 100
            ) {
                throw new InvalidArgumentException("Invalid write target limits for '{$id}'");
            }
            $ids[] = $targetId;
            $result[] = [
                'id' => $targetId,
                'projection' => $projection,
                'fields' => $fields,
                'operations' => $operations,
                'defaultLimit' => $defaultLimit,
                'maxLimit' => $maxLimit,
            ];
        }
        return $result;
    }

    /** @return list<string> */
    private static function writeTargetFields(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw new InvalidArgumentException("Invalid write target fields for '{$id}'");
        }
        $result = [];
        foreach ($value as $field) {
            if (!is_string($field) || $field === '' || strlen($field) > 255 || in_array($field, $result, true)) {
                throw new InvalidArgumentException("Invalid write target fields for '{$id}'");
            }
            $result[] = $field;
        }
        return $result;
    }

    /**
     * @param mixed $value
     * @param list<string> $fields
     * @return array<string, list<string>>
     */
    private static function writeTargetOperations(mixed $value, array $fields, string $id): array
    {
        if (!is_array($value) || $value === [] || array_is_list($value)) {
            throw new InvalidArgumentException("Invalid write target operations for '{$id}'");
        }
        $result = [];
        foreach ($value as $operation => $writable) {
            if (!is_string($operation) || !in_array($operation, ['CREATE', 'UPDATE'], true)) {
                throw new InvalidArgumentException("Invalid write target operations for '{$id}'");
            }
            if (!is_array($writable) || !array_is_list($writable) || $writable === []) {
                throw new InvalidArgumentException("Invalid write target operations for '{$id}'");
            }
            $result[$operation] = [];
            foreach ($writable as $field) {
                if (
                    !is_string($field) || $field === '' || strlen($field) > 255
                    || !in_array($field, $fields, true)
                    || in_array($field, $result[$operation], true)
                ) {
                    throw new InvalidArgumentException("Invalid write target operations for '{$id}'");
                }
                $result[$operation][] = $field;
            }
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    /** @return list<string> */
    private static function readTargetFields(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw new InvalidArgumentException("Invalid read target fields for '{$id}'");
        }
        $result = [];
        foreach ($value as $field) {
            if (!is_string($field) || $field === '' || strlen($field) > 255 || in_array($field, $result, true)) {
                throw new InvalidArgumentException("Invalid read target fields for '{$id}'");
            }
            $result[] = $field;
        }
        return $result;
    }

    /** @return list<string> */
    private static function readTargetOperations(mixed $value, string $id): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw new InvalidArgumentException("Invalid read target operations for '{$id}'");
        }
        $result = [];
        foreach ($value as $operation) {
            if (
                !is_string($operation) || !in_array($operation, ['LIST', 'GET'], true)
                || in_array($operation, $result, true)
            ) {
                throw new InvalidArgumentException("Invalid read target operations for '{$id}'");
            }
            $result[] = $operation;
        }
        return $result;
    }

    private static function identifier(string $value): bool
    {
        return strlen($value) <= 128
            && preg_match('/^[A-Za-z][A-Za-z0-9_-]*(\.[A-Za-z][A-Za-z0-9_-]*)+$/D', $value) === 1;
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
