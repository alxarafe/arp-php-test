<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use RuntimeException;

final class ModuleDictionaryException extends RuntimeException
{
    public function __construct(
        public readonly string $issueCode,
        public readonly string $providerId,
        public readonly string $sourceId,
    ) {
        parent::__construct($issueCode);
    }

    /** @return array<string, string> */
    public function issue(): array
    {
        return [
            'code' => $this->issueCode,
            'providerId' => $this->providerId,
            'sourceId' => $this->sourceId,
            'path' => '',
        ];
    }
}
