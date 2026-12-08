<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\CatalogBuilder;

final class ModuleDictionaryCatalog
{
    public function __construct(private readonly ModuleSourceReader $reader = new ModuleSourceReader())
    {
    }

    /** @param iterable<ModuleManifest> $modules */
    public function build(iterable $modules): EffectiveCatalog
    {
        $sources = [];
        foreach ($modules as $module) {
            foreach ($module->dictionaries as $relativePath) {
                $sourceId = 'module:' . $module->id . '/' . $relativePath;
                try {
                    $sources[] = $this->reader->read($module, $relativePath, $sourceId, 'MODULE_DICTIONARY');
                } catch (ModuleSourceException $exception) {
                    return new EffectiveCatalog(null, [$exception->issue()]);
                }
            }
        }
        $build = (new CatalogBuilder())->buildCatalog($sources);
        $issues = [];
        foreach ($build->issues as $issue) {
            if (is_array($issue)) {
                $issues[] = $issue;
            }
        }
        return new EffectiveCatalog($build->catalog, $issues);
    }
}
