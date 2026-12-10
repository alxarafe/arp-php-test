<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Modules\ModuleManager;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModuleDictionaryIntegrationTest extends TestCase
{
    private PDO $db;
    private ModuleFixture $fixture;

    protected function setUp(): void
    {
        $this->db = Database::connect(Database::integrationName());
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
        $this->fixture = new ModuleFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->cleanup();
        $this->db->exec('DROP TABLE IF EXISTS app_modules');
    }

    public function testEffectiveCatalogTracksInstalledAndEnabledModules(): void
    {
        $this->addDictionaryModule('alpha');
        $this->addDictionaryModule('beta', ['alpha']);
        $this->addDictionaryModule('gamma');
        $this->addDictionaryModule('delta');

        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        self::assertSame([], self::ids($manager));

        $manager->install('alpha');
        $manager->install('beta');
        $manager->install('gamma');

        self::assertSame([], self::ids($manager));

        $manager->enable('alpha');
        self::assertSame(['alpha.status'], self::ids($manager));

        $manager->enable('beta');
        self::assertSame(['alpha.status', 'beta.status'], self::ids($manager));

        $manager->enable('gamma');
        self::assertSame(['alpha.status', 'beta.status', 'gamma.status'], self::ids($manager));

        $manager->disable('beta');
        self::assertSame(['alpha.status', 'gamma.status'], self::ids($manager));

        $manager->disable('alpha');
        self::assertSame(['gamma.status'], self::ids($manager));

        $manager->enable('alpha');
        self::assertSame(['alpha.status', 'gamma.status'], self::ids($manager));
    }

    /** @return array<mixed> */
    private static function ids(ModuleManager $manager): array
    {
        $effective = $manager->effectiveCatalog();
        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $catalog = $effective->catalog;
        self::assertNotNull($catalog);
        return $catalog->ids();
    }

    /** @param list<string> $dependencies */
    private function addDictionaryModule(string $id, array $dependencies = []): void
    {
        $this->fixture->addModule(
            $id,
            ModuleFixture::manifest($id, $dependencies, '1.0.0', 'bootstrap.php', ['status.yaml']),
            '<?php return static function (): void {};',
        );
        $this->fixture->write(
            $id,
            'status.yaml',
            "apiVersion: arp.dictionary/v1\n"
            . "elements:\n"
            . "  - id: {$id}.status\n"
            . "    type: ENUM\n"
            . "    enumValues:\n"
            . "      - active\n"
            . "      - inactive\n",
        );
    }
}
