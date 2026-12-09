<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\Dictionary\Cds\ReadResult;

final readonly class FailedReadCatalog implements ReadCatalog
{
    public function __construct(private ReadResult $result)
    {
    }

    public function resolve(): ReadResult
    {
        return $this->result;
    }

    public function current(): ReadResult
    {
        return $this->result;
    }

    public function generation(): int
    {
        return 0;
    }

    public function publishRead(ReadResult $expected, \Closure $publish): mixed
    {
        return $publish();
    }
}
