<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_landing_page_invites_a_guest_to_sign_in(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(route('login'));
        $response->assertSee(route('register'));
    }

    public function test_the_landing_page_points_a_signed_in_user_at_their_workspaces(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('home'));

        $response->assertOk();
        $response->assertSee(route('workspaces.index'));
    }
}
