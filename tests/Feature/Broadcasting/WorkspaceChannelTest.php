<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A workspace channel carries one tenant's document activity, so subscribing
 * to it is the same privilege as opening the workspace. These tests exercise
 * the real /broadcasting/auth endpoint rather than the channel closure, which
 * is the only way to prove the route, the policy and the channel agree.
 *
 * The suite runs on Reverb's broadcaster rather than the null one (see
 * phpunit.xml): channel definitions are registered on whichever broadcaster is
 * active, and the null broadcaster authorises everything without consulting a
 * policy — so these assertions would hold against it no matter what the rules
 * said. Nothing reaches a network; authorisation responses are signed locally.
 */
final class WorkspaceChannelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function subscribe(?User $user, Workspace $workspace): TestResponse
    {
        $request = $user === null ? $this : $this->actingAs($user);

        return $request->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-workspaces.'.$workspace->id,
        ]);
    }

    public function test_a_member_may_subscribe_to_their_workspace(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->subscribe($member, $workspace)
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_every_role_may_subscribe(): void
    {
        foreach (WorkspaceRole::cases() as $role) {
            $user = User::factory()->create();
            $workspace = Workspace::factory()->withMember($user, $role)->create();

            $this->subscribe($user, $workspace)->assertOk();
        }
    }

    public function test_someone_who_is_not_a_member_may_not_subscribe(): void
    {
        $outsider = User::factory()->create();
        $workspace = Workspace::factory()->create();

        $this->subscribe($outsider, $workspace)->assertForbidden();
    }

    public function test_a_guest_may_not_subscribe(): void
    {
        // This one holds even with the policy removed — there is no user to
        // authorise — so it covers the endpoint needing a session, not the
        // channel rule. The cases above and below cover the rule.

        $workspace = Workspace::factory()->create();

        $this->subscribe(null, $workspace)->assertForbidden();
    }

    public function test_a_member_may_not_subscribe_to_another_workspace(): void
    {
        $member = User::factory()->create();
        Workspace::factory()->withMember($member, WorkspaceRole::OWNER)->create();

        $someoneElses = Workspace::factory()->create();

        $this->subscribe($member, $someoneElses)->assertForbidden();
    }

    public function test_removing_a_member_ends_their_subscription_rights(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->subscribe($member, $workspace)->assertOk();

        $workspace->members()->detach($member);
        $workspace->refresh();

        $this->subscribe($member, $workspace)->assertForbidden();
    }
}
