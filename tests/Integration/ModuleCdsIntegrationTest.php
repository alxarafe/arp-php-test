<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Integration;

use ArpPhpTest\Infrastructure\Database;
use ArpPhpTest\Modules\ModuleManager;
use ArpPhpTest\Tests\Support\ModuleFixture;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModuleCdsIntegrationTest extends TestCase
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

    public function testEffectiveCdsTracksInstalledAndEnabledModules(): void
    {
        $this->addCdsModule('alpha');
        $this->addCdsModule('beta', ['alpha']);
        $this->addCdsModule('gamma');
        $this->addCdsModule('delta');

        $manager = new ModuleManager($this->db, $this->fixture->directory);
        $manager->initialize();

        self::assertSame([], self::modelIds($manager));

        $manager->install('alpha');
        $manager->install('beta');
        $manager->install('gamma');

        self::assertSame([], self::modelIds($manager));

        $manager->enable('alpha');
        self::assertSame(['alpha.model'], self::modelIds($manager));

        $manager->enable('beta');
        self::assertSame(['alpha.model', 'beta.model'], self::modelIds($manager));

        $manager->enable('gamma');
        self::assertSame(['alpha.model', 'beta.model', 'gamma.model'], self::modelIds($manager));

        $manager->disable('beta');
        self::assertSame(['alpha.model', 'gamma.model'], self::modelIds($manager));

        $manager->disable('alpha');
        self::assertSame(['gamma.model'], self::modelIds($manager));

        $manager->enable('alpha');
        self::assertSame(['alpha.model', 'gamma.model'], self::modelIds($manager));
    }

    /** @return list<string> */
    private static function modelIds(ModuleManager $manager): array
    {
        $effective = $manager->effectiveCds();
        self::assertTrue($effective->isValid(), (string) json_encode($effective->issues));
        $projection = $effective->projection();
        self::assertInstanceOf(\stdClass::class, $projection);
        self::assertIsArray($projection->models);
        $ids = [];
        foreach ($projection->models as $model) {
            self::assertInstanceOf(\stdClass::class, $model);
            self::assertIsString($model->id);
            $ids[] = $model->id;
        }
        return $ids;
    }

    /** @param list<string> $dependencies */
    private function addCdsModule(string $id, array $dependencies = []): void
    {
        $this->fixture->addModule(
            $id,
            ModuleFixture::manifest(
                $id,
                $dependencies,
                '1.0.0',
                'bootstrap.php',
                null,
                [
                    'physical' => ['physical.yaml'],
                    'logical' => ['logical.yaml'],
                    'projections' => ['projection.yaml'],
                ],
            ),
            '<?php return static function (): void {};',
        );
        $this->fixture->write($id, 'physical.yaml', self::physical($id . '.table'));
        $this->fixture->write($id, 'logical.yaml', self::logical($id . '.model', $id . '.table'));
        $this->fixture->write($id, 'projection.yaml', self::projection($id . '.view', $id . '.model'));
    }

    private static function physical(string $id): string
    {
        return "apiVersion: arp.physical/v1\n"
            . "id: {$id}\n"
            . "kind: table\n"
            . "source:\n"
            . "  provider: fixture\n"
            . "  dialect: test\n"
            . "  name: fixture_table\n"
            . "columns:\n"
            . "  - name: code\n"
            . "    nativeType: TEXT\n"
            . "    scalarType: STRING\n";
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

    private static function projection(string $id, string $entity): string
    {
        return "apiVersion: arp.projection/v1\n"
            . "id: {$id}\n"
            . "source:\n"
            . "  entity: {$entity}\n"
            . "fields:\n"
            . "  - code\n"
            . "operations:\n"
            . "  - LIST\n";
    }
}
