<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Enums\WorkspaceRole;
use App\Events\DocumentIngestionUpdated;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Ingestion is asynchronous inside the RAG API, so the portal's status column
 * is a cache. These tests cover the refresh that keeps it honest.
 */
final class DocumentSyncTest extends TestCase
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
     * Upload through the application so the local record and the upstream
     * document are linked exactly as they are in production.
     */
    private function upload(User $user, Workspace $workspace, string $name = 'handbook.pdf'): Document
    {
        $this->actingAs($user)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => UploadedFile::fake()->create($name, 100, 'application/pdf')],
        );

        return $workspace->documents()->where('filename', $name)->sole();
    }

    public function test_a_pending_document_becomes_ready_once_ingestion_finishes_upstream(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 145);

        $response = $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        $response->assertRedirect();
        $document->refresh();
        $this->assertSame(DocumentStatus::READY, $document->status);
        $this->assertSame(145, $document->page_count);
    }

    public function test_a_failed_ingestion_brings_back_its_error_message(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->markFailed($workspace->id, $document->rag_document_id, 'No extractable text found.');

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        $document->refresh();
        $this->assertSame(DocumentStatus::FAILED, $document->status);
        $this->assertSame('No extractable text found.', $document->error_message);
    }

    public function test_a_document_that_exists_only_upstream_is_imported_with_no_uploader(): void
    {
        // This is the recovery path for an upload the RAG API accepted but the
        // portal failed to record, and for anything uploaded straight into the
        // workspace through the RAG API's own interfaces.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $orphan = $this->rag->uploadDocument($workspace->id, '/dev/null', 'uploaded-elsewhere.pdf');
        $this->rag->markReady($workspace->id, $orphan->id, pageCount: 3);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        $imported = $workspace->documents()->where('rag_document_id', $orphan->id)->sole();
        $this->assertSame('uploaded-elsewhere.pdf', $imported->filename);
        $this->assertSame(DocumentStatus::READY, $imported->status);
        $this->assertNull($imported->uploaded_by);
    }

    public function test_a_filename_too_long_for_the_column_is_truncated_rather_than_lost(): void
    {
        // The RAG API holds a filename in a varchar(512) and bounds it nowhere,
        // while this column holds 255. Uploading here is validated, but a
        // document put straight into the workspace through that service — the
        // very case the import exists for — can carry a longer name. Letting
        // the insert fail would abort the sync itself, so one such document
        // would stop the whole workspace's statuses from ever refreshing.
        //
        // The suite runs on SQLite, which ignores varchar widths, so this
        // asserts the length rather than merely that the write succeeded.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $upstream = $this->rag->uploadDocument(
            $workspace->id,
            '/dev/null',
            str_repeat('a', 296).'.pdf',
        );

        $this->actingAs($member)
            ->post(route('workspaces.documents.sync', $workspace))
            ->assertSessionHasNoErrors();

        $imported = $workspace->documents()->where('rag_document_id', $upstream->id)->sole();

        $this->assertLessThanOrEqual(
            Document::MAX_FILENAME_LENGTH,
            mb_strlen($imported->filename),
            'A name wider than the column has to be cut down before it is stored.',
        );
        $this->assertStringStartsWith(str_repeat('a', 200), $imported->filename);

        // And the stored name is what the next sync compares against, or the
        // truncated copy would never match what upstream keeps sending and
        // every poll would redraw the row on every open page.
        Event::fake([DocumentIngestionUpdated::class]);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        Event::assertNotDispatched(DocumentIngestionUpdated::class);
    }

    public function test_syncing_one_workspace_never_touches_another(): void
    {
        $user = User::factory()->create();
        $mine = Workspace::factory()->withMember($user, WorkspaceRole::MEMBER)->create();
        $other = Workspace::factory()->withMember($user, WorkspaceRole::MEMBER)->create();

        $mineDocument = $this->upload($user, $mine, 'mine.pdf');
        $otherDocument = $this->upload($user, $other, 'other.pdf');

        $this->rag->markReady($mine->id, $mineDocument->rag_document_id);
        $this->rag->markReady($other->id, $otherDocument->rag_document_id);

        $this->actingAs($user)->post(route('workspaces.documents.sync', $mine));

        $this->assertSame(DocumentStatus::READY, $mineDocument->refresh()->status);
        $this->assertSame(
            DocumentStatus::PENDING,
            $otherDocument->refresh()->status,
            'Only the workspace being synced may change.',
        );
        $this->assertSame(1, $other->documents()->count());
    }

    public function test_opening_the_workspace_refreshes_a_pending_document(): void
    {
        // Nobody should have to press a button to see a status that already
        // changed upstream minutes ago.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 23);

        $response = $this->actingAs($member)->get(route('workspaces.show', $workspace));

        $response->assertOk();
        $response->assertSee('Ready');
        $document->refresh();
        $this->assertSame(DocumentStatus::READY, $document->status);
        $this->assertSame(23, $document->page_count);
    }

    public function test_opening_a_workspace_with_nothing_pending_does_not_call_the_rag_api(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Document::factory()->ready()->for($workspace)->create();

        $this->actingAs($member)->get(route('workspaces.show', $workspace))->assertOk();

        $this->assertNotContains(
            'GET /v1/documents',
            array_column($this->rag->calls, 'endpoint'),
            'A page view must not reach upstream when every document is in a final state.',
        );
    }

    public function test_the_workspace_page_still_renders_when_the_refresh_fails(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        $response = $this->actingAs($member)->get(route('workspaces.show', $workspace));

        $response->assertOk();
        $response->assertSee('document service is unreachable');
        $this->assertSame(DocumentStatus::PENDING, $document->refresh()->status);
    }

    public function test_a_document_the_service_no_longer_has_is_marked_failed(): void
    {
        // Otherwise it stays "pending" forever, and because the workspace page
        // refreshes whenever anything is pending, one such row means an
        // upstream round trip on every single render of that workspace.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = Document::factory()->for($workspace)->create();

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        $document->refresh();
        $this->assertSame(DocumentStatus::FAILED, $document->status);
        $this->assertStringContainsString('no longer available', (string) $document->error_message);
    }

    public function test_a_renamed_document_reconciles(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace, 'original.pdf');

        $this->rag->markReady($workspace->id, $document->rag_document_id);
        $document->update(['filename' => 'stale-local-name.pdf']);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        $this->assertSame('original.pdf', $document->refresh()->filename);
    }

    public function test_a_viewer_may_refresh_status(): void
    {
        $viewer = User::factory()->create();
        $workspace = Workspace::factory()->withMember($viewer, WorkspaceRole::VIEWER)->create();

        $this->actingAs($viewer)
            ->post(route('workspaces.documents.sync', $workspace))
            ->assertRedirect();
    }

    public function test_a_non_member_cannot_refresh_status(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->post(route('workspaces.documents.sync', $workspace))
            ->assertForbidden();

        $this->assertSame([], $this->rag->calls);
    }

    public function test_an_upstream_failure_during_sync_is_reported_without_losing_data(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        $this->actingAs($member)
            ->post(route('workspaces.documents.sync', $workspace))
            ->assertSessionHasErrors('sync');

        $this->assertSame(DocumentStatus::PENDING, $document->refresh()->status);
    }
}
