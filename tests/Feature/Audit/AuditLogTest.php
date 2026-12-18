<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Enums\AuditAction;
use App\Enums\WorkspaceRole;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Rag\FakeRagGateway;
use App\Rag\RagGateway;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The audit log is written by a listener on WorkspaceActivity. These tests go
 * through the real listener rather than faking the event: what matters is that
 * an entry exists afterwards, not that a dispatch happened.
 */
final class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertInstanceOf(
            FakeRagGateway::class,
            app(RagGateway::class),
            'The suite must never bind the real gateway.',
        );
    }

    private function latest(Workspace $workspace): AuditEvent
    {
        return $workspace->auditEvents()->latest('id')->firstOrFail();
    }

    public function test_creating_a_workspace_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workspaces.store'), ['name' => 'Acme Legal']);

        $workspace = Workspace::query()->sole();
        $event = $this->latest($workspace);

        $this->assertSame(AuditAction::WORKSPACE_CREATED, $event->actionEnum());
        $this->assertSame('Acme Legal', $event->subject);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame($user->name, $event->actor_name);
    }

    public function test_uploading_a_document_is_recorded(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(route('workspaces.documents.store', $workspace), [
            'file' => UploadedFile::fake()->create('handbook.pdf', 20, 'application/pdf'),
        ]);

        $event = $this->latest($workspace);
        $this->assertSame(AuditAction::DOCUMENT_UPLOADED, $event->actionEnum());
        $this->assertSame('handbook.pdf', $event->subject);
    }

    public function test_asking_a_question_is_recorded_with_how_many_sources_it_cited(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(
            route('workspaces.questions.store', $workspace),
            ['question' => 'What is the refund policy?'],
        );

        $event = $this->latest($workspace);
        $this->assertSame(AuditAction::QUESTION_ASKED, $event->actionEnum());
        $this->assertSame('What is the refund policy?', $event->subject);
        $this->assertArrayHasKey('citations', (array) $event->context);
    }

    public function test_member_changes_are_recorded_with_the_roles_involved(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)->post(route('workspaces.members.store', $workspace), [
            'email' => $invitee->email,
            'role' => WorkspaceRole::VIEWER->value,
        ]);
        $added = $this->latest($workspace);
        $this->assertSame(AuditAction::MEMBER_ADDED, $added->actionEnum());
        $this->assertSame($invitee->name, $added->subject);

        $this->actingAs($owner)->patch(route('workspaces.members.update', [$workspace, $invitee]), [
            'role' => WorkspaceRole::ADMIN->value,
        ]);
        $changed = $this->latest($workspace);
        $this->assertSame(AuditAction::MEMBER_ROLE_CHANGED, $changed->actionEnum());
        $this->assertSame(
            ['from' => WorkspaceRole::VIEWER->value, 'to' => WorkspaceRole::ADMIN->value],
            $changed->context,
        );

        $this->actingAs($owner)->delete(route('workspaces.members.destroy', [$workspace, $invitee]));
        $this->assertSame(AuditAction::MEMBER_REMOVED, $this->latest($workspace)->actionEnum());
    }

    public function test_changing_the_quota_is_recorded(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)->patch(route('workspaces.quota.update', $workspace), [
            'monthly_question_limit' => 500,
        ]);

        $event = $this->latest($workspace);
        $this->assertSame(AuditAction::QUOTA_CHANGED, $event->actionEnum());
        $this->assertSame(['from' => null, 'to' => 500], $event->context);
    }

    public function test_an_entry_still_names_the_actor_after_their_account_is_deleted(): void
    {
        // An audit trail that forgets who acted is not an audit trail, so the
        // name is copied onto the entry rather than joined from users.
        $member = User::factory()->create(['name' => 'Dana Example']);
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)->post(route('workspaces.documents.store', $workspace), [
            'file' => UploadedFile::fake()->create('handbook.pdf', 20, 'application/pdf'),
        ]);

        $member->delete();

        $event = $this->latest($workspace);
        $this->assertNull($event->actor_id);
        $this->assertSame('Dana Example', $event->actor_name);
    }

    public function test_a_long_question_does_not_overflow_the_audit_subject(): void
    {
        // The runtime database is PostgreSQL, which rejects a varchar(255)
        // overflow outright. Unbounded, a long question would spend the LLM
        // call, store the answer, and only then fail the request in here.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        $question = str_repeat('Why does this happen and what should we do about it? ', 15);

        $this->assertGreaterThan(255, mb_strlen($question), 'This test needs an over-long question.');

        $this->actingAs($member)
            ->post(route('workspaces.questions.store', $workspace), ['question' => $question])
            ->assertSessionHasNoErrors();

        $event = $this->latest($workspace);
        $this->assertLessThanOrEqual(255, mb_strlen((string) $event->subject));

        // The full text is still recoverable from the history itself.
        $this->assertSame(trim($question), $workspace->questions()->sole()->question);
    }

    public function test_an_admin_can_read_the_audit_log(): void
    {
        $admin = User::factory()->create();
        $workspace = Workspace::factory()
            ->ownedBy(User::factory()->create())
            ->withMember($admin, WorkspaceRole::ADMIN)
            ->create();
        AuditEvent::factory()->for($workspace)->create(['actor_name' => 'Someone Else']);

        $this->actingAs($admin)
            ->get(route('workspaces.audit.index', $workspace))
            ->assertOk()
            ->assertSee('Someone Else');
    }

    public function test_a_member_cannot_read_the_audit_log(): void
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $this->actingAs($member)
            ->get(route('workspaces.audit.index', $workspace))
            ->assertForbidden();
    }

    public function test_an_action_the_current_code_does_not_know_still_renders(): void
    {
        // A row written by a newer or retired version of the application. An
        // enum cast would resolve it through from() and throw, making the whole
        // log unreadable — which is the opposite of what an append-only trail
        // is for.
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        DB::table('audit_events')->insert([
            'workspace_id' => $workspace->id,
            'actor_name' => 'Someone',
            'action' => 'workspace.renamed',
            'subject' => 'a retired action',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.audit.index', $workspace))
            ->assertOk()
            ->assertSee('workspace.renamed')
            ->assertSee('a retired action');

        $this->assertNull($this->latest($workspace)->actionEnum());
    }

    public function test_the_log_pages_on_a_unique_ordering(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();
        AuditEvent::factory()->count(3)->for($workspace)->create(['created_at' => now()]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->actingAs($owner)->get(route('workspaces.audit.index', $workspace))->assertOk();

        $this->assertTrue(
            collect($queries)->contains(
                fn (string $sql): bool => str_contains($sql, 'order by') && str_contains($sql, 'id" desc'),
            ),
            'An append-only log must page on a unique key, not on whole-second timestamps.',
        );
    }

    public function test_the_audit_log_is_scoped_to_its_workspace(): void
    {
        $owner = User::factory()->create();
        $mine = Workspace::factory()->ownedBy($owner)->create();
        $other = Workspace::factory()->ownedBy($owner)->create();
        AuditEvent::factory()->for($other)->create(['subject' => 'other-workspace-secret.pdf']);

        $this->actingAs($owner)
            ->get(route('workspaces.audit.index', $mine))
            ->assertOk()
            ->assertDontSee('other-workspace-secret.pdf');
    }
}
