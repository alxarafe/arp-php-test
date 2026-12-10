<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use ArpPhpTest\Modules\ModuleManager;
use ArpPhpTest\Tests\Support\ModuleFixture;
use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModuleReadIntegrationTest extends TestCase
{
    private PDO $db;
    private DatabaseConfiguration $configuration;
    private ModuleFixture $fixture;

    protected function setUp(): void
    {
        $this->db = Database::connect(Database::integrationName());
        $this->configuration = Database::configuration(Database::integrationName());
        $this->fixture = new ModuleFixture();
        $this->db->exec('DROP TABLE IF EXISTS demo_items');
        $this->db->exec('DROP TABLE IF EXISTS mismatch_items');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
        $this->db->exec('DROP TABLE IF EXISTS demo_items');
        $this->db->exec('DROP TABLE IF EXISTS mismatch_items');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    public function testListsDefaultPageAndPaginatesWithExactBigIntegers(): void
    {
        $manager = $this->itemsManager();
        self::assertSame('demo.items', $manager->readTargets()[0]['id']);

        $first = self::success($manager->read(self::listRequest(2)));
        $records = self::records($first);
        self::assertSame([1, 2], self::ids($records));
        self::assertSame(['IT-0001', 'IT-0002'], self::codes($records));
        self::assertSame([5, 7], self::ratings($records));
        self::assertTrue(self::page($first)['hasMore']);
        $next = self::page($first)['next'];
        self::assertIsString($next);

        $second = self::success($manager->read(self::listRequest(2, $next)));
        self::assertSame([3, 9007199254740993], self::ids(self::records($second)));
        $next = self::page($second)['next'];
        self::assertIsString($next);

        $third = self::success($manager->read(self::listRequest(2, $next)));
        self::assertSame([9007199254740994], self::ids(self::records($third)));
        self::assertFalse(self::page($third)['hasMore']);
        self::assertNull(self::page($third)['next']);
    }

    public function testGetsRecordByExactIntegerKeyAndReportsAbsence(): void
    {
        $manager = $this->itemsManager();

        $found = self::readOutput(self::success($manager->read(self::getRequest(9007199254740993))));
        self::assertTrue($found['found']);
        $record = $found['record'] ?? null;
        self::assertIsArray($record);
        self::assertInstanceOf(\stdClass::class, $record['values']);
        self::assertSame('IT-BIG-01', $record['values']->code);
        self::assertSame('9', $record['values']->rating);

        $missing = self::readOutput(self::success($manager->read(self::getRequest(999))));
        self::assertFalse($missing['found']);
        self::assertArrayNotHasKey('record', $missing);
    }

    public function testCursorsAreBoundToTheServiceInstance(): void
    {
        $first = self::success($this->itemsManager()->read(self::listRequest(2)));
        $next = self::page($first)['next'];
        self::assertIsString($next);

        $result = $this->itemsManagerExisting()->read(self::listRequest(2, $next));

        self::assertSame('rejected', $result['status']);
        self::assertSame('CDS_LISTGET_INVALID_CURSOR', self::diagnosticCode($result));
    }

    public function testDeniesUndeclaredOperationBeforeReaderAccess(): void
    {
        $this->fixture->addModule(
            'readonly',
            ModuleFixture::manifest(
                'readonly',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                [
                    'physical' => ['physical.yaml'],
                    'logical' => ['logical.yaml'],
                    'projections' => ['projection.yaml'],
                ],
                null,
                [[
                    'id' => 'readonly.view',
                    'projection' => 'readonly.view',
                    'fields' => ['code'],
                    'operations' => ['GET'],
                    'defaultLimit' => 1,
                    'maxLimit' => 1,
                ]],
            ),
            '<?php return static function (): void {};',
        );
        $this->fixture->write('readonly', 'physical.yaml', "apiVersion: arp.physical/v1\n"
            . "id: readonly.table\nkind: table\nsource:\n  provider: fixture\n  dialect: test\n"
            . "  name: fixture_table\ncolumns:\n  - name: code\n"
            . "    nativeType: TEXT\n    scalarType: STRING\n");
        $this->fixture->write('readonly', 'logical.yaml', "apiVersion: arp.logical/v1\n"
            . "id: readonly.view\nphysical: readonly.table\nfields:\n  code:\n    label: Code\n");
        $this->fixture->write('readonly', 'projection.yaml', "apiVersion: arp.projection/v1\n"
            . "id: readonly.view\nsource:\n  entity: readonly.view\nfields:\n  - code\n"
            . "operations:\n  - LIST\n  - GET\n");
        $manager = new ModuleManager($this->db, $this->fixture->directory, $this->configuration);
        $manager->initialize();
        $manager->install('readonly');
        $manager->enable('readonly');

        $result = $manager->read('{"target":"readonly.view","operation":"LIST","inputs":{}}');

        self::assertSame('rejected', $result['status']);
        self::assertSame('CDS_LISTGET_UNAVAILABLE', self::diagnosticCode($result));
    }

    public function testRejectsTargetFieldsThatDoNotMatchProjection(): void
    {
        $this->fixture->addModule(
            'mismatch',
            ModuleFixture::manifest(
                'mismatch',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['logical' => ['logical.yaml'], 'projections' => ['projection.yaml']],
                [['physical' => 'mismatch.table', 'table' => 'mismatch_items']],
                [[
                    'id' => 'mismatch.view',
                    'projection' => 'mismatch.view',
                    'fields' => ['other'],
                    'operations' => ['LIST'],
                    'defaultLimit' => 1,
                    'maxLimit' => 1,
                ]],
            ),
            '<?php return static function (): void {};',
        );
        $this->fixture->write('mismatch', 'logical.yaml', "apiVersion: arp.logical/v1\n"
            . "id: mismatch.view\nphysical: mismatch.table\nfields:\n  code:\n    label: Code\n");
        $this->fixture->write('mismatch', 'projection.yaml', "apiVersion: arp.projection/v1\n"
            . "id: mismatch.view\nsource:\n  entity: mismatch.view\nfields:\n  - code\n"
            . "operations:\n  - LIST\n");
        $this->fixture->write(
            'mismatch',
            'database/install/001_table.sql',
            'CREATE TABLE IF NOT EXISTS mismatch_items ('
            . 'code VARCHAR(10) NOT NULL, PRIMARY KEY (code)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin',
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory, $this->configuration);
        $manager->initialize();
        $manager->install('mismatch');
        $manager->enable('mismatch');

        $this->expectException(DomainException::class);
        $manager->readTargets();
    }

    public function testDisabledModuleHasNoReadTargets(): void
    {
        $manager = $this->itemsManager();
        self::assertCount(1, $manager->readTargets());

        $manager->disable('items');

        self::assertSame([], $manager->readTargets());
        $result = $manager->read(self::listRequest(2));
        self::assertSame('rejected', $result['status']);
        self::assertSame('CDS_LISTGET_UNAVAILABLE', self::diagnosticCode($result));
    }

    public function testReadDoesNotModifyDataOrStructure(): void
    {
        $manager = $this->itemsManager();
        $before = $this->showCreate('demo_items');
        $rowsBefore = $this->rows();

        self::success($manager->read(self::listRequest(3)));
        self::success($manager->read(self::getRequest(1)));

        self::assertSame($before, $this->showCreate('demo_items'));
        self::assertSame($rowsBefore, $this->rows());
    }

    public function testItemsModuleRunsAlongsideCatalogWithoutObservationFallback(): void
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        $manager->install('catalog');
        $manager->install('items');
        $manager->enable('catalog');
        $manager->enable('items');

        $observed = $manager->observedCds();
        self::assertTrue($observed->isValid(), (string) json_encode($observed->issues));
        $projection = $observed->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        self::assertIsArray($projection->models);
        $ids = [];
        foreach ($projection->models as $model) {
            self::assertInstanceOf(\stdClass::class, $model);
            self::assertIsString($model->id);
            $ids[] = $model->id;
        }
        self::assertSame(['catalog.product', 'demo.items'], $ids);
        self::assertSame([1, 2], self::ids(self::records(self::success($manager->read(self::listRequest(2))))));
    }

    private function itemsManager(): ModuleManager
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        $manager->install('items');
        $manager->enable('items');
        return $manager;
    }

    private function itemsManagerExisting(): ModuleManager
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        return $manager;
    }

    private static function listRequest(int $limit, ?string $continuation = null): string
    {
        $inputs = ['limit' => $limit];
        if ($continuation !== null) {
            $inputs['continuation'] = $continuation;
        }
        return json_encode(
            ['target' => 'demo.items', 'operation' => 'LIST', 'inputs' => (object) $inputs],
            JSON_THROW_ON_ERROR,
        );
    }

    private static function getRequest(int $id): string
    {
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'GET',
            'inputs' => [
                'key' => [
                    'components' => [[
                        'field' => 'id',
                        'type' => 'INTEGER',
                        'value' => (string) $id,
                    ]],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<mixed> $result
     * @return array<mixed>
     */
    private static function success(array $result): array
    {
        self::assertSame('success', $result['status'], (string) json_encode($result));
        return $result;
    }

    /** @param array<mixed> $result */
    private static function diagnosticCode(array $result): string
    {
        self::assertIsArray($result['diagnostics']);
        $diagnostic = $result['diagnostics'][0] ?? null;
        self::assertIsArray($diagnostic);
        $code = $diagnostic['code'] ?? null;
        self::assertIsString($code);
        return $code;
    }

    /**
     * @param array<mixed> $result
     * @return list<array<mixed>>
     */
    private static function records(array $result): array
    {
        $output = self::readOutput($result);
        $records = $output['records'] ?? null;
        self::assertIsArray($records);
        $result = [];
        foreach ($records as $record) {
            self::assertIsArray($record);
            $result[] = $record;
        }
        return $result;
    }

    /**
     * @param array<mixed> $result
     * @return array<mixed>
     */
    private static function page(array $result): array
    {
        $output = self::readOutput($result);
        $page = $output['page'] ?? null;
        self::assertIsArray($page);
        return $page;
    }

    /**
     * @param array<mixed> $result
     * @return array<mixed>
     */
    private static function readOutput(array $result): array
    {
        $output = $result['output'] ?? null;
        self::assertIsArray($output);
        return $output;
    }

    /** @param list<array<mixed>> $records
     *  @return list<int>
     */
    private static function ids(array $records): array
    {
        return array_map(
            static fn (array $record): int => (int) self::componentValue($record, 0),
            $records,
        );
    }

    /** @param list<array<mixed>> $records
     *  @return list<string>
     */
    private static function codes(array $records): array
    {
        return array_map(static function (array $record): string {
            self::assertInstanceOf(\stdClass::class, $record['values']);
            $value = $record['values']->code;
            self::assertIsString($value);
            return $value;
        }, $records);
    }

    /** @param list<array<mixed>> $records
     *  @return list<int>
     */
    private static function ratings(array $records): array
    {
        return array_map(static function (array $record): int {
            self::assertInstanceOf(\stdClass::class, $record['values']);
            $value = $record['values']->rating;
            self::assertIsString($value);
            return (int) $value;
        }, $records);
    }

    /** @param array<mixed> $record */
    private static function componentValue(array $record, int $index): string
    {
        $key = $record['key'];
        self::assertIsArray($key);
        $components = $key['components'];
        self::assertIsArray($components);
        $component = $components[$index];
        self::assertIsArray($component);
        $value = $component['value'];
        self::assertIsString($value);
        return $value;
    }

    private function showCreate(string $table): string
    {
        $statement = $this->db->query('SHOW CREATE TABLE ' . $table);
        if ($statement === false) {
            self::fail('Cannot read table definition');
        }
        $row = $statement->fetch(PDO::FETCH_NUM);
        self::assertIsArray($row);
        self::assertArrayHasKey(1, $row);
        self::assertIsString($row[1]);
        return $row[1];
    }

    /** @return list<array<mixed>> */
    private function rows(): array
    {
        $statement = $this->db->query('SELECT id, code, rating FROM demo_items ORDER BY id');
        if ($statement === false) {
            self::fail('Cannot read demo_items');
        }
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            self::assertIsArray($row);
            $result[] = $row;
        }
        return $result;
    }
}
