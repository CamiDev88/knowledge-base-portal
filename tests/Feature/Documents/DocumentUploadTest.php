<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    private FakeRagGateway $rag;

    protected function setUp(): void
    {
        parent::setUp();

        $rag = app(RagGateway::class);
        $this->assertInstanceOf(FakeRagGateway::class, $rag, 'The suite must never bind the real gateway.');
        $this->rag = $rag;
    }

    private function pdf(string $name = 'handbook.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'application/pdf');
    }

    public function test_a_member_can_upload_a_pdf_and_it_starts_as_pending(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $response = $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => $this->pdf()],
        );

        $response->assertRedirect(route('workspaces.show', $workspace));

        $document = $workspace->documents()->sole();
        $this->assertSame('handbook.pdf', $document->filename);
        $this->assertSame(DocumentStatus::PENDING, $document->status);
        $this->assertSame($member->id, $document->uploaded_by);
        $this->assertNotNull($document->last_synced_at);
    }

    public function test_the_upload_is_scoped_to_the_workspace_uuid_upstream(): void
    {
        // The workspace UUID is what isolates tenants inside the RAG API, so
        // it must be the value that travels with the request.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => $this->pdf()],
        );

        $this->assertSame(
            [['endpoint' => 'POST /v1/documents', 'workspace_id' => $workspace->id]],
            $this->rag->calls,
        );
    }

    public function test_a_viewer_cannot_upload(): void
    {
        $viewer = User::factory()->create();
        $workspace = Workspace::factory()->withMember($viewer, WorkspaceRole::VIEWER)->create();

        $this->actingAs($viewer)
            ->post(route('workspaces.documents.store', $workspace), ['file' => $this->pdf()])
            ->assertForbidden();

        $this->assertSame(0, $workspace->documents()->count());
        $this->assertSame([], $this->rag->calls);
    }

    public function test_a_non_member_cannot_upload(): void
    {
        $workspace = Workspace::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->post(route('workspaces.documents.store', $workspace), ['file' => $this->pdf()])
            ->assertForbidden();

        $this->assertSame([], $this->rag->calls);
    }

    public function test_a_non_pdf_is_rejected_before_the_upstream_call(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->post(route('workspaces.documents.store', $workspace), [
                'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, $workspace->documents()->count());
        $this->assertSame([], $this->rag->calls, 'Validation must run before the network call.');
    }

    public function test_a_file_is_required(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->post(route('workspaces.documents.store', $workspace), [])
            ->assertSessionHasErrors('file');
    }

    public function test_a_filename_too_long_for_the_database_is_rejected_before_uploading(): void
    {
        // documents.filename is a varchar(255) holding the name verbatim. Left
        // unbounded, the RAG API accepts the upload and the local insert then
        // fails, leaving a document upstream that this side has no record of.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->post(route('workspaces.documents.store', $workspace), [
                'file' => UploadedFile::fake()->create(str_repeat('a', 260).'.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, $workspace->documents()->count());
        $this->assertSame([], $this->rag->calls);
    }

    public function test_an_upstream_failure_leaves_no_local_record_behind(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        $response = $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => $this->pdf()],
        );

        $response->assertSessionHasErrors('file');
        $this->assertSame(
            0,
            $workspace->documents()->count(),
            'The portal must not list a document the RAG API never accepted.',
        );
    }
}
