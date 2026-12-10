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

    public function testManifestWithoutArpDeclaresNoDictionariesOrCds(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
        ], $this->dir);
        self::assertSame([], $module->dictionaries);
        self::assertSame(['physical' => [], 'logical' => [], 'projections' => []], $module->cds);
        self::assertSame([], $module->observations);
        self::assertSame([], $module->readTargets);
        self::assertSame([], $module->writeProjections);
        self::assertSame([], $module->writeTargets);
    }

    public function testManifestAcceptsDictionaryDeclarations(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
            'arp' => ['dictionaries' => ['dictionaries/product.yaml', 'dictionaries/other.json']],
        ], $this->dir);
        self::assertSame(['dictionaries/product.yaml', 'dictionaries/other.json'], $module->dictionaries);
    }

    public function testManifestAcceptsCdsDeclarations(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
            'arp' => [
                'cds' => [
                    'physical' => ['cds/physical.yaml'],
                    'logical' => ['cds/logical.yaml'],
                    'projections' => ['cds/projection.yaml'],
                ],
            ],
        ], $this->dir);
        self::assertSame([
            'physical' => ['cds/physical.yaml'],
            'logical' => ['cds/logical.yaml'],
            'projections' => ['cds/projection.yaml'],
        ], $module->cds);
    }

    public function testManifestAcceptsObservationDeclarations(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
            'arp' => [
                'cds' => [
                    'logical' => ['cds/logical.yaml'],
                    'projections' => ['cds/projection.yaml'],
                    'observations' => [
                        ['physical' => 'catalog.products', 'table' => 'catalog_products'],
                        ['physical' => 'catalog.stock', 'table' => 'catalog_stock'],
                    ],
                ],
            ],
        ], $this->dir);
        self::assertSame([
            ['physical' => 'catalog.products', 'table' => 'catalog_products'],
            ['physical' => 'catalog.stock', 'table' => 'catalog_stock'],
        ], $module->observations);
    }

    public function testManifestAcceptsReadTargetDeclarations(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
            'arp' => [
                'read' => [
                    'targets' => [[
                        'id' => 'demo.items',
                        'projection' => 'demo.items.public',
                        'fields' => ['id', 'code', 'rating'],
                        'operations' => ['LIST', 'GET'],
                        'defaultLimit' => 2,
                        'maxLimit' => 10,
                    ]],
                ],
            ],
        ], $this->dir);
        self::assertSame([[
            'id' => 'demo.items',
            'projection' => 'demo.items.public',
            'fields' => ['id', 'code', 'rating'],
            'operations' => ['LIST', 'GET'],
            'defaultLimit' => 2,
            'maxLimit' => 10,
        ]], $module->readTargets);
    }

    public function testManifestAcceptsWriteTargetDeclarations(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php',
            'arp' => [
                'write' => [
                    'projections' => ['cds/projection-write.yaml'],
                    'targets' => [[
                        'id' => 'demo.items',
                        'projection' => 'demo.items.write',
                        'fields' => ['id', 'code', 'rating'],
                        'operations' => [
                            'CREATE' => ['id', 'code', 'rating'],
                            'UPDATE' => ['rating'],
                        ],
                        'defaultLimit' => 2,
                        'maxLimit' => 10,
                    ]],
                ],
            ],
        ], $this->dir);
        self::assertSame(['cds/projection-write.yaml'], $module->writeProjections);
        self::assertSame([[
            'id' => 'demo.items',
            'projection' => 'demo.items.write',
            'fields' => ['id', 'code', 'rating'],
            'operations' => [
                'CREATE' => ['id', 'code', 'rating'],
                'UPDATE' => ['rating'],
            ],
            'defaultLimit' => 2,
            'maxLimit' => 10,
        ]], $module->writeTargets);
    }

    public function testManifestAcceptsEmptyArpConfiguration(): void
    {
        $module = ModuleManifest::fromArray([
            'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
            'entrypoint' => 'bootstrap.php', 'arp' => [],
        ], $this->dir);
        self::assertSame([], $module->dictionaries);
        self::assertSame(['physical' => [], 'logical' => [], 'projections' => []], $module->cds);
        self::assertSame([], $module->readTargets);
        self::assertSame([], $module->writeProjections);
        self::assertSame([], $module->writeTargets);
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
        yield 'arp must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries'],
            ],
            'Invalid arp configuration',
        ];
        yield 'unknown arp property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['unexpected' => []],
            ],
            'Unknown arp configuration property: unexpected',
        ];
        yield 'dictionaries must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => ['a' => 'b']],
            ],
            'Invalid dictionaries',
        ];
        yield 'dictionary path must be a string' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => [123]],
            ],
            'Invalid dictionary path',
        ];
        yield 'absolute dictionary path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => ['/etc/passwd']],
            ],
            'Unsafe dictionary path',
        ];
        yield 'traversal dictionary path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => ['../outside.yaml']],
            ],
            'Unsafe dictionary path',
        ];
        yield 'dot segment dictionary path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => ['dictionaries/./product.yaml']],
            ],
            'Unsafe dictionary path',
        ];
        yield 'backslash dictionary path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['dictionaries' => ['dictionaries\\product.yaml']],
            ],
            'Unsafe dictionary path',
        ];
        yield 'duplicate dictionary path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['dictionaries' => ['dictionaries/product.yaml', 'dictionaries/product.yaml']],
            ],
            'Duplicate dictionary path',
        ];
        yield 'cds must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['cds' => ['physical']],
            ],
            'Invalid cds configuration',
        ];
        yield 'unknown cds property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php', 'arp' => ['cds' => ['unexpected' => []]],
            ],
            'Unknown cds configuration property: unexpected',
        ];
        yield 'cds physical must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['physical' => ['a' => 'b']]],
            ],
            'Invalid cds physical',
        ];
        yield 'cds path must be a string' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['logical' => [123]]],
            ],
            'Invalid cds logical path',
        ];
        yield 'unsafe cds path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['projections' => ['../outside.yaml']]],
            ],
            'Unsafe cds projections path',
        ];
        yield 'duplicate cds path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['physical' => ['cds/physical.yaml', 'cds/physical.yaml']]],
            ],
            'Duplicate cds physical path',
        ];
        yield 'observations must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => ['physical' => 'catalog.products']]],
            ],
            'Invalid cds observations',
        ];
        yield 'observation must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => ['catalog.products']]],
            ],
            'Invalid cds observation for',
        ];
        yield 'unknown observation property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [
                    ['physical' => 'catalog.products', 'table' => 'catalog_products', 'schema' => 'other'],
                ]]],
            ],
            'Unknown cds observation property: schema',
        ];
        yield 'missing observation physical id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [['table' => 'catalog_products']]]],
            ],
            'Invalid cds observation physical id',
        ];
        yield 'invalid observation physical id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [
                    ['physical' => 'products', 'table' => 'catalog_products'],
                ]]],
            ],
            'Invalid cds observation physical id',
        ];
        yield 'missing observation table' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [['physical' => 'catalog.products']]]],
            ],
            'Invalid cds observation table',
        ];
        yield 'unsafe observation table' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [
                    ['physical' => 'catalog.products', 'table' => 'catalog.products'],
                ]]],
            ],
            'Invalid cds observation table',
        ];
        yield 'duplicate observation physical id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [
                    ['physical' => 'catalog.products', 'table' => 'catalog_products'],
                    ['physical' => 'catalog.products', 'table' => 'catalog_stock'],
                ]]],
            ],
            'Duplicate cds observation physical id',
        ];
        yield 'duplicate observation table' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['cds' => ['observations' => [
                    ['physical' => 'catalog.products', 'table' => 'catalog_products'],
                    ['physical' => 'catalog.stock', 'table' => 'catalog_products'],
                ]]],
            ],
            'Duplicate cds observation table',
        ];
        yield 'read must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['demo.items']],
            ],
            'Invalid read configuration',
        ];
        yield 'unknown read property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['unknown' => []]],
            ],
            'Unknown read configuration property: unknown',
        ];
        yield 'read targets must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => ['id' => 'demo.items']]],
            ],
            'Invalid read targets',
        ];
        yield 'read target must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => ['demo.items']]],
            ],
            'Invalid read target for',
        ];
        yield 'unknown read target property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1, 'unknown' => true,
                ]]]],
            ],
            'Unknown read target property: unknown',
        ];
        yield 'invalid read target id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target id',
        ];
        yield 'duplicate read target id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [
                    [
                        'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                        'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                    ],
                    [
                        'id' => 'demo.items', 'projection' => 'demo.items.other', 'fields' => ['id'],
                        'operations' => ['GET'], 'defaultLimit' => 1, 'maxLimit' => 1,
                    ],
                ]]],
            ],
            'Duplicate read target id',
        ];
        yield 'invalid read target projection' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'public', 'fields' => ['id'],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target projection',
        ];
        yield 'read target fields must be nonempty' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => [],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target fields',
        ];
        yield 'read target fields must be unique' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id', 'id'],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target fields',
        ];
        yield 'read target operations must be read-only' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['CREATE'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target operations',
        ];
        yield 'read target operations must be unique' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['LIST', 'LIST'], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target operations',
        ];
        yield 'read target default limit exceeds max' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['LIST'], 'defaultLimit' => 2, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid read target limits',
        ];
        yield 'read target max limit exceeds host cap' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['read' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.public', 'fields' => ['id'],
                    'operations' => ['LIST'], 'defaultLimit' => 1, 'maxLimit' => 101,
                ]]]],
            ],
            'Invalid read target limits',
        ];
        yield 'write must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['projections']],
            ],
            'Invalid write configuration',
        ];
        yield 'unknown write property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['unknown' => []]],
            ],
            'Unknown write configuration property: unknown',
        ];
        yield 'write projections must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['projections' => ['a' => 'b']]],
            ],
            'Invalid write projections',
        ];
        yield 'unsafe write projection path' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['projections' => ['../outside.yaml']]],
            ],
            'Unsafe write projection path',
        ];
        yield 'write targets must be a list' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => ['id' => 'demo.items']]],
            ],
            'Invalid write targets',
        ];
        yield 'write target must be a map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => ['demo.items']]],
            ],
            'Invalid write target for',
        ];
        yield 'unknown write target property' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                    'unknown' => true,
                ]]]],
            ],
            'Unknown write target property: unknown',
        ];
        yield 'invalid write target id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target id',
        ];
        yield 'duplicate write target id' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [
                    [
                        'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                        'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                    ],
                    [
                        'id' => 'demo.items', 'projection' => 'demo.items.other', 'fields' => ['id'],
                        'operations' => ['UPDATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                    ],
                ]]],
            ],
            'Duplicate write target id',
        ];
        yield 'invalid write target projection' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'public', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target projection',
        ];
        yield 'write target fields must be nonempty' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => [],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target fields',
        ];
        yield 'write target operations must be a nonempty map' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => [], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target operations',
        ];
        yield 'write target operations reject delete' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['DELETE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target operations',
        ];
        yield 'write target operations require declared fields' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['code']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target operations',
        ];
        yield 'write target operations require unique fields' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id', 'id']], 'defaultLimit' => 1, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target operations',
        ];
        yield 'write target default limit exceeds max' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 2, 'maxLimit' => 1,
                ]]]],
            ],
            'Invalid write target limits',
        ];
        yield 'write target max limit exceeds host cap' => [
            [
                'id' => 'catalog', 'name' => 'Catalog', 'version' => '0.1.0',
                'entrypoint' => 'bootstrap.php',
                'arp' => ['write' => ['targets' => [[
                    'id' => 'demo.items', 'projection' => 'demo.items.write', 'fields' => ['id'],
                    'operations' => ['CREATE' => ['id']], 'defaultLimit' => 1, 'maxLimit' => 101,
                ]]]],
            ],
            'Invalid write target limits',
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
