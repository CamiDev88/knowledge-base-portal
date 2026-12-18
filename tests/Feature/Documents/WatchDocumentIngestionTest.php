<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Actions\Documents\SyncWorkspaceDocuments;
use App\Enums\WorkspaceRole;
use App\Jobs\WatchDocumentIngestion;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagUnavailableException;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The watcher is what moved the wait for ingestion off the page and into a
 * worker. It has to be patient without being eternal: keep asking while a
 * document is still being processed, stop as soon as it is not, and give up
 * audibly rather than poll forever.
 */
final class WatchDocumentIngestionTest extends TestCase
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
     * A workspace whose document the service is still processing.
     *
     * It has to be uploaded through the application: a Document row created
     * on its own is one the RAG API has never heard of, and the sync marks
     * those failed rather than leaving them pending, so it cannot stand in
     * for ingestion in progress.
     */
    private function workspaceWithPendingIngestion(): Workspace
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => UploadedFile::fake()->create('handbook.pdf', 100, 'application/pdf')],
        );

        $this->assertSame(DocumentStatus::PENDING, $workspace->documents()->sole()->status);

        return $workspace;
    }

    /**
     * Run one poll as the queue worker would, on the given attempt number.
     */
    private function poll(Workspace $workspace, int $attempt = 1): WatchDocumentIngestion
    {
        $job = new WatchDocumentIngestion($workspace);
        $job->withFakeQueueInteractions();

        $queued = $job->job;
        $this->assertInstanceOf(FakeJob::class, $queued);
        $queued->attempts = $attempt;

        $job->handle(app(SyncWorkspaceDocuments::class));

        return $job;
    }

    public function test_uploading_a_document_queues_a_watcher(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        Queue::fake();

        $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => UploadedFile::fake()->create('handbook.pdf', 100, 'application/pdf')],
        );

        Queue::assertPushed(
            WatchDocumentIngestion::class,
            fn (WatchDocumentIngestion $job): bool => $job->workspace->is($workspace),
        );
    }

    public function test_it_keeps_watching_while_a_document_is_pending(): void
    {
        $workspace = $this->workspaceWithPendingIngestion();

        // Ingestion has not finished upstream, so the watch has to continue.
        $this->poll($workspace)->assertReleased(delay: 5);
    }

    public function test_it_stops_once_ingestion_has_settled(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(
            route('workspaces.documents.store', $workspace),
            ['file' => UploadedFile::fake()->create('handbook.pdf', 100, 'application/pdf')],
        );

        $document = $workspace->documents()->sole();
        $this->rag->markReady($workspace->id, $document->rag_document_id, pageCount: 12);

        $this->poll($workspace)->assertNotReleased();

        $this->assertSame(DocumentStatus::READY, $document->refresh()->status);
        $this->assertSame(12, $document->page_count);
    }

    public function test_it_backs_off_as_the_wait_grows(): void
    {
        $workspace = $this->workspaceWithPendingIngestion();

        // Asking every five seconds for eighteen minutes would be rude to a
        // service whose work legitimately takes minutes.
        $this->poll($workspace, attempt: 1)->assertReleased(delay: 5);
        $this->poll($workspace, attempt: 5)->assertReleased(delay: 30);
        $this->poll($workspace, attempt: 11)->assertReleased(delay: 300);
        // The last wait in the schedule, which an attempt budget counting only
        // the waits would never reach.
        $this->poll($workspace, attempt: 12)->assertReleased(delay: 300);
    }

    public function test_it_gives_up_audibly_rather_than_watching_forever(): void
    {
        $workspace = $this->workspaceWithPendingIngestion();

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($workspace): bool {
                return str_contains($message, 'Gave up')
                    && $context['workspace_id'] === $workspace->id;
            });

        // One poll past the last scheduled wait.
        $this->poll($workspace, attempt: 13)->assertNotReleased();
    }

    public function test_an_unreachable_service_is_waited_out_not_treated_as_a_failure(): void
    {
        $workspace = $this->workspaceWithPendingIngestion();

        $this->rag->failNextCallWith(new RagUnavailableException('connection refused'));

        // An outage is an expected state of the world: the watch continues and
        // the job does not land in failed_jobs over it.
        $job = $this->poll($workspace);

        $job->assertReleased(delay: 5);
        $job->assertNotFailed();
    }

    public function test_deleting_a_workspace_ends_its_watch_without_a_failure(): void
    {
        // The queue holds work for a workspace that no longer exists, which is
        // ordinary: someone deleted it while a document was being processed.
        // failed_jobs is where a human looks for real problems, so a finished
        // watch must not leave an entry there.
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)->post(route('workspaces.documents.store', $workspace), [
            'file' => UploadedFile::fake()->create('handbook.pdf', 50, 'application/pdf'),
        ]);

        $this->assertGreaterThan(0, DB::table('jobs')->count());

        $this->actingAs($owner)->delete(route('workspaces.destroy', $workspace));

        // Work the queue the way the worker container does.
        while (DB::table('jobs')->count() > 0) {
            Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        }

        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_watchers_are_deduplicated_per_workspace(): void
    {
        // Uploading three documents in a row must not start three watchers:
        // each poll syncs the whole workspace, so one already covers every
        // pending document. The queue enforces that from uniqueId().
        $workspace = Workspace::factory()->create();
        $job = new WatchDocumentIngestion($workspace);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame($workspace->id, $job->uniqueId());

        // The lock has to outlast the whole schedule, or a second watcher
        // could start while the first is still waiting.
        $this->assertGreaterThan(5 + 10 + 15 + 20 + 30 + 30 + 60 + 60 + 120 + 120 + 300 + 300, $job->uniqueFor);
    }

    public function test_the_queue_worker_cannot_stop_the_watch_early(): void
    {
        // tries() is derived from the poll schedule; a hard-coded number here
        // would eventually disagree with it and cut the watch short.
        $this->assertSame(13, (new WatchDocumentIngestion(Workspace::factory()->create()))->tries());
    }
}
