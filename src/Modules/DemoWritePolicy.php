<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

final readonly class DemoWritePolicy
{
    public const IDENTITY = 'demo-local';
    public const POLICY_REVISION = 'local-write/1';

    /**
     * @param array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }> $targets
     * @param \Closure(string): bool $moduleActive
     */
    public function __construct(
        private array $targets,
        private \Closure $moduleActive,
    ) {
    }

    /**
     * @param array<mixed> $context
     * @return array{
     *     allowed: bool,
     *     fields: list<string>,
     *     writableFields: list<string>,
     *     equalities: \stdClass|null
     * }
     */
    public function __invoke(string $target, string $operation, array $context): array
    {
        $registration = $this->targets[$target] ?? null;
        if (
            $registration === null
            || !($this->moduleActive)($registration['module'])
            || ($context['identity'] ?? null) !== self::IDENTITY
            || ($context['policyRevision'] ?? null) !== self::POLICY_REVISION
        ) {
            return $this->denied();
        }
        if ($operation === 'GET') {
            // Conflict disclosure needs field access but is never a top-level read.
            return $this->allowed($registration['fields'], $registration['fields']);
        }
        $writable = $registration['operations'][$operation] ?? null;
        if ($writable === null) {
            return $this->denied();
        }
        return $this->allowed($registration['fields'], $writable);
    }

    /**
     * @param list<string> $fields
     * @param list<string> $writable
     * @return array{
     *     allowed: bool,
     *     fields: list<string>,
     *     writableFields: list<string>,
     *     equalities: \stdClass|null
     * }
     */
    private function allowed(array $fields, array $writable): array
    {
        return [
            'allowed' => true,
            'fields' => $fields,
            'writableFields' => $writable,
            'equalities' => new \stdClass(),
        ];
    }

    /**
     * @return array{
     *     allowed: bool,
     *     fields: list<string>,
     *     writableFields: list<string>,
     *     equalities: \stdClass|null
     * }
     */
    private function denied(): array
    {
        return [
            'allowed' => false,
            'fields' => [],
            'writableFields' => [],
            'equalities' => null,
        ];
    }
}
