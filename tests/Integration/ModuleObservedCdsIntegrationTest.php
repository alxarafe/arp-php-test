<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use ArpPhpTest\Modules\EffectiveCds;
use ArpPhpTest\Modules\ModuleManager;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModuleObservedCdsIntegrationTest extends TestCase
{
    private PDO $db;
    private DatabaseConfiguration $configuration;
    private ModuleFixture $fixture;

    protected function setUp(): void
    {
        $this->db = Database::connect(Database::integrationName());
        $this->configuration = Database::configuration(Database::integrationName());
        $this->fixture = new ModuleFixture();
        $this->dropFixtureTables();
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
        $this->dropFixtureTables();
    }

    public function testObservesCatalogProductsFromRealMariaDb(): void
    {
        $manager = $this->catalogManager();

        $projection = self::projection($manager->observedCds());

        self::assertSame(['catalog.product'], self::modelIds($projection));
        self::assertSame(['catalog.product.view'], self::projectionIds($projection));
        $model = self::firstModel($projection);
        self::assertSame('catalog.product', $model->id);
        self::assertIsArray($model->fields);
        self::assertCount(2, $model->fields);
        $physical = self::object($model->physical);
        self::assertSame('catalog.products', self::stringValue($physical->id));
        $source = self::object($physical->source);
        self::assertSame('mariadb', self::stringValue($source->dialect));
        self::assertSame('catalog_products', self::stringValue($source->name));
        self::assertSame(Database::integrationName(), self::stringValue($source->schema));
        self::assertSame(['sku'], self::arrayValue($physical->primaryKey));
        self::assertCount(2, self::arrayValue($physical->columns));

        $skuPhysical = self::object(self::field($model, 'sku')->physical);
        self::assertSame('varchar(10)', self::stringValue($skuPhysical->nativeType));
        self::assertFalse($skuPhysical->nullable);
        self::assertSame(1, $skuPhysical->ordinal);
        self::assertSame('catalog.product.sku', self::stringValue(self::field($model, 'sku')->dictionary));

        $namePhysical = self::object(self::field($model, 'name')->physical);
        self::assertSame('varchar(150)', self::stringValue($namePhysical->nativeType));
        self::assertFalse($namePhysical->nullable);
        self::assertSame(2, $namePhysical->ordinal);
    }

    public function testObservationDoesNotModifyDataOrStructure(): void
    {
        $manager = $this->catalogManager();
        $this->db->exec("INSERT INTO catalog_products (sku, name) VALUES ('ABC1234567', 'Sample')");
        $before = $this->showCreate('catalog_products');

        self::assertTrue($manager->observedCds()->isValid());

        self::assertSame($before, $this->showCreate('catalog_products'));
        $statement = $this->db->query('SELECT sku, name FROM catalog_products');
        self::assertNotFalse($statement);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame([['sku' => 'ABC1234567', 'name' => 'Sample']], $rows);
    }

    public function testObserverUsesFreshConnectionAndIgnoresManagerTransaction(): void
    {
        $manager = $this->catalogManager();

        self::assertTrue($this->db->beginTransaction());
        try {
            $effective = $manager->observedCds();
            self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
            self::assertTrue($this->db->inTransaction());
        } finally {
            $this->db->rollBack();
        }
    }

    public function testExcludesInstalledButDisabledAndNonInstalledModules(): void
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        $manager->install('catalog');

        self::assertSame([], self::modelIds(self::projection($manager->observedCds())));

        $manager->enable('catalog');
        self::assertSame(['catalog.product'], self::modelIds(self::projection($manager->observedCds())));

        $manager->disable('catalog');
        self::assertSame([], self::modelIds(self::projection($manager->observedCds())));
    }

    public function testComposesObservationsFromMultipleModules(): void
    {
        $this->addObservedModule('alpha', 'alpha_items');
        $this->addObservedModule('beta', 'beta_items');
        $manager = new ModuleManager($this->db, $this->fixture->directory, $this->configuration);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');
        $manager->enable('alpha');
        $manager->enable('beta');

        $projection = self::projection($manager->observedCds());

        self::assertSame(['alpha.model', 'beta.model'], self::modelIds($projection));
        self::assertSame(['alpha.view', 'beta.view'], self::projectionIds($projection));
        foreach (self::arrayValue($projection->models) as $model) {
            $module = self::object($model);
            $physical = self::object(self::field($module, 'code')->physical);
            self::assertSame('varchar(10)', self::stringValue($physical->nativeType));
        }
    }

    public function testMissingTableFailsWithoutPartialResults(): void
    {
        $this->addObservedModule('alpha', 'alpha_items', true);
        $this->addObservedModule('beta', 'missing_table', false);
        $manager = new ModuleManager($this->db, $this->fixture->directory, $this->configuration);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');
        $manager->enable('alpha');
        $manager->enable('beta');

        $effective = $manager->observedCds();

        self::assertFalse($effective->isValid());
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_OBSERVATION_FAILED', $issue->code);
        self::assertStringContainsString('module:beta:beta.table', self::stringValue($issue->at));
        self::assertFalse(property_exists($projection, 'models'));
    }

    public function testDetectsPhysicalChangesAfterRebuilding(): void
    {
        $manager = $this->catalogManager();
        $first = self::projection($manager->observedCds());
        $name = self::object(self::field(self::firstModel($first), 'name')->physical);
        self::assertSame('varchar(150)', self::stringValue($name->nativeType));

        $this->db->exec('ALTER TABLE catalog_products MODIFY name VARCHAR(200) NOT NULL');

        $second = self::projection($manager->observedCds());
        $name = self::object(self::field(self::firstModel($second), 'name')->physical);
        self::assertSame('varchar(200)', self::stringValue($name->nativeType));
    }

    public function testFailedObservationDoesNotFallbackToStaticDefinition(): void
    {
        $manager = $this->catalogManager();
        $this->db->exec('DROP TABLE IF EXISTS catalog_stock_references');
        $this->db->exec('DROP TABLE IF EXISTS catalog_products');

        $effective = $manager->observedCds();

        self::assertFalse($effective->isValid());
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_OBSERVATION_FAILED', $issue->code);
        self::assertFalse(property_exists($projection, 'models'));
    }

    public function testRejectsDuplicatePhysicalIdentifiersAcrossModules(): void
    {
        $this->addObservedModule('alpha', 'alpha_items', true, 'shared.table');
        $this->addObservedModule('beta', 'beta_items', true, 'shared.table');
        $manager = new ModuleManager($this->db, $this->fixture->directory, $this->configuration);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');
        $manager->enable('alpha');
        $manager->enable('beta');

        $effective = $manager->observedCds();

        self::assertFalse($effective->isValid());
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        self::assertSame('CDS_READ_DUPLICATE_ID', self::firstIssue($projection)->code);
    }

    public function testDeclarativeCdsStillBuildsAlongsideObservationDeclarations(): void
    {
        $manager = $this->catalogManager();

        $declared = $manager->effectiveCds();
        self::assertTrue($declared->isValid(), (string) json_encode($declared->issues));
        self::assertSame(['catalog.product'], self::modelIds(self::projection($declared)));
        $model = self::firstModel(self::projection($declared));
        $physical = self::object(self::field($model, 'sku')->physical);
        self::assertSame('CHAR(10)', self::stringValue($physical->nativeType));
    }

    private function catalogManager(): ModuleManager
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules', $this->configuration);
        $manager->initialize();
        $manager->install('catalog');
        $manager->enable('catalog');
        return $manager;
    }

    private function addObservedModule(
        string $id,
        string $table,
        bool $createTable = true,
        ?string $physicalId = null,
    ): void {
        $physicalId ??= $id . '.table';
        $this->fixture->addModule(
            $id,
            ModuleFixture::manifest(
                $id,
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['logical' => ['logical.yaml'], 'projections' => ['projection.yaml']],
                [['physical' => $physicalId, 'table' => $table]],
            ),
            '<?php return static function (): void {};',
        );
        $this->fixture->write(
            $id,
            'logical.yaml',
            "apiVersion: arp.logical/v1\n"
            . "id: {$id}.model\n"
            . "physical: {$id}.table\n"
            . "fields:\n"
            . "  code:\n"
            . "    label: Code\n",
        );
        $this->fixture->write(
            $id,
            'projection.yaml',
            "apiVersion: arp.projection/v1\n"
            . "id: {$id}.view\n"
            . "source:\n"
            . "  entity: {$id}.model\n"
            . "fields:\n"
            . "  - code\n"
            . "operations:\n"
            . "  - LIST\n",
        );
        if ($createTable) {
            $this->fixture->write(
                $id,
                'database/install/001_table.sql',
                "CREATE TABLE IF NOT EXISTS {$table} ("
                . 'code VARCHAR(10) NOT NULL, PRIMARY KEY (code)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin',
            );
        }
    }

    private function dropFixtureTables(): void
    {
        $this->db->exec('DROP TABLE IF EXISTS catalog_stock_references');
        $this->db->exec('DROP TABLE IF EXISTS catalog_products');
        $this->db->exec('DROP TABLE IF EXISTS alpha_items');
        $this->db->exec('DROP TABLE IF EXISTS beta_items');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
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

    private static function projection(EffectiveCds $effective): \stdClass
    {
        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        return $projection;
    }

    private static function firstIssue(\stdClass $projection): \stdClass
    {
        self::assertIsArray($projection->issues);
        $issue = $projection->issues[0] ?? null;
        self::assertInstanceOf(\stdClass::class, $issue);
        return $issue;
    }

    /** @return list<string> */
    private static function modelIds(\stdClass $projection): array
    {
        self::assertIsArray($projection->models);
        $ids = [];
        foreach ($projection->models as $model) {
            self::assertInstanceOf(\stdClass::class, $model);
            self::assertIsString($model->id);
            $ids[] = $model->id;
        }
        return $ids;
    }

    /** @return list<string> */
    private static function projectionIds(\stdClass $projection): array
    {
        self::assertIsArray($projection->projections);
        $ids = [];
        foreach ($projection->projections as $view) {
            self::assertInstanceOf(\stdClass::class, $view);
            self::assertIsString($view->id);
            $ids[] = $view->id;
        }
        return $ids;
    }

    private static function firstModel(\stdClass $projection): \stdClass
    {
        self::assertIsArray($projection->models);
        $model = $projection->models[0] ?? null;
        self::assertInstanceOf(\stdClass::class, $model);
        return $model;
    }

    private static function field(\stdClass $model, string $name): \stdClass
    {
        self::assertIsArray($model->fields);
        foreach ($model->fields as $field) {
            $candidate = self::object($field);
            if ($candidate->name === $name) {
                return $candidate;
            }
        }
        self::fail("Field not found: {$name}");
    }

    private static function object(mixed $value): \stdClass
    {
        self::assertInstanceOf(\stdClass::class, $value);
        return $value;
    }

    /** @return array<mixed> */
    private static function arrayValue(mixed $value): array
    {
        self::assertIsArray($value);
        return $value;
    }

    private static function stringValue(mixed $value): string
    {
        self::assertIsString($value);
        return $value;
    }
}
