<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Documents\SyncWorkspaceDocuments;
use App\Models\Workspace;
use App\Rag\Contract\DocumentStatus;
use App\Rag\Exceptions\RagException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Follows a workspace's pending documents until ingestion settles.
 *
 * The RAG API ingests asynchronously and calls nobody back, so somebody has to
 * ask. Before this job that somebody was the person's own page load, which put
 * an upstream round trip — and its timeout — in front of a render. Moving the
 * polling here is the real change: the waiting happens in a worker, and the
 * answer reaches every open page over Reverb as soon as it arrives.
 *
 * The poll is deliberately patient rather than frequent: a few seconds apart
 * at first, backing off to minutes, because ingestion takes as long as the
 * document is large and nothing is gained by asking faster.
 *
 * One watcher per workspace. `ShouldBeUnique` holds its lock across releases,
 * so a second upload while a watcher is alive does not start a second one —
 * it does not need to, because each poll syncs the whole workspace and will
 * pick the new document up on its next pass.
 *
 * If the RAG API is unreachable the job keeps its patience and logs, instead
 * of failing: an outage is an expected state of the world, not a bug, and the
 * documents are not lost — the next sync finds them.
 */
final class WatchDocumentIngestion implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before each subsequent poll. Runs out after about
     * eighteen minutes, at which point ingestion is not merely slow.
     *
     * @var list<int>
     */
    private const SCHEDULE = [5, 10, 15, 20, 30, 30, 60, 60, 120, 120, 300, 300];

    /**
     * Comfortably longer than SCHEDULE adds up to, so the uniqueness lock
     * cannot expire while a watcher is still working.
     */
    public int $uniqueFor = 1800;

    /**
     * A workspace deleted while its documents were still being watched is a
     * finished watch, not a failure. Without this the job lands in
     * failed_jobs, which is where a human looks for real problems — Laravel's
     * own broadcast job defaults to the same behaviour for the same reason.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Workspace $workspace) {}

    public function uniqueId(): string
    {
        return $this->workspace->id;
    }

    /**
     * The first poll plus one for every wait in the schedule, derived from the
     * schedule itself so the queue worker cannot disagree with pollAgain()
     * about when to stop. Counting only the waits would leave the last of them
     * unreachable and end the watch five minutes early.
     */
    public function tries(): int
    {
        return count(self::SCHEDULE) + 1;
    }

    public function handle(SyncWorkspaceDocuments $sync): void
    {
        try {
            // Broadcasts every row it changes; this job never does so itself.
            $sync->handle($this->workspace);
        } catch (RagException $exception) {
            report($exception);

            $this->pollAgain('the document service is unreachable');

            return;
        }

        if (! $this->hasPendingDocuments()) {
            return;
        }

        $this->pollAgain('ingestion is still pending');
    }

    private function hasPendingDocuments(): bool
    {
        return $this->workspace
            ->documents()
            ->where('status', DocumentStatus::PENDING)
            ->exists();
    }

    /**
     * Releasing — rather than re-dispatching — keeps the attempt count and the
     * uniqueness lock, so the watch stays a single job from start to finish.
     */
    private function pollAgain(string $because): void
    {
        $attempt = $this->attempts();

        if ($attempt > count(self::SCHEDULE)) {
            Log::warning('Gave up watching workspace document ingestion.', [
                'workspace_id' => $this->workspace->id,
                'attempts' => $attempt,
                'reason' => $because,
            ]);

            return;
        }

        $this->release(self::SCHEDULE[$attempt - 1]);
    }
}
