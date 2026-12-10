<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\ListGetHost;
use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\MariaDb\MariaDbRecordReader;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use DomainException;
use PDO;

final class ModuleReadService
{
    /** @var array<string, array{id: string, projection: string, fields: list<string>, operations: list<string>, defaultLimit: int, maxLimit: int}> */
    private readonly array $targets;
    private readonly ListGetHost $host;

    /** @param iterable<ModuleManifest> $modules */
    public function __construct(
        iterable $modules,
        DatabaseConfiguration $database,
        ?ModuleObservedCdsCatalog $catalogBuilder = null,
    ) {
        $manifests = [];
        foreach ($modules as $module) {
            $manifests[] = $module;
        }
        $this->targets = self::collectTargets($manifests);
        $catalogBuilder ??= new ModuleObservedCdsCatalog($database);
        $catalog = $catalogBuilder->readCatalog($manifests);
        self::validateTargets($catalog, $this->targets);
        $connect = static fn (): PDO => $database->connect();
        $policy = new DemoReadPolicy($this->targets);
        $this->host = new ListGetHost(
            $catalog,
            new MariaDbRecordReader($connect, 2),
            $this->targets,
            $policy(...),
        );
    }

    /**
     * @return list<array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    public function targets(): array
    {
        return array_values($this->targets);
    }

    /** @return array<mixed> */
    public function invoke(string $request): array
    {
        return $this->host->invoke($request, [
            'identity' => DemoReadPolicy::IDENTITY,
            'policyRevision' => DemoReadPolicy::POLICY_REVISION,
        ]);
    }

    /**
     * @param iterable<ModuleManifest> $modules
     * @return array<string, array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function collectTargets(iterable $modules): array
    {
        $targets = [];
        foreach ($modules as $module) {
            foreach ($module->readTargets as $target) {
                if (isset($targets[$target['id']])) {
                    throw new DomainException("Duplicate read target: {$target['id']}");
                }
                $targets[$target['id']] = $target;
            }
        }
        return $targets;
    }

    /**
     * @param array<string, array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $targets
     */
    private static function validateTargets(
        ReadCatalog $catalog,
        array $targets,
    ): void {
        $snapshot = $catalog->resolve();
        if (!$snapshot->valid) {
            return;
        }
        $resolved = $snapshot->projection();
        $projections = (array) $resolved;
        $views = $projections['projections'] ?? null;
        if (!is_array($views)) {
            throw new DomainException('CDS projection is invalid');
        }
        foreach ($targets as $id => $target) {
            try {
                $projection = (array) ListGetHost::find($views, $target['projection']);
            } catch (\Throwable) {
                throw new DomainException("Read target '{$id}' references an unknown projection");
            }
            $rawFields = $projection['fields'] ?? null;
            $rawOperations = $projection['operations'] ?? null;
            if (!is_array($rawFields) || !is_array($rawOperations)) {
                throw new DomainException("Read target '{$id}' projection is invalid");
            }
            $fields = [];
            foreach ($rawFields as $field) {
                if (!is_object($field) || !isset($field->name) || !is_string($field->name)) {
                    throw new DomainException("Read target '{$id}' projection is invalid");
                }
                $fields[] = $field->name;
            }
            $declared = $target['fields'];
            sort($fields, SORT_STRING);
            sort($declared, SORT_STRING);
            if ($declared !== $fields) {
                throw new DomainException("Read target '{$id}' fields do not match its projection");
            }
            foreach ($target['operations'] as $operation) {
                if (!in_array($operation, $rawOperations, true)) {
                    throw new DomainException("Read target '{$id}' operation is not exposed by its projection");
                }
            }
        }
    }
}
