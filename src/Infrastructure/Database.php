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
        $database = $databaseOverride ?? (getenv('DB_NAME') ?: 'arp_php_test');
        $user = getenv('DB_USER') ?: 'arp';
        $password = getenv('DB_PASSWORD') ?: '';

        return new DatabaseConfiguration($host, (int) $port, $database, $user, $password);
    }

    public static function connect(?string $databaseOverride = null): PDO
    {
        return self::configuration($databaseOverride)->connect();
    }
}
