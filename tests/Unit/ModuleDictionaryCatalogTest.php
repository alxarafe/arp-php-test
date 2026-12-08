<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\EffectiveCatalog;
use ArpPhpTest\Modules\ModuleDictionaryCatalog;
use ArpPhpTest\Modules\ModuleDiscovery;
use ArpPhpTest\Modules\ModuleManifest;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PHPUnit\Framework\TestCase;

final class ModuleDictionaryCatalogTest extends TestCase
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

    public function testRepositoryCatalogModuleDictionaryBuilds(): void
    {
        $discovered = (new ModuleDiscovery(dirname(__DIR__, 2) . '/modules'))->discover();
        $effective = (new ModuleDictionaryCatalog())->build($discovered);

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        self::assertContains('catalog.product.sku', $catalog->ids());
        self::assertTrue($catalog->validate('catalog.product.sku', 'ABC1234567')['valid']);
        self::assertFalse($catalog->validate('catalog.product.sku', 'short')['valid']);
    }

    public function testManifestWithoutDeclarationsYieldsEmptyValidCatalog(): void
    {
        $this->fixture->addModule('alpha', ModuleFixture::manifest('alpha'), self::bootstrap());

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        self::assertSame([], $catalog->ids());
    }

    public function testRegistersOneOrMoreSourcesWithStableProvenance(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', [
                'dictionaries/status.yaml',
                'dictionaries/priority.yaml',
            ]),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'dictionaries/status.yaml', self::enumDictionary('alpha.status'));
        $this->fixture->write('alpha', 'dictionaries/priority.yaml', self::enumDictionary('alpha.priority'));

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        self::assertSame(['alpha.priority', 'alpha.status'], $catalog->ids());
        self::assertSame([
            'providerId' => 'module:alpha',
            'sourceId' => 'module:alpha/dictionaries/status.yaml',
            'path' => '/elements/0',
        ], $catalog->provenance('alpha.status'));
    }

    public function testEffectiveCatalogResolvesAndValidatesElements(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'status.yaml', self::enumDictionary('alpha.status'));

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        $resolved = $catalog->resolve('alpha.status');
        self::assertTrue($resolved['valid']);
        self::assertInstanceOf(\stdClass::class, $resolved['descriptor']);
        self::assertSame('ENUM', $resolved['descriptor']->type);
        self::assertTrue($catalog->validate('alpha.status', 'active')['valid']);
        self::assertFalse($catalog->validate('alpha.status', 'archived')['valid']);
    }

    public function testComposesDictionariesFromMultipleModulesInLoadOrder(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'status.yaml', self::enumDictionary('alpha.status'));
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha'], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write('beta', 'status.yaml', self::enumDictionary('beta.status'));

        $effective = $this->build();

        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        self::assertSame(['alpha.status', 'beta.status'], $catalog->ids());
        $provenance = $catalog->provenance('beta.status');
        self::assertIsArray($provenance);
        self::assertSame('module:beta/status.yaml', $provenance['sourceId']);
    }

    public function testDetectsDuplicateElementsAcrossModulesUsingArp(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'status.yaml', self::enumDictionary('shared.status'));
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', [], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write('beta', 'status.yaml', self::enumDictionary('shared.status'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->catalog);
        self::assertCount(1, $effective->issues);
        self::assertSame('DICTIONARY_DUPLICATE_ELEMENT', $effective->issues[0]['code']);
        self::assertSame('module:beta', $effective->issues[0]['providerId']);
        self::assertSame('module:beta/status.yaml', $effective->issues[0]['sourceId']);
        self::assertSame('shared.status', $effective->issues[0]['elementId']);
    }

    public function testReportsMissingDictionaryWithoutPartialCatalog(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['missing.yaml']),
            self::bootstrap(),
        );

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->catalog);
        self::assertSame('MODULE_DICTIONARY_NOT_FOUND', $effective->issues[0]['code']);
        self::assertSame('module:alpha', $effective->issues[0]['providerId']);
        self::assertSame('module:alpha/missing.yaml', $effective->issues[0]['sourceId']);
    }

    public function testReportsInvalidDictionaryPreservingArpDiagnostics(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['invalid.yaml']),
            self::bootstrap(),
        );
        $this->fixture->write(
            'alpha',
            'invalid.yaml',
            "apiVersion: arp.dictionary/v1\nelements: []\n",
        );

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->catalog);
        self::assertSame('DICTIONARY_DOCUMENT_INVALID', $effective->issues[0]['code']);
        self::assertSame('module:alpha', $effective->issues[0]['providerId']);
        self::assertSame('module:alpha/invalid.yaml', $effective->issues[0]['sourceId']);
        self::assertSame('', $effective->issues[0]['path']);
    }

    public function testRejectsDictionaryBehindSymlink(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['linked.yaml']),
            self::bootstrap(),
        );
        $outside = $this->fixture->directory . '/outside.yaml';
        file_put_contents($outside, self::enumDictionary('alpha.status'));
        symlink($outside, $this->fixture->modulePath('alpha', 'linked.yaml'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->catalog);
        self::assertSame('MODULE_DICTIONARY_UNSAFE_PATH', $effective->issues[0]['code']);
    }

    public function testReportsUnreadableDictionaryWhenPermissionsAllowDetection(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['status.yaml']),
            self::bootstrap(),
        );
        $path = $this->fixture->modulePath('alpha', 'status.yaml');
        $this->fixture->write('alpha', 'status.yaml', self::enumDictionary('alpha.status'));
        chmod($path, 0000);

        if (is_readable($path)) {
            chmod($path, 0600);
            self::markTestSkipped('Current user can read mode 0000 files.');
        }

        $effective = $this->build();
        chmod($path, 0600);

        self::assertFalse($effective->isValid());
        self::assertSame('MODULE_DICTIONARY_UNREADABLE', $effective->issues[0]['code']);
    }

    public function testReportsUnsupportedDictionaryEncoding(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', 'bootstrap.php', ['status.txt']),
            self::bootstrap(),
        );
        $this->fixture->write('alpha', 'status.txt', self::enumDictionary('alpha.status'));

        $effective = $this->build();

        self::assertFalse($effective->isValid());
        self::assertNull($effective->catalog);
        self::assertSame('MODULE_DICTIONARY_UNSUPPORTED_ENCODING', $effective->issues[0]['code']);
    }

    private function build(): EffectiveCatalog
    {
        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();
        return (new ModuleDictionaryCatalog())->build($discovered);
    }

    private static function bootstrap(): string
    {
        return '<?php return static function (): void {};';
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
