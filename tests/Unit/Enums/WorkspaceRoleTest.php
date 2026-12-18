<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\WorkspaceRole;
use PHPUnit\Framework\TestCase;

final class WorkspaceRoleTest extends TestCase
{
    public function test_a_role_satisfies_itself(): void
    {
        foreach (WorkspaceRole::cases() as $role) {
            $this->assertTrue($role->atLeast($role), "{$role->value} should satisfy itself");
        }
    }

    public function test_higher_roles_satisfy_lower_requirements(): void
    {
        $this->assertTrue(WorkspaceRole::OWNER->atLeast(WorkspaceRole::VIEWER));
        $this->assertTrue(WorkspaceRole::OWNER->atLeast(WorkspaceRole::ADMIN));
        $this->assertTrue(WorkspaceRole::ADMIN->atLeast(WorkspaceRole::MEMBER));
        $this->assertTrue(WorkspaceRole::MEMBER->atLeast(WorkspaceRole::VIEWER));
    }

    public function test_lower_roles_do_not_satisfy_higher_requirements(): void
    {
        $this->assertFalse(WorkspaceRole::VIEWER->atLeast(WorkspaceRole::MEMBER));
        $this->assertFalse(WorkspaceRole::MEMBER->atLeast(WorkspaceRole::ADMIN));
        $this->assertFalse(WorkspaceRole::ADMIN->atLeast(WorkspaceRole::OWNER));
    }

    public function test_ownership_is_never_offered_as_an_assignable_role(): void
    {
        // Ownership comes from creating the workspace; handing it out through
        // the member form would let an admin mint a second owner.
        $this->assertNotContains(WorkspaceRole::OWNER, WorkspaceRole::assignable());
        $this->assertSame(
            [WorkspaceRole::ADMIN, WorkspaceRole::MEMBER, WorkspaceRole::VIEWER],
            WorkspaceRole::assignable(),
        );
    }
}
