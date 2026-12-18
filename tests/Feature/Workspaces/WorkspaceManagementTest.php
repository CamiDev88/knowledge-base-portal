<?php

declare(strict_types=1);

namespace Tests\Feature\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\HttpRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class WorkspaceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_only_sees_workspaces_they_belong_to(): void
    {
        $user = User::factory()->create();
        $mine = Workspace::factory()->ownedBy($user)->create(['name' => 'Mine']);
        $theirs = Workspace::factory()->ownedBy(User::factory()->create())->create(['name' => 'Theirs']);

        $response = $this->actingAs($user)->get(route('workspaces.index'));

        $response->assertOk();
        $response->assertSee($mine->name);
        $response->assertDontSee($theirs->name);
    }

    public function test_creating_a_workspace_makes_the_creator_its_owner(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('workspaces.store'), ['name' => 'Acme Legal']);

        $workspace = Workspace::query()->sole();
        $response->assertRedirect(route('workspaces.show', $workspace));
        $this->assertSame('Acme Legal', $workspace->name);
        $this->assertSame(WorkspaceRole::OWNER, $workspace->roleFor($user));
    }

    public function test_a_workspace_name_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('workspaces.store'), ['name' => '']);

        $response->assertSessionHasErrors('name');
        $this->assertSame(0, Workspace::query()->count());
    }

    public function test_a_non_member_cannot_open_a_workspace(): void
    {
        $outsider = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs($outsider)->get(route('workspaces.show', $workspace))->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();

        $this->get(route('workspaces.show', $workspace))->assertRedirect(route('login'));
    }

    public function test_every_role_can_open_a_workspace_they_belong_to(): void
    {
        foreach (WorkspaceRole::cases() as $role) {
            $user = User::factory()->create();
            $workspace = Workspace::factory()->withMember($user, $role)->create();

            $this->actingAs($user)
                ->get(route('workspaces.show', $workspace))
                ->assertOk();
        }
    }

    public function test_the_health_check_is_not_repeated_on_every_page_view(): void
    {
        // Bound to the real adapter on purpose: the point is what reaches the
        // network. Uncached, a slow or dead service added its whole timeout to
        // every workspace render.
        $this->app->bind(RagGateway::class, fn (): HttpRagGateway => new HttpRagGateway(
            baseUrl: 'http://rag-api.test',
            apiKey: 'test-key',
            timeout: 5,
            uploadTimeout: 10,
            askTimeout: 20,
        ));
        Http::fake(['http://rag-api.test/*' => Http::response(['status' => 'ok'])]);

        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Document::factory()->ready()->for($workspace)->create();

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($member)->get(route('workspaces.show', $workspace))->assertOk();
        }

        Http::assertSentCount(1);
    }

    public function test_only_the_owner_can_delete_a_workspace(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy($owner)
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->create();

        $this->actingAs($admin)->delete(route('workspaces.destroy', $workspace))->assertForbidden();
        $this->assertDatabaseCount('workspaces', 1);

        $this->actingAs($owner)
            ->delete(route('workspaces.destroy', $workspace))
            ->assertRedirect(route('workspaces.index'));
        $this->assertDatabaseCount('workspaces', 0);
    }

    public function test_deleting_a_workspace_removes_its_memberships(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)->delete(route('workspaces.destroy', $workspace));

        $this->assertDatabaseCount('workspace_user', 0);
    }
}
