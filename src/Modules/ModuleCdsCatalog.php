<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\ReadResolver;
use Alxarafe\Arp\Dictionary\Source;

final class ModuleCdsCatalog
{
    public function __construct(
        private readonly ModuleDictionaryCatalog $dictionaries = new ModuleDictionaryCatalog(),
        private readonly ModuleSourceReader $reader = new ModuleSourceReader(),
    ) {
    }

    /** @param iterable<ModuleManifest> $modules */
    public function build(iterable $modules): EffectiveCds
    {
        $manifests = [];
        foreach ($modules as $module) {
            $manifests[] = $module;
        }
        $dictionary = $this->dictionaries->build($manifests);
        $catalog = $dictionary->catalog;
        if ($catalog === null) {
            return new EffectiveCds(null, $dictionary->issues);
        }
        /** @var array<string, array<string, Source>> $sources */
        $sources = ['physical' => [], 'logical' => [], 'projections' => []];
        foreach ($manifests as $module) {
            foreach (['physical', 'logical', 'projections'] as $kind) {
                foreach ($module->cds[$kind] as $relativePath) {
                    $sourceId = 'module:' . $module->id . ':' . $kind . ':' . $relativePath;
                    try {
                        $sources[$kind][$sourceId] = $this->reader->read(
                            $module,
                            $relativePath,
                            $sourceId,
                            'MODULE_CDS',
                        );
                    } catch (ModuleSourceException $exception) {
                        return new EffectiveCds(null, [$exception->issue()]);
                    }
                }
            }
        }
        $result = (new ReadResolver())->resolveSources($sources, $catalog);
        return new EffectiveCds($result, []);
    }
}
