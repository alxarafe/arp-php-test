<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\ReadResult;

final readonly class EffectiveCds
{
    /** @param list<array<mixed, mixed>> $issues */
    public function __construct(public ?ReadResult $result, public array $issues)
    {
    }

    public function isValid(): bool
    {
        return $this->result !== null && $this->result->valid;
    }

    public function projection(): object
    {
        if ($this->result !== null) {
            return $this->result->projection();
        }
        return (object) ['valid' => false, 'issues' => $this->issues];
    }
}
