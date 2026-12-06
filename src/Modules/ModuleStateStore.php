<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use PDO;

final class ModuleStateStore
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function initialize(): void
    {
        $this->db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS app_modules (
    id VARCHAR(100) NOT NULL PRIMARY KEY,
    version VARCHAR(50) NOT NULL,
    enabled BOOLEAN NOT NULL DEFAULT FALSE,
    installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
SQL);
    }

    /** @return array<string, array{version: string, enabled: bool}> */
    public function installed(): array
    {
        $statement = $this->db->query('SELECT id, version, enabled FROM app_modules');
        if ($statement === false) {
            throw new \RuntimeException('Cannot read installed modules');
        }
        $result = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = $row['id'] ?? null;
            $version = $row['version'] ?? null;
            $enabled = $row['enabled'] ?? null;
            if (!is_string($id) || !is_string($version) || !is_scalar($enabled)) {
                continue;
            }
            $result[$id] = [
                'version' => $version,
                'enabled' => (bool) $enabled,
            ];
        }
        return $result;
    }

    public function insertInstalled(ModuleManifest $manifest): void
    {
        $stmt = $this->db->prepare('INSERT INTO app_modules (id, version, enabled) VALUES (?, ?, FALSE)');
        $stmt->execute([$manifest->id, $manifest->version]);
    }

    public function setEnabled(string $id, bool $enabled): void
    {
        $stmt = $this->db->prepare('UPDATE app_modules SET enabled = ? WHERE id = ?');
        $stmt->execute([$enabled ? 1 : 0, $id]);
    }
}
