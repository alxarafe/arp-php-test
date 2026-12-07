<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\ModuleManifest;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleManifestTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/arp-module-test-' . bin2hex(random_bytes(8)) . '/catalog';
        mkdir($this->dir, 0700, true);
        file_put_contents($this->dir . '/bootstrap.php', '<?php return static function (): void {};');
    }

    protected function tearDown(): void
    {
        unlink($this->dir . '/bootstrap.php');
        rmdir($this->dir);
        rmdir(dirname($this->dir));
    }

    public function testManifestAcceptsValidModule(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php', 'dependencies' => [],
        ], $this->dir);
        self::assertSame('catalog', $module->id);
    }

    public function testManifestAcceptsDependencies(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php', 'dependencies' => ['alpha', 'beta-1'],
        ], $this->dir);
        self::assertSame(['alpha', 'beta-1'], $module->dependencies);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidManifests(): iterable
    {
        yield 'missing id' => [
            ['name' => 'Catalog', 'version' => '0.1.0', 'entrypoint' => 'bootstrap.php'],
            'Invalid module id',
        ];
        yield 'invalid id' => [
            ['id' => 'Catalog', 'name' => 'Catalog', 'version' => '0.1.0', 'entrypoint' => 'bootstrap.php'],
            'Invalid module id',
        ];
        yield 'mismatched id' => [
            ['id' => 'other', 'name' => 'Catalog', 'version' => '0.1.0', 'entrypoint' => 'bootstrap.php'],
            "must equal its directory name",
        ];
        yield 'missing name' => [
            ['id' => 'catalog', 'version' => '0.1.0', 'entrypoint' => 'bootstrap.php'],
            'Invalid module name',
        ];
        yield 'blank name' => [
            ['id' => 'catalog', 'name' => '   ', 'version' => '0.1.0', 'entrypoint' => 'bootstrap.php'],
            'Invalid module name',
        ];
        yield 'missing version' => [
            ['id' => 'catalog', 'name' => 'Catalog', 'entrypoint' => 'bootstrap.php'],
            'Invalid module version',
        ];
        yield 'invalid version' => [
            ['id' => 'catalog', 'name' => 'Catalog', 'version' => '1.0', 'entrypoint' => 'bootstrap.php'],
            'Invalid module version',
        ];
        yield 'missing entrypoint' => [
            ['id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0'],
            'Unsafe module entrypoint',
        ];
        yield 'non list dependencies' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'dependencies' => ['alpha' => 'beta'],
            ],
            'Invalid dependencies',
        ];
        yield 'invalid dependency id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'dependencies' => ['Bad'],
            ],
            'Invalid dependency',
        ];
        yield 'self dependency' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'dependencies' => ['catalog'],
            ],
            'Invalid dependency',
        ];
        yield 'duplicate dependencies' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'dependencies' => ['alpha', 'alpha'],
            ],
            'Duplicate dependencies',
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalidManifests')]
    public function testManifestRejectsInvalidConfiguration(array $data, string $expectedMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);
        ModuleManifest::fromArray($data, $this->dir);
    }

    public function testManifestRejectsTraversalEntrypoint(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => '../outside.php',
        ], $this->dir);
    }

    public function testManifestRejectsMissingEntrypointFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Entrypoint missing');
        ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'missing.php',
        ], $this->dir);
    }

    public function testManifestRejectsUnknownConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php', 'unexpected' => 'value',
        ], $this->dir);
    }
}
