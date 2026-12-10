<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

final readonly class DemoReadPolicy
{
    public const IDENTITY = 'demo-local';
    public const POLICY_REVISION = 'local-demo/1';

    /**
     * @param array<string, array{
     *     id: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: list<string>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $targets
     */
    public function __construct(private array $targets)
    {
    }

    /**
     * @param array<mixed> $context
     * @return array{allowed: bool, fields: list<string>, equalities: \stdClass|null}
     */
    public function __invoke(string $target, string $operation, array $context): array
    {
        $registration = $this->targets[$target] ?? null;
        $allowed = $registration !== null
            && in_array($operation, ['LIST', 'GET'], true)
            && in_array($operation, $registration['operations'], true)
            && ($context['identity'] ?? null) === self::IDENTITY
            && ($context['policyRevision'] ?? null) === self::POLICY_REVISION;
        if (!$allowed) {
            return ['allowed' => false, 'fields' => [], 'equalities' => null];
        }
        return ['allowed' => true, 'fields' => $registration['fields'], 'equalities' => new \stdClass()];
    }
}
