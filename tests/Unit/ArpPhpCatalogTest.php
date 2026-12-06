<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use Alxarafe\Arp\Dictionary\CatalogBuilder;
use Alxarafe\Arp\Dictionary\Source;
use PHPUnit\Framework\TestCase;

final class ArpPhpCatalogTest extends TestCase
{
    public function testBuildsResolvesAndValidatesCatalog(): void
    {
        $source = new Source(
            'php-test',
            'tests:dictionary.yaml',
            'yaml',
            <<<'YAML'
apiVersion: arp.dictionary/v1
elements:
  - id: example.status
    type: ENUM
    enumValues:
      - active
      - inactive
YAML
        );

        $build = (new CatalogBuilder())->buildCatalog([$source]);

        self::assertTrue($build->isValid(), (string) json_encode($build->issues));
        self::assertNotNull($build->catalog);

        $catalog = $build->catalog;
        self::assertSame(['example.status'], $catalog->ids());

        $resolved = $catalog->resolve('example.status');
        self::assertTrue($resolved['valid']);
        $descriptor = $resolved['descriptor'];
        self::assertInstanceOf(\stdClass::class, $descriptor);
        self::assertSame('ENUM', $descriptor->type);

        self::assertTrue($catalog->validate('example.status', 'active')['valid']);
        self::assertFalse($catalog->validate('example.status', 'archived')['valid']);
    }
}
