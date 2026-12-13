<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Assignment\Providers\SubjectOwnerProvider;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Domain\Assignment\ScopeMembership;

class AssignmentStrategyTest extends TestCase
{
    private AssignmentEngine $engine;

    private DirectorySnapshot $directory;

    private AssignmentContext $context;

    protected function setUp(): void
    {
        $now = new DateTimeImmutable(
            '2026-12-12T12:00:00+01:00'
        );

        $this->context = new AssignmentContext(
            'bank',
            'branch:ikeja',
            'maker',
            $now,
            'owner'
        );

        $this->directory = new DirectorySnapshot('bank', [
            new Person(
                'maker',
                'bank',
                true,
                managerId: 'manager'
            ),

            new Person(
                'manager',
                'bank',
                true,
                managerId: 'director',
                roles: [
                    new ScopeMembership(
                        'CREDIT_OFFICER',
                        'branch:ikeja'
                    ),
                ],
                groups: [
                    new ScopeMembership(
                        'CREDIT_COMMITTEE',
                        'branch:ikeja'
                    ),
                ]
            ),

            new Person(
                'director',
                'bank',
                true,
                roles: [
                    new ScopeMembership(
                        'CREDIT_OFFICER',
                        '*'
                    ),
                ],
                groups: [
                    new ScopeMembership(
                        'CREDIT_COMMITTEE',
                        'branch:ikeja'
                    ),
                ]
            ),

            new Person(
                'owner',
                'bank',
                true,
                roles: [
                    new ScopeMembership(
                        'CREDIT_OFFICER',
                        'branch:lekki'
                    ),
                ]
            ),

            new Person(
                'expired',
                'bank',
                true,
                roles: [
                    new ScopeMembership(
                        'CREDIT_OFFICER',
                        'branch:ikeja',
                        validUntil: new DateTimeImmutable(
                            '2026-12-11T12:00:00+01:00'
                        )
                    ),
                ]
            ),

            new Person(
                'suspended',
                'bank',
                false,
                roles: [
                    new ScopeMembership(
                        'CREDIT_OFFICER',
                        'branch:ikeja'
                    ),
                ]
            ),
        ]);

        $this->engine = new AssignmentEngine([
            new UserResolver,
            new RoleResolver,
            new GroupResolver,
            new HierarchyResolver,
            new DynamicResolver([
                new SubjectOwnerProvider,
            ]),
        ]);
    }

    public function test_explicit_users_preserve_order(): void
    {
        $result = $this->engine->resolve(
            AssignmentConfig::users([
                'owner', 'manager',
            ]),
            $this->context,
            $this->directory
        );

        self::assertSame(
            ['owner', 'manager'],
            $result->userIds
        );

        self::assertTrue($result->hasBusinessOrder);
    }

    public function test_role_honors_scope_and_expiration(): void
    {
        $result = $this->engine->resolve(
            AssignmentConfig::role('CREDIT_OFFICER'),
            $this->context,
            $this->directory
        );

        self::assertSame(
            ['director', 'manager'],
            $result->userIds
        );

        self::assertFalse($result->hasBusinessOrder);
    }

    public function test_group_resolves_active_members(): void
    {
        $result = $this->engine->resolve(
            AssignmentConfig::group('CREDIT_COMMITTEE'),
            $this->context,
            $this->directory
        );

        self::assertSame(
            ['director', 'manager'],
            $result->userIds
        );
    }

    public function test_hierarchy_supports_levels(): void
    {
        $first = $this->engine->resolve(
            AssignmentConfig::managerAtLevel(1),
            $this->context,
            $this->directory
        );

        $second = $this->engine->resolve(
            AssignmentConfig::managerAtLevel(2),
            $this->context,
            $this->directory
        );

        self::assertSame(['manager'], $first->userIds);
        self::assertSame(['director'], $second->userIds);
    }

    public function test_dynamic_provider(): void
    {
        $result = $this->engine->resolve(
            AssignmentConfig::dynamic('SUBJECT_OWNER'),
            $this->context,
            $this->directory
        );

        self::assertSame(['owner'], $result->userIds);
    }

    public function test_no_eligible_users_fails_closed(): void
    {
        $this->expectException(DomainException::class);

        $this->engine->resolve(
            AssignmentConfig::role('CFO'),
            $this->context,
            $this->directory
        );
    }

    public function test_inactive_user_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        $this->engine->resolve(
            AssignmentConfig::users(['suspended']),
            $this->context,
            $this->directory
        );
    }

    public function test_cross_workspace_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        $this->engine->resolve(
            AssignmentConfig::role('CREDIT_OFFICER'),
            new AssignmentContext(
                'other-workspace',
                'branch:ikeja',
                'maker',
                $this->context->asOf
            ),
            $this->directory
        );
    }

    public function test_unknown_dynamic_provider_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->engine->resolve(
            AssignmentConfig::dynamic('ARBITRARY_CODE'),
            $this->context,
            $this->directory
        );
    }

    public function test_duplicate_explicit_user_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        AssignmentConfig::users([
            'manager', 'manager',
        ]);
    }
}
