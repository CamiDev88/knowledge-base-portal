<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Enums\WorkspaceRole;
use App\Events\DocumentIngestionUpdated;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Whoever discovers that a document's state changed announces it, so every
 * open workspace page can update itself. These tests pin what is announced
 * and — just as importantly — what is not: a sync that changed nothing must
 * stay quiet rather than redraw rows on every poll.
 */
final class DocumentIngestionBroadcastTest extends TestCase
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

    private function upload(User $user, Workspace $workspace, string $name = 'handbook.pdf'): Document
    {
        $this->actingAs($user)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => UploadedFile::fake()->create($name, 100, 'application/pdf')],
        );

        return $workspace->documents()->where('filename', $name)->sole();
    }

    public function test_an_upload_announces_the_new_row(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        Event::fake([DocumentIngestionUpdated::class]);

        $document = $this->upload($member, $workspace);

        Event::assertDispatched(
            DocumentIngestionUpdated::class,
            fn (DocumentIngestionUpdated $event): bool => $event->document->is($document),
        );
    }

    public function test_finishing_ingestion_is_announced(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 145);

        Event::fake([DocumentIngestionUpdated::class]);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        Event::assertDispatched(
            DocumentIngestionUpdated::class,
            fn (DocumentIngestionUpdated $event): bool => $event->document->is($document)
                && $event->document->status === DocumentStatus::READY,
        );
    }

    public function test_a_failure_upstream_is_announced(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $document = $this->upload($member, $workspace);

        $this->rag->markFailed($workspace->id, $document->rag_document_id, 'Encrypted PDF.');

        Event::fake([DocumentIngestionUpdated::class]);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        Event::assertDispatched(
            DocumentIngestionUpdated::class,
            fn (DocumentIngestionUpdated $event): bool => $event->document->status === DocumentStatus::FAILED,
        );
    }

    public function test_a_sync_that_changes_nothing_announces_nothing(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $this->upload($member, $workspace);

        Event::fake([DocumentIngestionUpdated::class]);

        // Two syncs with no upstream change between them: the first already
        // holds the current state, so neither has anything to announce.
        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));
        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        Event::assertNotDispatched(DocumentIngestionUpdated::class);
    }

    public function test_a_document_that_vanished_upstream_is_announced_as_failed(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        // A local row the service has never heard of, which is what a document
        // deleted upstream looks like from here.
        $document = Document::factory()->for($workspace)->create();

        Event::fake([DocumentIngestionUpdated::class]);

        $this->actingAs($member)->post(route('workspaces.documents.sync', $workspace));

        Event::assertDispatched(
            DocumentIngestionUpdated::class,
            fn (DocumentIngestionUpdated $event): bool => $event->document->is($document)
                && $event->document->status === DocumentStatus::FAILED,
        );
    }

    public function test_it_is_broadcast_on_the_workspaces_private_channel(): void
    {
        $workspace = Workspace::factory()->create();
        $document = Document::factory()->ready()->for($workspace)->create();

        $event = new DocumentIngestionUpdated($document);

        $this->assertSame('private-workspaces.'.$workspace->id, $event->broadcastOn()->name);
        $this->assertSame('document.ingestion.updated', $event->broadcastAs());
    }

    public function test_the_payload_carries_the_row_rendered_by_blade(): void
    {
        $workspace = Workspace::factory()->create();
        $document = Document::factory()->ready()->for($workspace)->create([
            'filename' => 'quarterly-report.pdf',
            'page_count' => 42,
        ]);

        $payload = (new DocumentIngestionUpdated($document))->broadcastWith();

        $this->assertSame($document->id, $payload['document_id']);
        $this->assertSame('ready', $payload['status']);

        $html = $payload['row_html'];
        $this->assertIsString($html);

        // The browser finds the row to replace by this attribute, so losing it
        // would break live updates while every other assertion still passed.
        $this->assertStringContainsString('data-document-id="'.$document->id.'"', $html);
        $this->assertStringContainsString('quarterly-report.pdf', $html);
        $this->assertStringContainsString('42', $html);
        $this->assertStringContainsString('Ready', $html);
    }

    public function test_the_payload_escapes_what_the_rag_api_sent(): void
    {
        // Filenames and error messages come from upstream, and the payload is
        // injected into the page as markup, so escaping is not optional.
        $workspace = Workspace::factory()->create();
        $document = Document::factory()->for($workspace)->create([
            'filename' => '<script>alert(1)</script>.pdf',
            'status' => DocumentStatus::FAILED,
            'error_message' => '<img src=x onerror=alert(2)>',
        ]);

        $html = (new DocumentIngestionUpdated($document))->broadcastWith()['row_html'];
        $this->assertIsString($html);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
