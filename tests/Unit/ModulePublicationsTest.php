<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\Dictionary\Cds\ReadResult;
use ArpPhpTest\Modules\ModulePublications;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ModulePublicationsTest extends TestCase
{
    public function testAcceptsAliasAndReorderedFieldsWithoutExpandingOperations(): void
    {
        ModulePublications::validate($this->catalog(), [
            'demo.alias' => self::target(),
        ], 'Read');
        $this->addToAssertionCount(1);
    }

    public function testRejectsMissingFields(): void
    {
        $target = self::target();
        $target['fields'] = ['id'];
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("Read target 'demo.alias' fields do not match its projection");
        ModulePublications::validate($this->catalog(), ['demo.alias' => $target], 'Read');
    }

    public function testRejectsUnknownProjection(): void
    {
        $target = self::target();
        $target['projection'] = 'demo.missing';
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("Read target 'demo.alias' references an unknown projection");
        ModulePublications::validate($this->catalog(), ['demo.alias' => $target], 'Read');
    }

    public function testRejectsOperationExpansion(): void
    {
        $target = self::target();
        $target['operations'] = ['UPDATE'];
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("Write target 'demo.alias' operation is not exposed by its projection");
        ModulePublications::validate($this->catalog(), ['demo.alias' => $target], 'Write');
    }

    private function catalog(): ReadCatalog
    {
        $catalog = $this->createStub(ReadCatalog::class);
        $catalog->method('resolve')->willReturn(new ReadResult([
            'valid' => true,
            'projections' => [[
                'id' => 'demo.items',
                'fields' => [['name' => 'id'], ['name' => 'code']],
                'operations' => ['LIST', 'GET'],
            ]],
        ]));
        return $catalog;
    }

    /** @return array{projection: string, fields: list<string>, operations: list<string>} */
    private static function target(): array
    {
        return [
            'projection' => 'demo.items',
            'fields' => ['code', 'id'],
            'operations' => ['LIST'],
        ];
    }
}
