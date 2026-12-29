<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Infrastructure\DatabaseConfiguration;
use ArpPhpTest\Modules\EffectiveCds;
use ArpPhpTest\Modules\ModuleDiscovery;
use ArpPhpTest\Modules\ModuleObservedCdsCatalog;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PHPUnit\Framework\TestCase;

final class ModuleObservedCdsCatalogTest extends TestCase
{
    private ModuleFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new ModuleFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
    }

    public function testNoDeclarationsYieldsValidEmptyObservedCatalog(): void
    {
        $this->fixture->addModule('alpha', ModuleFixture::manifest('alpha'), self::bootstrap());

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = self::projection($effective);
        self::assertSame([], self::modelIds($projection));
        self::assertSame([], self::projectionIds($projection));
    }

    public function testObservedModeDoesNotUseStaticPhysicalDefinitions(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['physical' => ['missing-physical.yaml'], 'logical' => ['logical.yaml']],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'logical.yaml', self::logical('alpha.model', 'alpha.table'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        $issue = self::firstIssue(self::projection($effective));
        self::assertSame('CDS_READ_REFERENCE_NOT_FOUND', $issue->code);
        self::assertStringContainsString('module:alpha:logical:logical.yaml', self::stringValue($issue->at));
    }

    public function testInvalidLogicalSourcePreservesArpIntakeDiagnostic(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['logical' => ['logical.yaml']],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'logical.yaml', "apiVersion: arp.logical/v1\nid: [\n");

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->result);
        $issue = $effective->issues[0];
        self::assertSame('CDS_READ_SOURCE_INVALID', $issue['code']);
        self::assertStringContainsString('module:alpha:logical:logical.yaml', self::stringValue($issue['at']));
    }

    public function testMissingProjectionSourcePreservesModuleSourceCode(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['projections' => ['missing.yaml']],
            ),
            self::bootstrap(),
        );

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->result);
        self::assertSame('MODULE_CDS_NOT_FOUND', $effective->issues[0]['code']);
        $sourceId = self::stringValue($effective->issues[0]['sourceId']);
        self::assertStringContainsString('module:alpha:projections:missing.yaml', $sourceId);
    }

    public function testDictionaryFailureStopsBeforeObservation(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                ['invalid.yaml'],
                ['logical' => ['logical.yaml']],
                [['physical' => 'alpha.table', 'table' => 'missing_table']],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'invalid.yaml', "apiVersion: arp.dictionary/v1\nelements: []\n");
        $this->fixture->write('alpha', 'logical.yaml', self::logical('alpha.model', 'alpha.table'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->result);
        self::assertSame('DICTIONARY_DOCUMENT_INVALID', $effective->issues[0]['code']);
        self::assertSame('module:alpha', $effective->issues[0]['providerId']);
    }

    public function testCombinedBudgetUsesArpDiagnosticBeforeObservation(): void
    {
        $observations = [];
        for ($i = 0; $i < 256; $i++) {
            $observations[] = ['physical' => "alpha.table{$i}", 'table' => "missing_table{$i}"];
        }
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['logical' => ['logical.yaml']],
                $observations,
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'logical.yaml', self::logical('alpha.model', 'alpha.table0'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->result);
        self::assertSame('CDS_READ_LIMIT', $effective->issues[0]['code']);
    }

    public function testWriteOnlySourceIsSelectedOnlyForWriteCatalog(): void
    {
        $manifest = ModuleFixture::manifest('alpha')
            . "arp:\n  write:\n    projections:\n      - write.yaml\n";
        $this->fixture->addModule('alpha', $manifest, self::bootstrap());
        $this->fixture->write('alpha', 'write.yaml', "id: [\n");
        $modules = (new ModuleDiscovery($this->fixture->directory))->discover();
        $database = new DatabaseConfiguration('db', 3306, 'arp-php-test-integration', 'arp', 'secret');
        $catalog = new ModuleObservedCdsCatalog($database);

        self::assertTrue($catalog->readCatalog($modules)->resolve()->valid);
        $write = $catalog->writeCatalog($modules)->resolve();
        self::assertFalse($write->valid);
        $projection = $write->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_SOURCE_INVALID', $issue->code);
        self::assertStringContainsString('module:alpha:projections:write.yaml', self::stringValue($issue->at));
    }

    public function testRepositoryCatalogDeclaresObservableTable(): void
    {
        $discovered = (new ModuleDiscovery(dirname(__DIR__, 2) . '/modules'))->discover();
        $catalog = $discovered['catalog'];

        self::assertSame(
            [['physical' => 'catalog.products', 'table' => 'catalog_products']],
            $catalog->observations,
        );
    }

    private function build(): EffectiveCds
    {
        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();
        $database = new DatabaseConfiguration('db', 3306, 'arp-php-test-integration', 'arp', 'secret');
        return (new ModuleObservedCdsCatalog($database))->build($discovered);
    }

    private static function projection(EffectiveCds $effective): \stdClass
    {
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

    private static function bootstrap(): string
    {
        return '<?php return static function (): void {};';
    }

    private static function logical(string $id, string $physical): string
    {
        return "apiVersion: arp.logical/v1\n"
            . "id: {$id}\n"
            . "physical: {$physical}\n"
            . "fields:\n"
            . "  code:\n"
            . "    label: Value\n";
    }

    private static function stringValue(mixed $value): string
    {
        self::assertIsString($value);
        return $value;
    }
}
