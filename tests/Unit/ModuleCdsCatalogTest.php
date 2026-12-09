<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\EffectiveCds;
use ArpPhpTest\Modules\ModuleCdsCatalog;
use ArpPhpTest\Modules\ModuleDiscovery;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PHPUnit\Framework\TestCase;

final class ModuleCdsCatalogTest extends TestCase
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

    public function testModuleWithoutCdsDeclarationsYieldsEmptyValidMetadata(): void
    {
        $this->fixture->addModule('alpha', ModuleFixture::manifest('alpha'), self::bootstrap());

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = self::projection($effective);
        self::assertSame([], self::modelIds($projection));
        self::assertSame([], self::projectionIds($projection));
    }

    public function testComposesDefinitionsFromMultipleModules(): void
    {
        $this->addCdsModule('alpha');
        $this->addCdsModule('beta');

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = self::projection($effective);
        self::assertSame(['alpha.model', 'beta.model'], self::modelIds($projection));
        self::assertSame(['alpha.view', 'beta.view'], self::projectionIds($projection));
    }

    public function testResolvesDictionaryModelAndProjectionReferences(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                ['status.yaml'],
                [
                    'physical' => ['physical.yaml'],
                    'logical' => ['logical.yaml'],
                    'projections' => ['projection.yaml'],
                ],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'status.yaml', self::enumDictionary('alpha.status'));
        $this->fixture->write('alpha', 'physical.yaml', self::physical('alpha.table', 'status'));
        $this->fixture->write(
            'alpha',
            'logical.yaml',
            self::logical('alpha.model', 'alpha.table', 'status', 'alpha.status'),
        );
        $this->fixture->write(
            'alpha',
            'projection.yaml',
            self::projectionDocument('alpha.view', 'alpha.model', 'status'),
        );

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = self::projection($effective);
        self::assertSame(['alpha.model'], self::modelIds($projection));
        self::assertSame(['alpha.view'], self::projectionIds($projection));
        self::assertIsArray($projection->models);
        $model = $projection->models[0];
        self::assertInstanceOf(\stdClass::class, $model);
        self::assertIsArray($model->fields);
        $field = $model->fields[0];
        self::assertInstanceOf(\stdClass::class, $field);
        self::assertSame('alpha.status', $field->dictionary);
        self::assertSame('ENUM', $field->type);
        self::assertIsArray($projection->projections);
        $view = $projection->projections[0];
        self::assertInstanceOf(\stdClass::class, $view);
        self::assertSame('alpha.model', $view->entity);
        self::assertIsArray($view->fields);
        $viewField = $view->fields[0];
        self::assertInstanceOf(\stdClass::class, $viewField);
        self::assertSame('status', $viewField->name);
    }

    public function testDetectsDuplicateIdentifiersWithSourceProvenance(): void
    {
        $this->addCdsModule('alpha', 'shared.table');
        $this->addCdsModule('beta', 'shared.table');

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        $projection = self::projection($effective);
        self::assertFalse($projection->valid);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_DUPLICATE_ID', $issue->code);
        self::assertIsString($issue->at);
        self::assertStringContainsString('module:beta:physical:physical.yaml', $issue->at);
    }

    public function testReportsMissingReferencesWithoutPartialMetadata(): void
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
        $this->fixture->write('alpha', 'logical.yaml', self::logical('alpha.model', 'missing.table'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        $projection = self::projection($effective);
        self::assertFalse($projection->valid);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_REFERENCE_NOT_FOUND', $issue->code);
        self::assertIsString($issue->at);
        self::assertStringContainsString('module:alpha:logical:logical.yaml', $issue->at);
        self::assertFalse(property_exists($projection, 'models'));
    }

    public function testReportsInvalidSourcePreservingArpDiagnostics(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['physical' => ['physical.yaml']],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'physical.yaml', "apiVersion: arp.physical/v1\nid: [\n");

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        $projection = self::projection($effective);
        $issue = self::firstIssue($projection);
        self::assertSame('CDS_READ_SOURCE_INVALID', $issue->code);
        self::assertIsString($issue->at);
        self::assertStringContainsString('module:alpha:physical:physical.yaml', $issue->at);
    }

    public function testReportsMissingAndUnsafeSourcesWithoutResult(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['physical' => ['missing.yaml']],
            ),
            self::bootstrap(),
        );
        $missing = $this->build();
        self::assertFalse($missing->isValid());
        self::assertNull($missing->result);
        $issue = $missing->issues[0];
        self::assertSame('MODULE_CDS_NOT_FOUND', $issue['code']);
        $sourceId = $issue['sourceId'] ?? null;
        self::assertIsString($sourceId);
        self::assertStringContainsString('module:alpha', $sourceId);

        $this->fixture->removeModule('alpha');
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest(
                'beta',
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                ['physical' => ['linked.yaml']],
            ),
            self::bootstrap(),
        );
        $outside = $this->fixture->directory . '/outside.yaml';
        file_put_contents($outside, self::physical('beta.table'));
        symlink($outside, $this->fixture->modulePath('beta', 'linked.yaml'));

        $unsafe = $this->build();
        self::assertFalse($unsafe->isValid());
        self::assertNull($unsafe->result);
        self::assertSame('MODULE_CDS_UNSAFE_PATH', $unsafe->issues[0]['code']);
    }

    public function testFailsBeforeCdsWhenDictionaryCatalogIsInvalid(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest(
                'alpha',
                [],
                '1.0.0',
                'bootstrap.php',
                ['invalid.yaml'],
                [
                    'physical' => ['physical.yaml'],
                    'logical' => ['logical.yaml'],
                    'projections' => ['projection.yaml'],
                ],
            ),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'invalid.yaml', "apiVersion: arp.dictionary/v1\nelements: []\n");
        $this->fixture->write('alpha', 'physical.yaml', self::physical('alpha.table'));
        $this->fixture->write('alpha', 'logical.yaml', self::logical('alpha.model', 'alpha.table'));
        $this->fixture->write('alpha', 'projection.yaml', self::projectionDocument('alpha.view', 'alpha.model'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->result);
        self::assertSame('DICTIONARY_DOCUMENT_INVALID', $effective->issues[0]['code']);
        self::assertSame('module:alpha', $effective->issues[0]['providerId']);
    }

    public function testRepositoryCatalogModuleCdsBuilds(): void
    {
        $discovered = (new ModuleDiscovery(dirname(__DIR__, 2) . '/modules'))->discover();
        $effective = (new ModuleCdsCatalog())->build($discovered);

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = self::projection($effective);
        self::assertSame(['catalog.product', 'demo.items'], self::modelIds($projection));
        self::assertSame(['catalog.product.view', 'demo.items.public'], self::projectionIds($projection));
        self::assertIsArray($projection->models);
        $model = $projection->models[0];
        self::assertInstanceOf(\stdClass::class, $model);
        self::assertIsArray($model->fields);
        $field = null;
        foreach ($model->fields as $candidate) {
            self::assertInstanceOf(\stdClass::class, $candidate);
            if ($candidate->name === 'sku') {
                $field = $candidate;
            }
        }
        self::assertInstanceOf(\stdClass::class, $field);
        self::assertSame('catalog.product.sku', $field->dictionary);
    }

    private function build(): EffectiveCds
    {
        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();
        return (new ModuleCdsCatalog())->build($discovered);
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

    private function addCdsModule(string $id, ?string $physicalId = null): void
    {
        $this->fixture->addModule(
            $id,
            ModuleFixture::manifest(
                $id,
                [],
                '1.0.0',
                'bootstrap.php',
                null,
                [
                    'physical' => ['physical.yaml'],
                    'logical' => ['logical.yaml'],
                    'projections' => ['projection.yaml'],
                ],
            ),
            self::bootstrap(),
        );
        $this->fixture->write($id, 'physical.yaml', self::physical($physicalId ?? $id . '.table'));
        $this->fixture->write($id, 'logical.yaml', self::logical($id . '.model', $physicalId ?? $id . '.table'));
        $this->fixture->write($id, 'projection.yaml', self::projectionDocument($id . '.view', $id . '.model'));
    }

    private static function bootstrap(): string
    {
        return '<?php return static function (): void {};';
    }

    private static function physical(string $id, string $column = 'code'): string
    {
        return "apiVersion: arp.physical/v1\n"
            . "id: {$id}\n"
            . "kind: table\n"
            . "source:\n"
            . "  provider: fixture\n"
            . "  dialect: test\n"
            . "  name: fixture_table\n"
            . "columns:\n"
            . "  - name: {$column}\n"
            . "    nativeType: TEXT\n"
            . "    scalarType: STRING\n";
    }

    private static function logical(
        string $id,
        string $physical,
        string $column = 'code',
        ?string $dictionary = null,
    ): string {
        $overlay = $dictionary === null
            ? "    label: Value\n"
            : "    dictionary: {$dictionary}\n";
        return "apiVersion: arp.logical/v1\n"
            . "id: {$id}\n"
            . "physical: {$physical}\n"
            . "fields:\n"
            . "  {$column}:\n"
            . $overlay;
    }

    private static function projectionDocument(string $id, string $entity, string $column = 'code'): string
    {
        return "apiVersion: arp.projection/v1\n"
            . "id: {$id}\n"
            . "source:\n"
            . "  entity: {$entity}\n"
            . "fields:\n"
            . "  - {$column}\n"
            . "operations:\n"
            . "  - LIST\n";
    }

    private static function enumDictionary(string $id): string
    {
        return "apiVersion: arp.dictionary/v1\n"
            . "elements:\n"
            . "  - id: {$id}\n"
            . "    type: ENUM\n"
            . "    enumValues:\n"
            . "      - active\n"
            . "      - inactive\n";
    }
}
