<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\DemoWritePolicy;
use PHPUnit\Framework\TestCase;

final class DemoWritePolicyTest extends TestCase
{
    public function testAllowsDeclaredWriteOperationsWithPerOperationWritableFields(): void
    {
        $policy = self::policy();

        $create = $policy('demo.items', 'CREATE', self::context());
        self::assertTrue($create['allowed']);
        self::assertSame(['id', 'code', 'rating'], $create['fields']);
        self::assertSame(['id', 'code', 'rating'], $create['writableFields']);
        self::assertInstanceOf(\stdClass::class, $create['equalities']);

        $update = $policy('demo.items', 'UPDATE', self::context());
        self::assertTrue($update['allowed']);
        self::assertSame(['id', 'code', 'rating'], $update['fields']);
        self::assertSame(['rating'], $update['writableFields']);
    }

    public function testAllowsGetForConflictDisclosureWithoutExposingTopLevelReads(): void
    {
        $decision = self::policy()('demo.items', 'GET', self::context());

        self::assertTrue($decision['allowed']);
        self::assertSame(['id', 'code', 'rating'], $decision['fields']);
        self::assertSame(['id', 'code', 'rating'], $decision['writableFields']);
        self::assertInstanceOf(\stdClass::class, $decision['equalities']);
    }

    public function testDeniesUnknownTargetUnsupportedOperationAndDelete(): void
    {
        $policy = self::policy();

        foreach (
            [
            ['missing.items', 'CREATE'],
            ['demo.items', 'LIST'],
            ['demo.items', 'DELETE'],
            ] as [$target, $operation]
        ) {
            $decision = $policy($target, $operation, self::context());
            self::assertFalse($decision['allowed']);
            self::assertSame([], $decision['fields']);
            self::assertSame([], $decision['writableFields']);
            self::assertNull($decision['equalities']);
        }
    }

    public function testDeniesWrongIdentityAndPolicyRevision(): void
    {
        $policy = self::policy();

        foreach (
            [
            ['other', DemoWritePolicy::POLICY_REVISION],
            [DemoWritePolicy::IDENTITY, 'other'],
            ] as [$identity, $revision]
        ) {
            $decision = $policy('demo.items', 'CREATE', [
                'identity' => $identity,
                'policyRevision' => $revision,
            ]);
            self::assertFalse($decision['allowed']);
        }
    }

    public function testDeniesWritesWhenOwningModuleIsNotActive(): void
    {
        $policy = new DemoWritePolicy(self::targets(), static fn (string $id): bool => false);

        $decision = $policy('demo.items', 'CREATE', self::context());

        self::assertFalse($decision['allowed']);
        self::assertSame([], $decision['fields']);
    }

    private static function policy(): DemoWritePolicy
    {
        return new DemoWritePolicy(self::targets(), static fn (string $id): bool => true);
    }

    /**
     * @return array<string, array{
     *     id: string,
     *     module: string,
     *     projection: string,
     *     fields: list<string>,
     *     operations: array<string, list<string>>,
     *     defaultLimit: int,
     *     maxLimit: int
     * }>
     */
    private static function targets(): array
    {
        return [
            'demo.items' => [
                'id' => 'demo.items',
                'module' => 'items',
                'projection' => 'demo.items.write',
                'fields' => ['id', 'code', 'rating'],
                'operations' => [
                    'CREATE' => ['id', 'code', 'rating'],
                    'UPDATE' => ['rating'],
                ],
                'defaultLimit' => 1,
                'maxLimit' => 2,
            ],
        ];
    }

    /** @return array{identity: string, policyRevision: string} */
    private static function context(): array
    {
        return [
            'identity' => DemoWritePolicy::IDENTITY,
            'policyRevision' => DemoWritePolicy::POLICY_REVISION,
        ];
    }
}
