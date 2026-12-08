<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Source;

final class ModuleSourceReader
{
    public function read(
        ModuleManifest $module,
        string $relativePath,
        string $sourceId,
        string $codePrefix,
    ): Source {
        $providerId = 'module:' . $module->id;
        $encoding = $this->encoding($relativePath);
        if ($encoding === null) {
            throw new ModuleSourceException($codePrefix . '_UNSUPPORTED_ENCODING', $providerId, $sourceId);
        }
        $path = $this->safePath($module, $relativePath, $providerId, $sourceId, $codePrefix);
        if (!is_readable($path)) {
            throw new ModuleSourceException($codePrefix . '_UNREADABLE', $providerId, $sourceId);
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new ModuleSourceException($codePrefix . '_UNREADABLE', $providerId, $sourceId);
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
        string $codePrefix,
    ): string {
        $moduleDirectory = realpath($module->directory);
        if ($moduleDirectory === false || !is_dir($moduleDirectory)) {
            throw new ModuleSourceException($codePrefix . '_NOT_FOUND', $providerId, $sourceId);
        }
        $current = $moduleDirectory;
        foreach (explode('/', $relativePath) as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new ModuleSourceException($codePrefix . '_UNSAFE_PATH', $providerId, $sourceId);
            }
        }
        if (!is_file($current)) {
            throw new ModuleSourceException($codePrefix . '_NOT_FOUND', $providerId, $sourceId);
        }
        $resolved = realpath($current);
        if ($resolved === false) {
            throw new ModuleSourceException($codePrefix . '_NOT_FOUND', $providerId, $sourceId);
        }
        if (!str_starts_with($resolved, $moduleDirectory . DIRECTORY_SEPARATOR)) {
            throw new ModuleSourceException($codePrefix . '_UNSAFE_PATH', $providerId, $sourceId);
        }
        return $resolved;
    }
}
