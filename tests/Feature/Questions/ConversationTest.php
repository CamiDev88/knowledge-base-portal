<?php

declare(strict_types=1);

namespace Tests\Feature\Questions;

use App\Actions\Questions\AskQuestion;
use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * The RAG API answers each request on its own and stores no conversations, so
 * a follow-up only works if the portal sends the turns that preceded it. These
 * tests pin that contract from this side: what travels upstream, what comes
 * back, and that a thread is never left behind by a question that failed.
 */
final class ConversationTest extends TestCase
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

    private function workspaceWithReadyDocument(User $asker): Workspace
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->withMember($asker, WorkspaceRole::MEMBER)->create();

        $this->actingAs($owner)->post(route('workspaces.documents.store', $workspace), [
            'file' => UploadedFile::fake()->create('handbook.pdf', 50, 'application/pdf'),
        ]);

        $document = $workspace->documents()->sole();
        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 2);
        $this->actingAs($owner)->post(route('workspaces.documents.sync', $workspace));

        return $workspace;
    }

    private function ask(User $user, Workspace $workspace, string $question, ?Conversation $conversation = null): void
    {
        $route = $conversation === null
            ? route('workspaces.questions.store', $workspace)
            : route('workspaces.conversations.questions.store', [$workspace, $conversation]);

        $this->actingAs($user)->post($route, ['question' => $question]);
    }

    public function test_a_first_question_opens_a_thread_titled_after_it(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'How much paid leave is granted?');

        $conversation = $workspace->conversations()->sole();
        $this->assertSame('How much paid leave is granted?', $conversation->title);
        $this->assertSame($member->id, $conversation->started_by);
        $this->assertSame(1, $conversation->questions()->count());
    }

    public function test_a_first_question_carries_no_history(): void
    {
        // There is nothing to resolve against, and paying for a rewrite of a
        // question that already stands on its own would be waste.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'How much paid leave is granted?');

        $this->assertNull($this->rag->questionsAsked[0]->history);
        $this->assertNull($workspace->questions()->sole()->resolved_question);
    }

    public function test_a_follow_up_sends_the_turns_that_came_before_it(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'How much paid leave is granted?');
        $conversation = $workspace->conversations()->sole();

        $this->ask($member, $workspace, 'And when does it expire?', $conversation);

        $history = $this->rag->questionsAsked[1]->history;
        $this->assertNotNull($history);
        $this->assertCount(1, $history);
        $this->assertSame('How much paid leave is granted?', $history[0]->question);
        $this->assertSame('Answer to: How much paid leave is granted?', $history[0]->answer);

        // Both turns live in the one thread, not in two.
        $this->assertSame(1, $workspace->conversations()->count());
        $this->assertSame(2, $conversation->questions()->count());
    }

    public function test_the_history_is_sent_oldest_first(): void
    {
        // The service reads it as a transcript; reversed, "it" would refer to
        // the wrong thing.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'First question?');
        $conversation = $workspace->conversations()->sole();
        $this->ask($member, $workspace, 'Second question?', $conversation);
        $this->ask($member, $workspace, 'Third question?', $conversation);

        $history = $this->rag->questionsAsked[2]->history;
        $this->assertNotNull($history);
        $this->assertSame(
            ['First question?', 'Second question?'],
            array_map(fn ($turn): string => $turn->question, $history),
        );
    }

    public function test_only_the_most_recent_turns_travel(): void
    {
        // A thread grows without bound; the prompt upstream must not.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'Question number 0?');
        $conversation = $workspace->conversations()->sole();

        foreach (range(1, AskQuestion::HISTORY_TURNS + 1) as $index) {
            $this->ask($member, $workspace, "Question number {$index}?", $conversation);
        }

        $history = $this->rag->questionsAsked[AskQuestion::HISTORY_TURNS + 1]->history;
        $this->assertNotNull($history);
        $this->assertCount(AskQuestion::HISTORY_TURNS, $history);

        // The oldest turn has fallen out; the one just before this question
        // is still there.
        $questions = array_map(fn ($turn): string => $turn->question, $history);
        $this->assertNotContains('Question number 0?', $questions);
        $this->assertContains('Question number '.AskQuestion::HISTORY_TURNS.'?', $questions);
    }

    public function test_what_the_service_resolved_the_question_to_is_kept(): void
    {
        // Without it, a thread read later gives no way to tell what "and when
        // does it expire?" was understood to mean.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'How much paid leave is granted?');
        $conversation = $workspace->conversations()->sole();
        $this->ask($member, $workspace, 'And when does it expire?', $conversation);

        $followUp = $conversation->questions()->reorder()->latest('created_at')->latest('id')->firstOrFail();
        $this->assertSame('resolved: And when does it expire?', $followUp->resolved_question);

        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$workspace, $conversation]))
            ->assertOk()
            ->assertSee('Understood as')
            ->assertSee('resolved: And when does it expire?');
    }

    public function test_a_thread_moves_to_the_top_when_it_is_returned_to(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'The older thread?');
        $older = $workspace->conversations()->sole();
        $older->update(['last_asked_at' => now()->subDay(), 'created_at' => now()->subDay()]);

        $this->ask($member, $workspace, 'The newer thread?');

        // Returning to the old one makes it the most recently active.
        $this->travel(5)->seconds();
        $this->ask($member, $workspace, 'One more on the older thread?', $older);

        $titles = $workspace->conversations()
            ->orderByDesc('last_asked_at')
            ->orderByDesc('id')
            ->pluck('title')
            ->all();

        $this->assertSame('The older thread?', $titles[0]);
    }

    public function test_an_over_quota_question_leaves_no_empty_thread(): void
    {
        config(['portal.monthly_question_limit' => 0]);

        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);
        $workspace->update(['monthly_question_limit' => 1]);

        $this->ask($member, $workspace, 'The one question allowed?');
        $this->ask($member, $workspace, 'One question too many?');

        $this->assertSame(1, $workspace->conversations()->count());
        $this->assertSame(1, $workspace->questions()->count());
    }

    public function test_an_upstream_failure_leaves_no_empty_thread(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        $this->ask($member, $workspace, 'A question nobody will answer?');

        $this->assertSame(0, $workspace->conversations()->count());
        $this->assertSame(0, $workspace->questions()->count());
    }

    public function test_a_thread_cannot_be_reached_through_another_workspaces_url(): void
    {
        // Tenant isolation at the URL level: the member below belongs to both
        // workspaces, so only the binding keeps the thread where it belongs.
        $member = User::factory()->create();
        $mine = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $other = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $conversation = Conversation::factory()->for($other)->create();

        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$mine, $conversation]))
            ->assertNotFound();

        $this->actingAs($member)
            ->post(
                route('workspaces.conversations.questions.store', [$mine, $conversation]),
                ['question' => 'Can I write into the other workspace?'],
            )
            ->assertNotFound();

        $this->assertSame(0, $other->questions()->count());
    }

    public function test_the_action_refuses_a_thread_from_another_workspace(): void
    {
        // The routes scope the binding, so a request cannot reach this. The
        // guard is here because the tenant boundary belongs to the action:
        // without it, continuing would send one workspace's turns upstream
        // under another workspace's id, and file the answer in a thread the
        // people who asked cannot open.
        $user = User::factory()->create();
        $mine = Workspace::factory()->ownedBy($user)->create();
        $other = Workspace::factory()->create();
        $foreign = Conversation::factory()->for($other)->create();

        $this->expectException(InvalidArgumentException::class);

        try {
            app(AskQuestion::class)->handle($mine, $user, 'Can I write across tenants?', $foreign);
        } finally {
            $this->assertSame(0, $mine->questions()->count());
            $this->assertSame(0, $other->questions()->count());
            $this->assertSame([], $this->rag->calls, 'Nothing should have been sent upstream.');
        }
    }

    public function test_a_non_member_cannot_read_a_thread(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();
        $conversation = Conversation::factory()->for($workspace)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('workspaces.conversations.show', [$workspace, $conversation]))
            ->assertForbidden();
    }

    public function test_the_thread_page_can_actually_ask_a_follow_up(): void
    {
        // The form has to post to the conversation's own route, or a follow-up
        // silently opens a new thread instead of continuing this one — and
        // every server-side test above would still pass.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'The opening question?');
        $conversation = $workspace->conversations()->sole();

        $expected = route('workspaces.conversations.questions.store', [$workspace, $conversation]);

        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$workspace, $conversation]))
            ->assertOk()
            ->assertSee('action="'.$expected.'"', escape: false);
    }

    public function test_asking_lands_on_the_new_answer(): void
    {
        // Redirecting to the thread alone leaves a new turn below the fold on
        // anything but a short conversation, which looks like nothing
        // happened — the same failure as a button that does not submit.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'The opening question?');
        $conversation = $workspace->conversations()->sole();

        $response = $this->actingAs($member)->post(
            route('workspaces.conversations.questions.store', [$workspace, $conversation]),
            ['question' => 'And the follow-up?'],
        );

        $followUp = $conversation->questions()->reorder()->latest('created_at')->latest('id')->firstOrFail();

        $response->assertRedirect(
            route('workspaces.conversations.show', [$workspace, $conversation]).'#turn-'.$followUp->id,
        );

        // The anchor has to exist on the page it points at.
        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$workspace, $conversation]))
            ->assertOk()
            ->assertSee('id="turn-'.$followUp->id.'"', escape: false);
    }

    public function test_the_listing_links_to_each_thread(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->ask($member, $workspace, 'A question worth revisiting?');
        $conversation = $workspace->conversations()->sole();

        $this->actingAs($member)
            ->get(route('workspaces.conversations.index', $workspace))
            ->assertOk()
            ->assertSee('A question worth revisiting?')
            ->assertSee(route('workspaces.conversations.show', [$workspace, $conversation]), escape: false);
    }
}
