<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\CrudHost;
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
        ModulePublications::validate($catalog, self::registrations($this->targets), 'Write');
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
}
