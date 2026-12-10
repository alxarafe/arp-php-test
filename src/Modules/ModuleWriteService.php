<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\CrudHost;
use Alxarafe\Arp\Dictionary\Cds\ListGetHost;
use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\MariaDb\MariaDbRecordReader;
use Alxarafe\Arp\MariaDb\MariaDbRecordWriter;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use DomainException;
use PDO;

final class ModuleWriteService
{
    /**
     * @var array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private readonly array $targets;
    private readonly CrudHost $host;

    /**
     * @param iterable<ModuleManifest> $modules
     * @param \Closure(string): bool|null $moduleActive
     */
    public function __construct(
        iterable $modules,
        DatabaseConfiguration $database,
        ?\Closure $moduleActive = null,
        ?ModuleObservedCdsCatalog $catalogBuilder = null,
    ) {
        $manifests = [];
        foreach ($modules as $module) {
            $manifests[] = $module;
        }
        $this->targets = self::collectTargets($manifests);
        $catalogBuilder ??= new ModuleObservedCdsCatalog($database);
        $catalog = $catalogBuilder->writeCatalog($manifests);
        self::validateTargets($catalog, $this->targets);
        $connect = static fn (): PDO => $database->connect();
        $policy = new DemoWritePolicy(
            $this->targets,
            $moduleActive ?? static fn (string $id): bool => false,
        );
        $this->host = new CrudHost(
            $catalog,
            new MariaDbRecordReader($connect, 2),
            new MariaDbRecordWriter($connect, 2),
            self::registrations($this->targets),
            $policy(...),
        );
    }

    /**
     * @return list<array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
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
            'identity' => DemoWritePolicy::IDENTITY,
            'policyRevision' => DemoWritePolicy::POLICY_REVISION,
        ]);
    }

    /**
     * @param iterable<ModuleManifest> $modules
     * @return array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function collectTargets(iterable $modules): array
    {
        $targets = [];
        foreach ($modules as $module) {
            foreach ($module->writeTargets as $target) {
                if (isset($targets[$target['id']])) {
                    throw new DomainException("Duplicate write target: {$target['id']}");
                }
                $targets[$target['id']] = [
                    'id' => $target['id'],
                    'module' => $module->id,
                    'projection' => $target['projection'],
                    'fields' => $target['fields'],
                    'operations' => $target['operations'],
                    'defaultLimit' => $target['defaultLimit'],
                    'maxLimit' => $target['maxLimit'],
                ];
            }
        }
        return $targets;
    }

    /**
     * @param array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $targets
     * @return array<string, array{
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function registrations(array $targets): array
    {
        $registrations = [];
        foreach ($targets as $id => $target) {
            $registrations[$id] = [
                'projection' => $target['projection'],
                'fields' => $target['fields'],
                'operations' => array_keys($target['operations']),
                'defaultLimit' => $target['defaultLimit'],
                'maxLimit' => $target['maxLimit'],
            ];
        }
        return $registrations;
    }

    /**
     * @param array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $targets
     */
    private static function validateTargets(ReadCatalog $catalog, array $targets): void
    {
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
                throw new DomainException("Write target '{$id}' references an unknown projection");
            }
            $rawFields = $projection['fields'] ?? null;
            $rawOperations = $projection['operations'] ?? null;
            if (!is_array($rawFields) || !is_array($rawOperations)) {
                throw new DomainException("Write target '{$id}' projection is invalid");
            }
            $fields = [];
            foreach ($rawFields as $field) {
                if (!is_object($field) || !isset($field->name) || !is_string($field->name)) {
                    throw new DomainException("Write target '{$id}' projection is invalid");
                }
                $fields[] = $field->name;
            }
            $declared = $target['fields'];
            sort($fields, SORT_STRING);
            sort($declared, SORT_STRING);
            if ($declared !== $fields) {
                throw new DomainException("Write target '{$id}' fields do not match its projection");
            }
            foreach (array_keys($target['operations']) as $operation) {
                if (!in_array($operation, $rawOperations, true)) {
                    throw new DomainException("Write target '{$id}' operation is not exposed by its projection");
                }
            }
        }
    }
}
