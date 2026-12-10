<?php

declare(strict_types=1);

namespace ArpPhpTest\Tests\Unit;

use ArpPhpTest\Modules\DemoReadPolicy;
use PHPUnit\Framework\TestCase;

final class DemoReadPolicyTest extends TestCase
{
    public function testAllowsDeclaredReadOperationForLocalIdentity(): void
    {
        $policy = self::policy();

        $decision = $policy('demo.items', 'LIST', self::context());

        self::assertTrue($decision['allowed']);
        self::assertSame(['id', 'code'], $decision['fields']);
        self::assertInstanceOf(\stdClass::class, $decision['equalities']);
    }

    public function testDeniesUnknownTargetUnknownOperationAndUndeclaredOperation(): void
    {
        $policy = self::policy();

        foreach (
            [
            ['missing.items', 'LIST'],
            ['demo.items', 'UPDATE'],
            ['demo.items', 'GET'],
            ] as [$target, $operation]
        ) {
            $decision = $policy($target, $operation, self::context());
            self::assertFalse($decision['allowed']);
            self::assertSame([], $decision['fields']);
            self::assertNull($decision['equalities']);
        }
    }

    public function testDeniesWrongIdentityAndPolicyRevision(): void
    {
        $policy = self::policy();

        foreach (
            [
            ['other', DemoReadPolicy::POLICY_REVISION],
            [DemoReadPolicy::IDENTITY, 'other'],
            ] as [$identity, $revision]
        ) {
            $decision = $policy('demo.items', 'LIST', [
                'identity' => $identity,
                'policyRevision' => $revision,
            ]);
            self::assertFalse($decision['allowed']);
        }
    }

    private static function policy(): DemoReadPolicy
    {
        return new DemoReadPolicy([
            'demo.items' => [
                'id' => 'demo.items',
                'projection' => 'demo.items.public',
                'fields' => ['id', 'code'],
                'operations' => ['LIST'],
                'defaultLimit' => 1,
                'maxLimit' => 2,
            ],
        ]);
    }

    /** @return array{identity: string, policyRevision: string} */
    private static function context(): array
    {
        return [
            'identity' => DemoReadPolicy::IDENTITY,
            'policyRevision' => DemoReadPolicy::POLICY_REVISION,
        ];
    }
}
