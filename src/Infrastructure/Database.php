<?php

declare(strict_types=1);

namespace ArpPhpTest\Infrastructure;

use PDO;

final class Database
{
    public static function configuration(?string $databaseOverride = null): DatabaseConfiguration
    {
        $host = getenv('DB_HOST') ?: 'db';
        $port = getenv('DB_PORT') ?: '3306';
        $database = $databaseOverride ?? (getenv('DB_NAME') ?: 'arp-php-test');
        $user = getenv('DB_USER') ?: 'arp';
        $password = getenv('DB_PASSWORD') ?: '';

        return new DatabaseConfiguration($host, (int) $port, $database, $user, $password);
    }

    public static function connect(?string $databaseOverride = null): PDO
    {
        return self::configuration($databaseOverride)->connect();
    }

    public static function integrationName(): string
    {
        $name = (getenv('DB_NAME') ?: 'arp-php-test') . '-integration';
        if (preg_match('/[_%]/', $name) === 1) {
            throw new \RuntimeException(
                'DB_NAME must not contain GRANT wildcards (_ or %); use a wildcard-free database name',
            );
        }
        return $name;
    }
}
