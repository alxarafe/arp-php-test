<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Infrastructure\Database;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    private string|false $databaseName;

    protected function setUp(): void
    {
        $this->databaseName = getenv('DB_NAME');
    }

    protected function tearDown(): void
    {
        if ($this->databaseName === false) {
            putenv('DB_NAME');
        } else {
            putenv('DB_NAME=' . $this->databaseName);
        }
    }

    public function testIntegrationNameDerivesFromTheApplicationDatabase(): void
    {
        putenv('DB_NAME=example-app');

        self::assertSame('example-app-integration', Database::integrationName());
    }

    public function testIntegrationNameFallsBackToTheSafeDefault(): void
    {
        putenv('DB_NAME');

        self::assertSame('arp-php-test-integration', Database::integrationName());
    }

    public function testIntegrationNameRejectsGrantWildcards(): void
    {
        putenv('DB_NAME=arp_php_test');

        $this->expectException(RuntimeException::class);
        Database::integrationName();
    }
}
