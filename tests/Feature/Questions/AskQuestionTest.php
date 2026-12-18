<?php

declare(strict_types=1);

namespace Tests\Feature\Questions;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Question;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\CitationResponse;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AskQuestionTest extends TestCase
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

    /**
     * A workspace with one document that finished processing upstream.
     *
     * The upload is done by a separate owner because the role under test may
     * be a viewer, which is allowed to ask but not to upload.
     */
    private function workspaceWithReadyDocument(User $asker, WorkspaceRole $role = WorkspaceRole::MEMBER): Workspace
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->withMember($asker, $role)->create();

        $this->actingAs($owner)->post(route('workspaces.documents.store', $workspace), [
            'file' => UploadedFile::fake()->create('handbook.pdf', 50, 'application/pdf'),
        ]);

        $document = $workspace->documents()->sole();
        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 2);
        $this->actingAs($owner)->post(route('workspaces.documents.sync', $workspace));

        return $workspace;
    }

    public function test_a_member_can_ask_and_the_answer_is_stored_with_its_citations(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $response = $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'How long do refunds take?']);

        $question = $workspace->questions()->sole();

        // Asking without a thread opens one, and lands on the answer in it.
        $response->assertRedirect(
            route('workspaces.conversations.show', [$workspace, $question->conversation_id])
            .'#turn-'.$question->id,
        );
        $this->assertSame('How long do refunds take?', $question->question);
        $this->assertNotSame('', $question->answer);
        $this->assertSame($member->id, $question->asked_by);

        // The cast must hand the citations back as the generated contract DTOs,
        // not as raw arrays, so display code sees the same shape the API sent.
        $this->assertNotSame([], $question->citations);
        $this->assertInstanceOf(CitationResponse::class, $question->citations[0]);
        $this->assertSame('handbook.pdf', $question->citations[0]->filename);
    }

    public function test_the_question_is_scoped_to_the_workspace_uuid_upstream(): void
    {
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->actingAs($member)->post(
            route('workspaces.questions.store', $workspace),
            ['question' => 'How long do refunds take?'],
        );

        $this->assertContains(
            ['endpoint' => 'POST /v1/questions', 'workspace_id' => $workspace->id],
            $this->rag->calls,
        );
    }

    public function test_a_viewer_may_ask(): void
    {
        // Asking reads the documents; it does not change what the workspace
        // knows, so the read-only role is allowed to do it.
        $viewer = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($viewer, WorkspaceRole::VIEWER);

        $this->actingAs($viewer)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'Anything about refunds?'])
            ->assertRedirect();

        $this->assertSame(1, $workspace->questions()->count());
    }

    public function test_a_non_member_cannot_ask_or_read_the_history(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'Anything?'])
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get(route('workspaces.conversations.index', $workspace))
            ->assertForbidden();

        $this->assertSame([], $this->rag->calls);
    }

    public function test_an_empty_question_is_rejected_before_the_upstream_call(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => ''])
            ->assertSessionHasErrors('question');

        $this->assertSame(0, $workspace->questions()->count());
        $this->assertSame([], $this->rag->calls);
    }

    public function test_an_upstream_failure_records_nothing_and_reports_the_error(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => 'Anything about refunds?'])
            ->assertSessionHasErrors('question');

        $this->assertSame(0, $workspace->questions()->count());
    }

    public function test_the_thread_shows_the_answer_with_its_sources(): void
    {
        // The stored citations are only useful if they reach the page; every
        // other test here asserts on the model and would miss a broken view.
        $member = User::factory()->create();
        $workspace = $this->workspaceWithReadyDocument($member);

        $this->actingAs($member)->post(
            route('workspaces.questions.store', $workspace),
            ['question' => 'How long do refunds take?'],
        );

        $conversation = $workspace->conversations()->sole();

        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$workspace, $conversation]))
            ->assertOk()
            ->assertSee('How long do refunds take?')
            ->assertSee('Sources')
            ->assertSee('handbook.pdf')
            ->assertSee('page 1');
    }

    public function test_a_stored_citation_whose_shape_changed_does_not_break_the_history(): void
    {
        // What a row looks like after the contract renames a field and the
        // DTOs are regenerated. Losing one answer's sources is recoverable;
        // a 500 on the whole history page is not.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $question = Question::factory()->for($workspace)->create();

        DB::table('questions')->where('id', $question->id)->update([
            'citations' => json_encode([[
                'document_id' => 'doc-1', 'filename' => 'a.pdf', 'page' => 2, 'snippet' => 'x',
            ]]),
        ]);

        $this->actingAs($member)
            ->get(route('workspaces.conversations.show', [$workspace, $question->conversation_id]))
            ->assertOk();

        $this->assertSame([], $question->refresh()->citations);
    }

    public function test_a_snippet_with_invalid_utf8_still_stores_the_answer(): void
    {
        // Text extracted from a PDF routinely carries bytes that are not valid
        // UTF-8. Throwing here would lose an answer already paid for upstream.
        $workspace = Workspace::factory()->create();
        $conversation = Conversation::factory()->for($workspace)->create();

        $question = $conversation->questions()->make([
            'question' => 'anything?',
            'answer' => 'an answer',
            'citations' => [new CitationResponse(
                documentId: 'doc-1',
                filename: 'a.pdf',
                pageNumber: 1,
                snippet: "broken \x80 byte from a PDF",
            )],
        ]);
        $question->workspace()->associate($workspace);
        $question->save();

        $this->assertSame(1, $workspace->questions()->count());
        $this->assertCount(1, $workspace->questions()->sole()->citations);
    }

    public function test_the_conversation_list_pages_on_a_unique_ordering(): void
    {
        // last_asked_at stores whole seconds, so threads touched in the same
        // second tie. Paging on a non-unique key lets PostgreSQL repeat a row
        // on one page and drop it from the next — invisible on SQLite, which
        // falls back to rowid order.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Question::factory()->count(3)->for($workspace)->create(['created_at' => now()]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->actingAs($member)->get(route('workspaces.conversations.index', $workspace))->assertOk();

        $this->assertTrue(
            collect($queries)->contains(
                fn (string $sql): bool => str_contains($sql, 'order by') && str_contains($sql, 'id" desc'),
            ),
            'The listing must page on a tiebreaker, not on last_asked_at alone.',
        );
    }

    public function test_the_history_is_scoped_to_one_workspace(): void
    {
        $member = User::factory()->create();
        $mine = $this->workspaceWithReadyDocument($member);
        $other = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(
            route('workspaces.questions.store', $mine),
            ['question' => 'A question only this workspace should show'],
        );

        $this->actingAs($member)
            ->get(route('workspaces.conversations.index', $other))
            ->assertOk()
            ->assertDontSee('A question only this workspace should show');
    }
}
