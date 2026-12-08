<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Catalog;

final readonly class EffectiveCatalog
{
    /** @param list<array<mixed, mixed>> $issues */
    public function __construct(public ?Catalog $catalog, public array $issues)
    {
    }

    public function isValid(): bool
    {
        return $this->catalog !== null;
    }
}
