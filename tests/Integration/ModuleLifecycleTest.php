<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Modules\ModuleDiscovery;
use ArpPhpTest\Modules\ModuleManager;
use ArpPhpTest\Modules\ModuleStateStore;
use ArpPhpTest\Tests\Support\ModuleFixture;
use DomainException;
use PHPUnit\Framework\TestCase;
use PDO;
use RuntimeException;

final class ModuleLifecycleTest extends TestCase
{
    private PDO $db;
    private ModuleFixture $fixture;

    protected function setUp(): void
    {
        $this->db = Database::connect(Database::integrationName());
        $this->dropModuleTables();
        $this->fixture = new ModuleFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
        $this->dropModuleTables();
    }

    public function testInstallEnableDisablePersistsState(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::recordingBootstrap('alpha.capability'),
        );
        $directory = $this->fixture->directory;

        $manager = new ModuleManager($this->db, $directory);
        $manager->initialize();

        self::assertSame('discovered', $manager->list()[0]['state']);
        $manager->install('alpha');
        self::assertSame('installed', $manager->list()[0]['state']);
        $manager->enable('alpha');
        self::assertSame('enabled', $manager->list()[0]['state']);
        self::assertSame(['alpha'], $manager->loadOrder());

        $reloaded = new ModuleManager($this->db, $directory);
        $reloaded->initialize();
        self::assertSame('enabled', $reloaded->list()[0]['state']);
        self::assertSame(['alpha'], $reloaded->loadOrder());

        $reloaded->disable('alpha');
        $reloaded = new ModuleManager($this->db, $directory);
        $reloaded->initialize();
        self::assertSame('installed', $reloaded->list()[0]['state']);
        self::assertSame([], $reloaded->loadOrder());
    }

    public function testInstallRequiresInstalledDependencies(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::noopBootstrap(),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        self::assertDomainError(
            static fn () => $manager->install('beta'),
            'Install dependency first: alpha',
        );
        self::assertSame('discovered', $manager->list()[1]['state']);

        $manager->install('alpha');
        $manager->install('beta');
        self::assertSame('installed', $manager->list()[0]['state']);
        self::assertSame('installed', $manager->list()[1]['state']);
    }

    public function testEnableRequiresEnabledDependencies(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::noopBootstrap(),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');

        self::assertDomainError(
            static fn () => $manager->enable('beta'),
            'Enable dependency first: alpha',
        );
        self::assertSame('installed', $manager->list()[1]['state']);

        $manager->enable('alpha');
        $manager->enable('beta');
        self::assertSame('enabled', $manager->list()[0]['state']);
        self::assertSame('enabled', $manager->list()[1]['state']);
    }

    public function testInstallRejectsDependencyInstalledButNotDiscovered(): void
    {
        $this->fixture->addModule(
            'orphan',
            ModuleFixture::manifest('orphan', ['ghost']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        self::assertDomainError(
            static fn () => $manager->install('orphan'),
            'Install dependency first: ghost',
        );

        $this->db->exec("INSERT INTO app_modules (id, version, enabled) VALUES ('ghost', '1.0.0', FALSE)");
        self::assertDomainError(
            static fn () => $manager->install('orphan'),
            'Dependency module not discovered: ghost',
        );

        $states = [];
        foreach ($manager->list() as $row) {
            $states[$row['id']] = $row['state'];
        }
        self::assertSame('missing', $states['ghost']);
        self::assertSame('discovered', $states['orphan']);
    }

    public function testDisablingIsBlockedWhenEnabledModuleDisappears(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::noopBootstrap(),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');
        $manager->enable('alpha');
        $manager->enable('beta');

        $this->fixture->removeModule('beta');
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        $states = [];
        foreach ($manager->list() as $row) {
            $states[$row['id']] = $row['state'];
        }
        self::assertSame('enabled', $states['alpha']);
        self::assertSame('missing', $states['beta']);

        self::assertDomainError(
            static fn () => $manager->disable('alpha'),
            'Enabled module missing from discovery: beta',
        );
        self::assertDomainErrorContains(
            static fn () => $manager->loadOrder(),
            'Installed module missing from discovery: beta',
        );

        $store = new ModuleStateStore($this->db);
        self::assertTrue($store->installed()['alpha']['enabled']);
        self::assertTrue($store->installed()['beta']['enabled']);
    }

    public function testDetectsCyclicDependenciesAndRollsBackEnable(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha', ['beta']),
            self::noopBootstrap(),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        $store = new ModuleStateStore($this->db);
        $discovered = (new ModuleDiscovery($this->fixture->directory))->discover();
        $store->insertInstalled($discovered['alpha']);
        $store->insertInstalled($discovered['beta']);
        $store->setEnabled('beta', true);

        self::assertDomainErrorContains(
            static fn () => $manager->enable('alpha'),
            'Cyclic module dependency',
        );
        self::assertFalse($store->installed()['alpha']['enabled']);
        self::assertTrue($store->installed()['beta']['enabled']);

        $store->setEnabled('alpha', true);
        self::assertDomainErrorContains(
            static fn () => $manager->loadOrder(),
            'Cyclic module dependency',
        );
    }

    public function testCannotDisableModuleWithEnabledDependents(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::noopBootstrap(),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta', ['alpha']),
            self::noopBootstrap(),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();
        $manager->install('alpha');
        $manager->install('beta');
        $manager->enable('alpha');
        $manager->enable('beta');

        self::assertDomainError(
            static fn () => $manager->disable('alpha'),
            'Disable dependent module first: beta',
        );
        self::assertSame('enabled', $manager->list()[0]['state']);

        $manager->disable('beta');
        $manager->disable('alpha');
        self::assertSame('installed', $manager->list()[0]['state']);
        self::assertSame('installed', $manager->list()[1]['state']);
    }

    public function testBootstrapRunsOnlyForInstalledAndEnabledModules(): void
    {
        $this->fixture->addModule(
            'alpha',
            ModuleFixture::manifest('alpha'),
            self::recordingBootstrap('alpha.capability'),
        );
        $this->fixture->addModule(
            'beta',
            ModuleFixture::manifest('beta'),
            self::recordingBootstrap('beta.capability'),
        );
        $this->fixture->addModule(
            'gamma',
            ModuleFixture::manifest('gamma'),
            self::recordingBootstrap('gamma.capability'),
        );
        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        self::assertSame(0, self::logLines($this->fixture->modulePath('alpha', 'runs.log')));

        $manager->install('alpha');
        self::assertSame([], $manager->boot());
        self::assertSame(0, self::logLines($this->fixture->modulePath('alpha', 'runs.log')));

        $manager->enable('alpha');
        self::assertSame(0, self::logLines($this->fixture->modulePath('alpha', 'runs.log')));

        $capabilities = $manager->boot();
        self::assertSame(['alpha.capability' => true], $capabilities['alpha']);
        self::assertSame(1, self::logLines($this->fixture->modulePath('alpha', 'runs.log')));
        self::assertSame(0, self::logLines($this->fixture->modulePath('beta', 'runs.log')));
        self::assertSame(0, self::logLines($this->fixture->modulePath('gamma', 'runs.log')));

        $manager->disable('alpha');
        self::assertSame([], $manager->boot());
        self::assertSame(1, self::logLines($this->fixture->modulePath('alpha', 'runs.log')));

        $manager->install('beta');
        $manager->enable('beta');
        $manager->install('gamma');
        $capabilities = $manager->boot();
        self::assertSame(['beta'], array_keys($capabilities));
        self::assertSame(1, self::logLines($this->fixture->modulePath('beta', 'runs.log')));
        self::assertSame(0, self::logLines($this->fixture->modulePath('gamma', 'runs.log')));
    }

    public function testDisablingModuleKeepsInstalledData(): void
    {
        $manager = new ModuleManager($this->db, dirname(__DIR__, 2) . '/modules');
        $manager->initialize();
        $manager->install('catalog');

        $this->db->exec("INSERT INTO catalog_products (sku, name) VALUES ('ABC1234567', 'Sample')");
        $manager->enable('catalog');
        self::assertArrayHasKey('catalog.products', $manager->boot()['catalog']);

        $manager->disable('catalog');
        self::assertSame('installed', $manager->list()[0]['state']);

        $statement = $this->db->query('SELECT sku, name FROM catalog_products');
        if ($statement === false) {
            throw new RuntimeException('Cannot read preserved catalog data');
        }
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame('ABC1234567', $row['sku']);
        self::assertSame('Sample', $row['name']);
    }

    private function dropModuleTables(): void
    {
        $this->db->exec('DROP TABLE IF EXISTS catalog_stock_references');
        $this->db->exec('DROP TABLE IF EXISTS catalog_products');
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    private static function noopBootstrap(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

return static function (): void {
};
PHP;
    }

    private static function recordingBootstrap(string $capability): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

use ArpPhpTest\Modules\ModuleContext;

file_put_contents(__DIR__ . '/runs.log', "run\\n", FILE_APPEND);

return static function (ModuleContext \$context): void {
    \$context->registerCapability('{$capability}', true);
};
PHP;
    }

    private static function logLines(string $path): int
    {
        if (!is_file($path)) {
            return 0;
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            return 0;
        }
        return substr_count($contents, "run\n");
    }

    private static function assertDomainError(callable $operation, string $expectedMessage): void
    {
        try {
            $operation();
        } catch (DomainException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());
            return;
        }
        self::fail("Expected DomainException: {$expectedMessage}");
    }

    private static function assertDomainErrorContains(callable $operation, string $needle): void
    {
        try {
            $operation();
        } catch (DomainException $exception) {
            self::assertStringContainsString($needle, $exception->getMessage());
            return;
        }
        self::fail("Expected DomainException containing: {$needle}");
    }
}
