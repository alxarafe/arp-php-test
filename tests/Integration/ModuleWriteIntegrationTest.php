<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use ArpPhpTest\Modules\EffectiveCds;
use ArpPhpTest\Modules\ModuleManager;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModuleWriteIntegrationTest extends TestCase
{
    private PDO $db;
    private DatabaseConfiguration $configuration;

    protected function setUp(): void
    {
        $this->db = Database::connect(Database::integrationName());
        $this->configuration = Database::configuration(Database::integrationName());
        $this->db->exec('DROP TABLE IF EXISTS demo_items');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    protected function tearDown(): void
    {
        $this->db->exec('DROP TABLE IF EXISTS demo_items');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    public function testCreatesAndReadsRecordWithExactBigIntegerKey(): void
    {
        $manager = $this->itemsManager();

        $created = self::success($manager->write(self::createRequest(
            '9007199254740995',
            'IT-NEW-01',
            '4',
        )));
        $output = self::resultOutput($created);
        self::assertTrue($output['created'] ?? null);
        self::assertSame('9007199254740995', self::keyValue($created));

        $read = self::success($manager->read(self::getRequest('9007199254740995')));
        $values = self::values($read);
        self::assertSame('9007199254740995', $values->id);
        self::assertSame('IT-NEW-01', $values->code);
        self::assertSame('4', $values->rating);

        $row = $this->row('9007199254740995');
        self::assertNotNull($row);
        self::assertSame('IT-NEW-01', self::dbString($row['code']));
        self::assertSame('4', self::dbString($row['rating']));
    }

    public function testRejectsDuplicateKeyWithoutPersisting(): void
    {
        $manager = $this->itemsManager();
        $before = $this->rows();

        $result = $manager->write(self::createRequest('1', 'IT-DUP-01', '4'));

        self::assertSame('rejected', $result['status']);
        self::assertSame('CONSTRAINT_REJECTED', self::diagnosticCode($result));
        self::assertSame($before, $this->rows());
    }

    public function testRejectsInvalidUnknownAndMissingValuesWithoutPersisting(): void
    {
        $manager = $this->itemsManager();
        $before = $this->rows();

        $cases = [
            self::createRequest('9007199254740996', 'BAD CODE', '4'),
            self::createRequest('9007199254740997', 'IT-OK-01', '11'),
            self::createRequest('9007199254740998', 'IT-OK-02', '4', ['extra' => 'value']),
            self::createRequest('9007199254740999', 'IT-OK-03', null),
            '{"target":"demo.items","operation":"UPDATE","inputs":{"key":{"components":'
                . '[{"field":"id","type":"INTEGER","value":"1"}]},"changes":{"rating":"6"}}}',
        ];
        $expected = [
            'INVALID_VALUE',
            'INVALID_VALUE',
            'UNAVAILABLE',
            'REQUIRED_VALUE',
            'INPUT_SHAPE',
        ];

        foreach ($cases as $index => $request) {
            $result = $manager->write($request);
            self::assertSame('rejected', $result['status'], (string) json_encode($result));
            self::assertSame($expected[$index], self::diagnosticCode($result));
        }

        self::assertSame($before, $this->rows());
    }

    public function testUpdatesRatingWithBaseline(): void
    {
        $manager = $this->itemsManager();

        $result = self::success($manager->write(self::updateRequest('1', '6', '5')));
        self::assertTrue(self::resultOutput($result)['changed'] ?? null);

        $read = self::success($manager->read(self::getRequest('1')));
        self::assertSame('6', self::values($read)->rating);
        $row = $this->row('1');
        self::assertNotNull($row);
        self::assertSame('6', self::dbString($row['rating']));
    }

    public function testRejectsPrimaryKeyAndUnauthorizedFieldChanges(): void
    {
        $manager = $this->itemsManager();
        $before = $this->rows();

        $primary = $manager->write(self::updateForKeyAndChange('id', '2', '1'));
        self::assertSame('rejected', $primary['status']);
        self::assertSame('UNAVAILABLE', self::diagnosticCode($primary));

        $code = $manager->write(self::updateForKeyAndChange('code', 'ZZ-0001', 'IT-0001'));
        self::assertSame('rejected', $code['status']);
        self::assertSame('UNAVAILABLE', self::diagnosticCode($code));

        self::assertSame($before, $this->rows());
    }

    public function testDeleteIsRejected(): void
    {
        $manager = $this->itemsManager();
        $before = $this->rows();

        $result = $manager->write(self::deleteRequest('1'));

        self::assertSame('rejected', $result['status']);
        self::assertSame('UNAVAILABLE', self::diagnosticCode($result));
        self::assertSame($before, $this->rows());
    }

    public function testUpdateConflictReportsConflictAndPreservesThirdPartyChange(): void
    {
        $manager = $this->itemsManager();
        $this->db->exec("UPDATE demo_items SET rating = 8 WHERE id = 1");

        $result = $manager->write(self::updateRequest('1', '6', '5'));

        self::assertSame('conflict', $result['status'], (string) json_encode($result));
        self::assertSame('CONCURRENT_CHANGE', $result['conflictCode'] ?? null);
        $conflicts = $result['conflicts'] ?? null;
        self::assertIsArray($conflicts);
        $conflict = $conflicts[0] ?? null;
        self::assertIsArray($conflict);
        self::assertSame('rating', $conflict['field'] ?? null);
        self::assertSame('5', $conflict['original'] ?? null);
        self::assertSame('8', $conflict['actual'] ?? null);
        self::assertSame('6', $conflict['proposed'] ?? null);
        $row = $this->row('1');
        self::assertNotNull($row);
        self::assertSame('8', self::dbString($row['rating']));
    }

    public function testUpdatePreservesIndependentThirdPartyChange(): void
    {
        $manager = $this->itemsManager();
        $this->db->exec("UPDATE demo_items SET code = 'ZZ-0001' WHERE id = 2");

        self::success($manager->write(self::updateRequest('2', '8', '7')));

        $read = self::success($manager->read(self::getRequest('2')));
        $values = self::values($read);
        self::assertSame('ZZ-0001', $values->code);
        self::assertSame('8', $values->rating);
    }

    public function testDisabledModuleHasNoWriteTargetsAndRejectsWrites(): void
    {
        $manager = $this->itemsManager();
        self::assertCount(1, $manager->writeTargets());

        $manager->disable('items');
        $before = $this->rows();

        self::assertSame([], $manager->writeTargets());
        $result = $manager->write(self::createRequest('9007199254740996', 'IT-OFF-01', '4'));
        self::assertSame('rejected', $result['status']);
        self::assertSame('UNAVAILABLE', self::diagnosticCode($result));
        self::assertSame($before, $this->rows());
    }

    public function testStaleWriteServiceCannotWriteAfterDisable(): void
    {
        $manager = $this->itemsManager();
        $service = $manager->writeService();
        self::assertSame('demo.items', $service->targets()[0]['id']);
        $before = $this->rows();

        $manager->disable('items');

        $result = $service->invoke(self::createRequest('9007199254740996', 'IT-STALE-01', '4'));
        self::assertSame('rejected', $result['status'], (string) json_encode($result));
        self::assertSame('UNAVAILABLE', self::diagnosticCode($result));
        self::assertSame($before, $this->rows());
    }

    public function testReadCatalogsStayValidAndDoNotPublishWriteProjection(): void
    {
        $manager = $this->itemsManager();

        $observed = $manager->observedCds();
        self::assertTrue($observed->isValid(), (string) json_encode($observed->issues));
        self::assertSame(['demo.items.public'], self::projectionIds($observed));

        $static = $manager->effectiveCds();
        self::assertTrue($static->isValid(), (string) json_encode($static->issues));
        self::assertSame(['demo.items.public'], self::projectionIds($static));

        $list = self::success($manager->read('{"target":"demo.items","operation":"LIST","inputs":{}}'));
        $records = self::resultOutput($list)['records'] ?? null;
        self::assertIsArray($records);
        self::assertCount(2, $records);
    }

    private function itemsManager(): ModuleManager
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        $manager->install('items');
        $manager->enable('items');
        return $manager;
    }

    /**
     * @param array<string, string>|null $overrides
     */
    private static function createRequest(
        string $id,
        string $code,
        ?string $rating,
        ?array $overrides = null,
    ): string {
        $values = ['id' => $id, 'code' => $code];
        if ($rating !== null) {
            $values['rating'] = $rating;
        }
        if ($overrides !== null) {
            $values += $overrides;
        }
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'CREATE',
            'inputs' => ['values' => (object) $values],
        ], JSON_THROW_ON_ERROR);
    }

    private static function updateRequest(string $id, string $rating, string $baseline): string
    {
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'UPDATE',
            'inputs' => [
                'key' => self::key($id),
                'changes' => (object) ['rating' => $rating],
                'baseline' => (object) ['rating' => $baseline],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private static function updateForKeyAndChange(string $field, string $value, string $baseline): string
    {
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'UPDATE',
            'inputs' => [
                'key' => self::key('1'),
                'changes' => (object) [$field => $value],
                'baseline' => (object) [$field => $baseline],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private static function getRequest(string $id): string
    {
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'GET',
            'inputs' => ['key' => self::key($id)],
        ], JSON_THROW_ON_ERROR);
    }

    private static function deleteRequest(string $id): string
    {
        return json_encode([
            'target' => 'demo.items',
            'operation' => 'DELETE',
            'inputs' => ['key' => self::key($id)],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{components: list<array{field: string, type: string, value: string}>}
     */
    private static function key(string $id): array
    {
        return [
            'components' => [[
                'field' => 'id',
                'type' => 'INTEGER',
                'value' => $id,
            ]],
        ];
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
     * @return array<mixed>
     */
    private static function resultOutput(array $result): array
    {
        $output = $result['output'] ?? null;
        self::assertIsArray($output);
        return $output;
    }

    private static function dbString(mixed $value): string
    {
        if (!is_scalar($value)) {
            self::fail('Expected a scalar database value');
        }
        return (string) $value;
    }

    /** @param array<mixed> $result */
    private static function values(array $result): \stdClass
    {
        $output = self::resultOutput($result);
        self::assertTrue($output['found'] ?? null);
        $record = $output['record'] ?? null;
        self::assertIsArray($record);
        $values = $record['values'] ?? null;
        self::assertInstanceOf(\stdClass::class, $values);
        return $values;
    }

    /** @param array<mixed> $result */
    private static function keyValue(array $result): string
    {
        $output = self::resultOutput($result);
        $key = $output['key'] ?? null;
        self::assertIsArray($key);
        $components = $key['components'] ?? null;
        self::assertIsArray($components);
        $component = $components[0] ?? null;
        self::assertIsArray($component);
        $value = $component['value'] ?? null;
        self::assertIsString($value);
        return $value;
    }

    /** @return list<string> */
    private static function projectionIds(EffectiveCds $effective): array
    {
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        self::assertIsArray($projection->projections);
        $ids = [];
        foreach ($projection->projections as $view) {
            self::assertInstanceOf(\stdClass::class, $view);
            self::assertIsString($view->id);
            $ids[] = $view->id;
        }
        sort($ids, SORT_STRING);
        return $ids;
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

    /** @return array<mixed>|null */
    private function row(string $id): ?array
    {
        $statement = $this->db->prepare('SELECT id, code, rating FROM demo_items WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return $row;
    }
}
