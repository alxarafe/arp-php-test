<?php

declare(strict_types=1);

namespace ArpPhpTest\Infrastructure;

use PDO;

final readonly class DatabaseConfiguration
{
    public function __construct(
        private string $host,
        private int $port,
        private string $database,
        private string $user,
        private string $password,
    ) {
        if ($this->host === '' || $this->database === '' || $this->user === '') {
            throw new \InvalidArgumentException('Incomplete database configuration');
        }
        if ($this->port < 1 || $this->port > 65535) {
            throw new \InvalidArgumentException('Invalid database port');
        }
    }

    public function database(): string
    {
        return $this->database;
    }

    public function connect(): PDO
    {
        return new PDO(
            "mysql:host={$this->host};port={$this->port};dbname={$this->database};charset=utf8mb4",
            $this->user,
            $this->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
            ],
        );
    }
}
