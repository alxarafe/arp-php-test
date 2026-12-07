<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\ModuleDiscovery;
use ArpPhpTest\Tests\Support\ModuleFixture;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ModuleDiscoveryTest extends TestCase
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

    public function testDiscoverRepositoryCatalog(): void
    {
        $discovered = (new ModuleDiscovery(dirname(__DIR__, 2) . '/modules'))->discover();
        self::assertArrayHasKey('catalog', $discovered);
        self::assertSame('0.1.0', $discovered['catalog']->version);
    }

    public function testDiscoversValidModulesInSortedOrder(): void
    {
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            '<?php return static function (): void {};',
        );
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            '<?php return static function (): void {};',
        );

        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();

        self::assertSame(['alpha', 'beta'], array_keys($discovered));
        self::assertSame('alpha', $discovered['alpha']->id);
        self::assertSame(['alpha'], $discovered['beta']->dependencies);
    }

    public function testIgnoresEntriesWithoutManifest(): void
    {
        $this->fixture->addModule('no-manifest', '', null);
        unlink($this->fixture->modulePath('no-manifest', 'module.yaml'));
        $this->fixture->write('no-manifest', 'bootstrap.php', '<?php return static function (): void {};');
        file_put_contents($this->fixture->directory . '/stray-file.txt', 'ignored');

        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();

        self::assertSame([], $discovered);
    }

    public function testRejectsMissingModulesDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Modules directory not found');
        (new ModuleDiscovery($this->fixture->directory . '/missing'))->discover();
    }

    public function testRejectsNonObjectYamlManifest(): void
    {
        $this->fixture->addModule('alpha', "- id: alpha\n", null);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid YAML manifest');
        (new ModuleDiscovery($this->fixture->directory))->discover();
    }

    public function testRejectsManifestWithUnknownProperty(): void
    {
        $this->fixture->addModule(
            'alpha',
            "id: alpha\nname: Alpha\nversion: 1.0.0\nentrypoint: bootstrap.php\nextra: value\n",
            '<?php return static function (): void {};',
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown module manifest property: extra');
        (new ModuleDiscovery($this->fixture->directory))->discover();
    }

    public function testRejectsIdentifierThatDoesNotMatchDirectory(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('beta'),
            '<?php return static function (): void {};',
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Module id 'beta' must equal its directory name");
        (new ModuleDiscovery($this->fixture->directory))->discover();
    }

    public function testRejectsMissingEntrypoint(): void
    {
        $this->fixture->addModule('alpha', ModuleFixture::manifest('alpha'), null);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Entrypoint missing');
        (new ModuleDiscovery($this->fixture->directory))->discover();
    }

    public function testRejectsUnsafeEntrypoint(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', [], '1.0.0', '../outside.php'),
            null,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsafe module entrypoint');
        (new ModuleDiscovery($this->fixture->directory))->discover();
    }

    public function testDiscoveryDoesNotExecuteModuleCode(): void
    {
        $bootstrap = <<<'PHP'
<?php

declare(strict_types=1);

file_put_contents(__DIR__ . '/executed.marker', 'executed');

return static function (): void {
};
PHP;
        $this->fixture->addModule('alpha', ModuleFixture::manifest('alpha'), $bootstrap);

        (new ModuleDiscovery($this->fixture->directory))->discover();

        self::assertFileDoesNotExist($this->fixture->modulePath('alpha', 'executed.marker'));
    }
}
