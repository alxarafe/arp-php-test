<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use InvalidArgumentException;

final readonly class ModuleManifest
{
    /**
     * @param list<string> $dependencies
     * @param list<string> $dictionaries
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $directory,
        public string $entrypoint,
        public array $dependencies,
        public array $dictionaries,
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
        $dictionaries = self::dictionaries($data, $id);
        return new self($id, $name, $version, $directory, $entrypoint, $dependencies, $dictionaries);
    }

    /**
     * @param array<mixed> $data
     * @return list<string>
     */
    private static function dictionaries(array $data, string $id): array
    {
        if (!array_key_exists('arp', $data)) {
            return [];
        }
        $arp = $data['arp'];
        if (!is_array($arp) || ($arp !== [] && array_is_list($arp))) {
            throw new InvalidArgumentException("Invalid arp configuration for '{$id}'");
        }
        foreach (array_keys($arp) as $key) {
            if (!in_array($key, ['dictionaries'], true)) {
                throw new InvalidArgumentException("Unknown arp configuration property: {$key}");
            }
        }
        $dictionaries = $arp['dictionaries'] ?? [];
        if (!is_array($dictionaries) || !array_is_list($dictionaries)) {
            throw new InvalidArgumentException("Invalid dictionaries for '{$id}'");
        }
        $result = [];
        foreach ($dictionaries as $path) {
            if (!is_string($path)) {
                throw new InvalidArgumentException("Invalid dictionary path for '{$id}'");
            }
            self::assertSafeDictionaryPath($path, $id);
            if (in_array($path, $result, true)) {
                throw new InvalidArgumentException("Duplicate dictionary path for '{$id}': {$path}");
            }
            $result[] = $path;
        }
        return $result;
    }

    private static function assertSafeDictionaryPath(string $path, string $id): void
    {
        if ($path === '' || strlen($path) > 255 || !preg_match('~^[A-Za-z0-9._/-]+$~D', $path)) {
            throw new InvalidArgumentException("Unsafe dictionary path for '{$id}'");
        }
        if ($path[0] === '/') {
            throw new InvalidArgumentException("Unsafe dictionary path for '{$id}'");
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException("Unsafe dictionary path for '{$id}'");
            }
        }
    }
}
