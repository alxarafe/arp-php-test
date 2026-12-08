<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\CatalogBuilder;
use Alxarafe\Arp\Dictionary\Source;

final class ModuleDictionaryCatalog
{
    /** @param iterable<ModuleManifest> $modules */
    public function build(iterable $modules): EffectiveCatalog
    {
        $sources = [];
        foreach ($modules as $module) {
            foreach ($module->dictionaries as $relativePath) {
                try {
                    $sources[] = $this->readSource($module, $relativePath);
                } catch (ModuleDictionaryException $exception) {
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

    private function readSource(ModuleManifest $module, string $relativePath): Source
    {
        $providerId = 'module:' . $module->id;
        $sourceId = $providerId . '/' . $relativePath;
        $encoding = $this->encoding($relativePath);
        if ($encoding === null) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_UNSUPPORTED_ENCODING', $providerId, $sourceId);
        }
        $path = $this->safePath($module, $relativePath, $providerId, $sourceId);
        if (!is_readable($path)) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_UNREADABLE', $providerId, $sourceId);
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_UNREADABLE', $providerId, $sourceId);
        }
        return new Source($providerId, $sourceId, $encoding, $content);
    }

    private function encoding(string $relativePath): ?string
    {
        return match (strtolower(pathinfo($relativePath, PATHINFO_EXTENSION))) {
            'yaml', 'yml' => 'yaml',
            'json' => 'json',
            default => null,
        };
    }

    private function safePath(
        ModuleManifest $module,
        string $relativePath,
        string $providerId,
        string $sourceId,
    ): string {
        $moduleDirectory = realpath($module->directory);
        if ($moduleDirectory === false || !is_dir($moduleDirectory)) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_NOT_FOUND', $providerId, $sourceId);
        }
        $current = $moduleDirectory;
        foreach (explode('/', $relativePath) as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new ModuleDictionaryException('MODULE_DICTIONARY_UNSAFE_PATH', $providerId, $sourceId);
            }
        }
        if (!is_file($current)) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_NOT_FOUND', $providerId, $sourceId);
        }
        $resolved = realpath($current);
        if ($resolved === false) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_NOT_FOUND', $providerId, $sourceId);
        }
        if (!str_starts_with($resolved, $moduleDirectory . DIRECTORY_SEPARATOR)) {
            throw new ModuleDictionaryException('MODULE_DICTIONARY_UNSAFE_PATH', $providerId, $sourceId);
        }
        return $resolved;
    }
}
