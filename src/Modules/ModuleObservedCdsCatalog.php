<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Cds\Physical\MariaDbObservationProvider;
use Alxarafe\Arp\Cds\Physical\PhysicalCatalog;
use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\Dictionary\Cds\ReadResolver;
use Alxarafe\Arp\Dictionary\Cds\ReadResult;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use PDO;

final class ModuleObservedCdsCatalog
{
    public function __construct(
        private readonly DatabaseConfiguration $database,
        private readonly ModuleDictionaryCatalog $dictionaries = new ModuleDictionaryCatalog(),
        private readonly ModuleSourceReader $reader = new ModuleSourceReader(),
    ) {
    }

    /** @param iterable<ModuleManifest> $modules */
    public function build(iterable $modules): EffectiveCds
    {
        $compiled = $this->compile($modules);
        if ($compiled['catalog'] === null) {
            return new EffectiveCds(null, $compiled['issues']);
        }
        return new EffectiveCds($compiled['catalog']->resolve(), []);
    }

    /** @param iterable<ModuleManifest> $modules */
    public function readCatalog(iterable $modules): ReadCatalog
    {
        $compiled = $this->compile($modules);
        if ($compiled['catalog'] !== null) {
            return $compiled['catalog'];
        }
        return self::failed($compiled['issues']);
    }

    /** @param iterable<ModuleManifest> $modules */
    public function writeCatalog(iterable $modules): ReadCatalog
    {
        $compiled = $this->compile($modules, true);
        if ($compiled['catalog'] !== null) {
            return $compiled['catalog'];
        }
        return self::failed($compiled['issues']);
    }

    /**
     * @param list<array<mixed, mixed>> $issues
     */
    private static function failed(array $issues): ReadCatalog
    {
        if ($issues === []) {
            $issues = [[
                'family' => 'definition-invalid',
                'code' => 'CDS_READ_INVALID_DEFINITION',
                'at' => '/',
            ]];
        }
        return new FailedReadCatalog(new ReadResult(['valid' => false, 'issues' => $issues]));
    }

    /**
     * @param iterable<ModuleManifest> $modules
     * @return array{catalog: ?PhysicalCatalog, issues: list<array<mixed, mixed>>}
     */
    private function compile(iterable $modules, bool $write = false): array
    {
        $manifests = [];
        foreach ($modules as $module) {
            $manifests[] = $module;
        }
        $dictionary = $this->dictionaries->build($manifests);
        if ($dictionary->catalog === null) {
            return ['catalog' => null, 'issues' => $dictionary->issues];
        }
        $resolver = new ReadResolver($write);
        /** @var array{logical: array<string, object>, projections: array<string, object>} $sources */
        $sources = ['logical' => [], 'projections' => []];
        foreach ($manifests as $module) {
            foreach (['logical', 'projections'] as $kind) {
                $paths = $module->cds[$kind];
                if ($write && $kind === 'projections') {
                    $paths = array_values(array_unique(array_merge($paths, $module->writeProjections)));
                }
                foreach ($paths as $relativePath) {
                    $sourceId = 'module:' . $module->id . ':' . $kind . ':' . $relativePath;
                    try {
                        $source = $this->reader->read($module, $relativePath, $sourceId, 'MODULE_CDS');
                    } catch (ModuleSourceException $exception) {
                        return ['catalog' => null, 'issues' => [$exception->issue()]];
                    }
                    $parsed = $resolver->parse($source);
                    if (!$parsed['valid']) {
                        return ['catalog' => null, 'issues' => self::issues($parsed['issues'])];
                    }
                    if (!isset($parsed['document']) || !$parsed['document'] instanceof \stdClass) {
                        return ['catalog' => null, 'issues' => [[
                            'family' => 'definition-invalid',
                            'code' => 'CDS_READ_SOURCE_INVALID',
                            'at' => ReadResolver::pointer('sources', $sourceId),
                        ]]];
                    }
                    $sources[$kind][$sourceId] = $parsed['document'];
                }
            }
        }
        $providers = [];
        foreach ($manifests as $module) {
            foreach ($module->observations as $observation) {
                $handle = 'module:' . $module->id . ':observation:' . $observation['physical'];
                $providers[$handle] = new MariaDbObservationProvider(
                    fn (): PDO => $this->database->connect(),
                    'module:' . $module->id . ':' . $observation['physical'],
                    $observation['physical'],
                    $this->database->database(),
                    $observation['table'],
                );
            }
        }
        if (count($providers) > 256) {
            return ['catalog' => null, 'issues' => [[
                'code' => 'MODULE_OBSERVATION_LIMIT',
                'providerId' => 'module',
                'sourceId' => 'observations',
                'path' => '',
            ]]];
        }
        $definitions = (object) [
            'physical' => new \stdClass(),
            'logical' => (object) $sources['logical'],
            'projections' => (object) $sources['projections'],
        ];
        $catalog = new PhysicalCatalog($dictionary->catalog, $definitions, $providers, $write);
        return ['catalog' => $catalog, 'issues' => []];
    }

    /**
     * @param mixed $issues
     * @return list<array<mixed, mixed>>
     */
    private static function issues(mixed $issues): array
    {
        $result = [];
        if (!is_array($issues)) {
            return $result;
        }
        foreach ($issues as $issue) {
            if (is_array($issue)) {
                $result[] = $issue;
            }
        }
        return $result;
    }
}
