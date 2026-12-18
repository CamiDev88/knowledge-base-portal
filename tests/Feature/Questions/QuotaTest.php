<?php

declare(strict_types=1);

namespace Tests\Feature\Questions;

use App\Enums\WorkspaceRole;
use App\Models\Question;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class QuotaTest extends TestCase
{
    use RefreshDatabase;

    private FakeRagGateway $rag;

    protected function setUp(): void
    {
        parent::setUp();

        $rag = app(RagGateway::class);
        $this->assertInstanceOf(FakeRagGateway::class, $rag);
        $this->rag = $rag;
    }

    public function test_an_exhausted_quota_blocks_the_question_without_spending_anything_upstream(): void
    {
        // The whole point of the limit is that going over it costs nothing:
        // the check has to happen before the retrieval and the LLM call.
        config(['portal.monthly_question_limit' => 2]);

        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Question::factory()->count(2)->for($workspace)->create();

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'One more question?'])
            ->assertSessionHasErrors('question');

        $this->assertSame(2, $workspace->questions()->count());
        $this->assertSame([], $this->rag->calls, 'An over-quota question must not reach the RAG API.');
    }

    public function test_questions_from_a_previous_month_do_not_count(): void
    {
        config(['portal.monthly_question_limit' => 2]);

        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Question::factory()->count(5)->lastMonth()->for($workspace)->create();

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'A fresh month, a fresh question?'])
            ->assertRedirect(
                route('workspaces.conversations.show', [
                    $workspace,
                    $workspace->questions()->whereMonth('created_at', now()->month)->sole()->conversation_id,
                ]).'#turn-'.$workspace->questions()->whereMonth('created_at', now()->month)->sole()->id,
            );

        $this->assertSame(1, $workspace->questions()->whereMonth('created_at', now()->month)->count());
    }

    public function test_another_workspaces_questions_do_not_consume_this_ones_quota(): void
    {
        config(['portal.monthly_question_limit' => 1]);

        $member = User::factory()->create();
        $mine = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $other = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Question::factory()->for($other)->create();

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $mine), ['question' => 'Does the neighbour count?'])
            ->assertRedirect();

        $this->assertSame(1, $mine->questions()->count());
    }

    public function test_a_workspace_limit_overrides_the_installation_default(): void
    {
        config(['portal.monthly_question_limit' => 100]);

        $workspace = Workspace::factory()->create(['monthly_question_limit' => 5]);
        Question::factory()->count(5)->for($workspace)->create();

        $quota = $workspace->monthlyQuestionQuota();
        $this->assertSame(5, $quota->limit);
        $this->assertTrue($quota->isExhausted());
    }

    public function test_a_workspace_without_its_own_limit_follows_the_default(): void
    {
        config(['portal.monthly_question_limit' => 42]);

        $this->assertSame(42, Workspace::factory()->create()->monthlyQuestionQuota()->limit);
    }

    public function test_a_blank_configured_limit_does_not_lock_every_workspace_out(): void
    {
        // PORTAL_MONTHLY_QUESTION_LIMIT= in .env yields '' from env(), which
        // casts to 0 — and a limit of zero would leave every workspace that
        // follows the default permanently over quota.
        putenv('PORTAL_MONTHLY_QUESTION_LIMIT=');
        $_ENV['PORTAL_MONTHLY_QUESTION_LIMIT'] = '';

        /** @var array{monthly_question_limit: int} $resolved */
        $resolved = require config_path('portal.php');

        putenv('PORTAL_MONTHLY_QUESTION_LIMIT');
        unset($_ENV['PORTAL_MONTHLY_QUESTION_LIMIT']);

        $this->assertGreaterThan(0, $resolved['monthly_question_limit']);
    }

    public function test_the_owner_can_change_the_limit(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->patch(route('workspaces.quota.update', $workspace), ['monthly_question_limit' => 500])
            ->assertRedirect(route('workspaces.conversations.index', $workspace));

        $this->assertSame(500, $workspace->refresh()->monthly_question_limit);
    }

    public function test_clearing_the_limit_returns_the_workspace_to_the_default(): void
    {
        config(['portal.monthly_question_limit' => 7]);

        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create(['monthly_question_limit' => 500]);

        $this->actingAs($owner)->patch(route('workspaces.quota.update', $workspace), [
            'monthly_question_limit' => '',
        ]);

        $workspace->refresh();
        $this->assertNull($workspace->monthly_question_limit);
        $this->assertSame(7, $workspace->monthlyQuestionQuota()->limit);
    }

    public function test_an_admin_cannot_change_the_limit(): void
    {
        // Raising the quota spends more money upstream, so it stays with the
        // owner even though an admin manages everything else.
        $admin = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->create();

        $this->actingAs($admin)
            ->patch(route('workspaces.quota.update', $workspace), ['monthly_question_limit' => 9999])
            ->assertForbidden();

        $this->assertNull($workspace->refresh()->monthly_question_limit);
    }

    public function test_a_limit_of_zero_is_rejected(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->patch(route('workspaces.quota.update', $workspace), ['monthly_question_limit' => 0])
            ->assertSessionHasErrors('monthly_question_limit');
    }

    public function test_the_questions_page_shows_usage_against_the_limit(): void
    {
        config(['portal.monthly_question_limit' => 10]);

        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Question::factory()->count(3)->for($workspace)->create();

        $this->actingAs($member)
            ->get(route('workspaces.conversations.index', $workspace))
            ->assertOk()
            ->assertSee('3 of 10 questions used');
    }
}
