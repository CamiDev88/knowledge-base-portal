<?php

declare(strict_types=1);

namespace Tests\Feature\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WorkspaceMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_add_a_registered_user_as_a_member(): void
    {
        $admin = User::factory()->create();
        $invitee = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->create();

        $response = $this->actingAs($admin)->post(route('workspaces.members.store', $workspace), [
            'email' => $invitee->email,
            'role' => WorkspaceRole::VIEWER->value,
        ]);

        $response->assertRedirect(route('workspaces.members.index', $workspace));
        $this->assertSame(WorkspaceRole::VIEWER, $workspace->roleFor($invitee));
    }

    public function test_a_plain_member_cannot_add_anyone(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->post(route('workspaces.members.store', $workspace), [
                'email' => User::factory()->create()->email,
                'role' => WorkspaceRole::MEMBER->value,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('workspace_user', 1);
    }

    public function test_an_unregistered_email_is_rejected(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('workspaces.members.store', $workspace), [
                'email' => 'nobody@example.com',
                'role' => WorkspaceRole::MEMBER->value,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_someone_who_is_already_a_member_cannot_be_added_twice(): void
    {
        $owner = User::factory()->create();
        $existing = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy($owner)
            ->withMember($existing, WorkspaceRole::MEMBER)
            ->create();

        $this->actingAs($owner)
            ->post(route('workspaces.members.store', $workspace), [
                'email' => $existing->email,
                'role' => WorkspaceRole::VIEWER->value,
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame(WorkspaceRole::MEMBER, $workspace->roleFor($existing));
    }

    public function test_ownership_cannot_be_granted_through_the_member_form(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('workspaces.members.store', $workspace), [
                'email' => $invitee->email,
                'role' => WorkspaceRole::OWNER->value,
            ])
            ->assertSessionHasErrors('role');

        $this->assertNull($workspace->roleFor($invitee));
    }

    public function test_an_admin_can_change_a_members_role(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->withMember($member, WorkspaceRole::VIEWER)
            ->create();

        $this->actingAs($admin)
            ->patch(route('workspaces.members.update', [$workspace, $member]), [
                'role' => WorkspaceRole::MEMBER->value,
            ])
            ->assertRedirect(route('workspaces.members.index', $workspace));

        $this->assertSame(WorkspaceRole::MEMBER, $workspace->roleFor($member));
    }

    public function test_an_admin_cannot_manage_another_admin(): void
    {
        // Otherwise two admins could demote each other in a race to control
        // the workspace.
        $admin = User::factory()->create();
        $peer = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->withMember($peer, WorkspaceRole::ADMIN)
            ->create();

        $this->actingAs($admin)
            ->patch(route('workspaces.members.update', [$workspace, $peer]), [
                'role' => WorkspaceRole::VIEWER->value,
            ])
            ->assertForbidden();

        $this->assertSame(WorkspaceRole::ADMIN, $workspace->roleFor($peer));
    }

    public function test_an_admin_cannot_remove_the_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy($owner)
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->create();

        $this->actingAs($admin)
            ->delete(route('workspaces.members.destroy', [$workspace, $owner]))
            ->assertForbidden();

        $this->assertSame(WorkspaceRole::OWNER, $workspace->roleFor($owner));
    }

    public function test_the_owner_cannot_remove_themselves_and_leave_the_workspace_ownerless(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->delete(route('workspaces.members.destroy', [$workspace, $owner]))
            ->assertForbidden();

        $this->assertSame(WorkspaceRole::OWNER, $workspace->roleFor($owner));
    }

    public function test_an_admin_can_remove_a_member(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->withMember($member, WorkspaceRole::MEMBER)
            ->create();

        $this->actingAs($admin)
            ->delete(route('workspaces.members.destroy', [$workspace, $member]))
            ->assertRedirect(route('workspaces.members.index', $workspace));

        $this->assertNull($workspace->fresh()?->roleFor($member));
    }

    public function test_a_non_member_cannot_probe_who_has_an_account_or_who_is_a_member(): void
    {
        // The add-member rules reveal both facts through their error messages,
        // and a FormRequest validates before the controller body runs — so the
        // authorization check has to live in the request, not the controller.
        $insider = User::factory()->create(['email' => 'insider@example.com']);
        $workspace = Workspace::factory()->ownedBy($insider)->create();

        $this->actingAs(User::factory()->create())
            ->post(route('workspaces.members.store', $workspace), [
                'email' => 'insider@example.com',
                'role' => WorkspaceRole::VIEWER->value,
            ])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_a_plain_member_cannot_probe_memberships_through_validation_errors(): void
    {
        $member = User::factory()->create();
        $insider = User::factory()->create(['email' => 'insider@example.com']);
        $workspace = Workspace::factory()
            ->ownedBy($insider)
            ->withMember($member, WorkspaceRole::MEMBER)
            ->create();

        $this->actingAs($member)
            ->post(route('workspaces.members.store', $workspace), [
                'email' => 'insider@example.com',
                'role' => WorkspaceRole::VIEWER->value,
            ])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_the_member_list_does_not_query_per_row(): void
    {
        // Every row authorizes through roleFor(), which only avoids a query
        // when the memberships relation is already loaded.
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();
        $workspace->members()->attach(
            User::factory()->count(10)->create()->pluck('id'),
            ['role' => WorkspaceRole::MEMBER->value],
        );

        DB::enableQueryLog();
        $this->actingAs($owner)->get(route('workspaces.members.index', $workspace))->assertOk();

        $pivotQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains($query['query'], 'workspace_user'))
            ->count();

        $this->assertLessThanOrEqual(
            3,
            $pivotQueries,
            "Rendering 11 members ran {$pivotQueries} membership queries.",
        );
    }

    public function test_a_non_member_cannot_see_the_member_list(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->get(route('workspaces.members.index', $workspace))
            ->assertForbidden();
    }

    public function test_a_viewer_can_see_the_member_list_but_not_the_add_form(): void
    {
        $viewer = User::factory()->create();
        $workspace = Workspace::factory()->withMember($viewer, WorkspaceRole::VIEWER)->create();

        $response = $this->actingAs($viewer)->get(route('workspaces.members.index', $workspace));

        $response->assertOk();
        $response->assertDontSee('Add a member');
    }
}
