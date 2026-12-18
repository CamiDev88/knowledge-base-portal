<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Enums\WorkspaceRole;
use App\Models\Document;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests that POST straight to a route prove the server side works but
 * say nothing about whether the page can actually reach it. A button that
 * renders and does nothing when clicked passes every one of those tests.
 *
 * These assertions close that gap for the forms on the workspace page: Breeze's
 * secondary button defaults to type="button", so a submit button has to say so
 * explicitly or the form is unreachable from the browser.
 */
final class DocumentActionsRenderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Workspace, 1: User}
     */
    private function workspaceWithPendingDocument(): array
    {
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();
        Document::factory()->for($workspace)->create();

        return [$workspace, $member];
    }

    private function formFor(string $html, string $action): string
    {
        $pattern = '/<form[^>]*action="'.preg_quote($action, '/').'"[^>]*>.*?<\/form>/s';

        $this->assertMatchesRegularExpression(
            $pattern,
            $html,
            "No form on the page posts to [{$action}]."
        );

        preg_match($pattern, $html, $matches);

        return $matches[0];
    }

    public function test_the_refresh_status_button_submits_its_form(): void
    {
        [$workspace, $member] = $this->workspaceWithPendingDocument();

        $html = (string) $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->getContent();

        $this->assertStringContainsString(
            'type="submit"',
            $this->formFor($html, route('workspaces.documents.sync', $workspace)),
            'The refresh button renders but cannot submit, so clicking it does nothing.',
        );
    }

    public function test_the_upload_form_submits_and_accepts_a_file(): void
    {
        [$workspace, $member] = $this->workspaceWithPendingDocument();

        $html = (string) $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->getContent();

        $form = $this->formFor($html, route('workspaces.documents.store', $workspace));

        $this->assertStringContainsString('type="submit"', $form);
        // Without this a PDF never reaches the server, whatever the route does.
        $this->assertStringContainsString('enctype="multipart/form-data"', $form);
    }

    public function test_the_delete_workspace_button_submits_its_form(): void
    {
        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create();

        $html = (string) $this->actingAs($owner)
            ->get(route('workspaces.show', $workspace))
            ->getContent();

        $form = $this->formFor($html, route('workspaces.destroy', $workspace));

        $this->assertStringContainsString('type="submit"', $form);
        $this->assertStringContainsString('name="_method" value="DELETE"', $form);
    }

    public function test_the_page_exposes_the_workspace_channel_to_listen_on(): void
    {
        // Without this attribute the JavaScript has no channel to subscribe
        // to, so live updates silently never happen — and every server-side
        // test would still pass.
        [$workspace, $member] = $this->workspaceWithPendingDocument();

        $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->assertOk()
            ->assertSee('data-workspace-channel="'.$workspace->id.'"', escape: false);
    }

    public function test_each_document_row_can_be_found_by_the_browser(): void
    {
        // The broadcast replaces a row by this identifier.
        [$workspace, $member] = $this->workspaceWithPendingDocument();
        $document = $workspace->documents()->sole();

        $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->assertOk()
            ->assertSee('data-document-id="'.$document->id.'"', escape: false);
    }

    public function test_an_empty_workspace_still_renders_a_table_to_receive_rows(): void
    {
        // A document someone else uploads arrives over the channel, and it
        // needs somewhere to arrive: with no table at all the first live row
        // would have nowhere to go.
        $member = User::factory()->create();
        $workspace = Workspace::factory()->withMember($member, WorkspaceRole::MEMBER)->create();

        $response = $this->actingAs($member)->get(route('workspaces.show', $workspace));

        $response->assertOk();
        $response->assertSee('data-documents', escape: false);
        $response->assertSee('data-documents-empty', escape: false);
        $response->assertSee('No documents yet.');
    }

    public function test_the_layout_hands_the_browser_its_broadcasting_settings(): void
    {
        // Compiled assets cannot carry these: the bundle is built in a
        // container with no .env. The server renders them per request instead,
        // and only the public key — never the secret.
        config([
            'broadcasting.connections.reverb.key' => 'public-app-key',
            'broadcasting.connections.reverb.secret' => 'secret-that-must-stay-here',
            // The address PHP uses to publish must not reach the browser: in
            // Docker it is a name only the compose network resolves.
            'broadcasting.connections.reverb.options.host' => 'reverb',
            'portal.broadcasting.public_host' => 'localhost',
            'portal.broadcasting.public_port' => 8081,
            'portal.broadcasting.public_scheme' => 'http',
        ]);

        [$workspace, $member] = $this->workspaceWithPendingDocument();

        $response = $this->actingAs($member)->get(route('workspaces.show', $workspace));

        $response->assertOk();
        $response->assertSee('id="broadcasting-config"', escape: false);
        $response->assertSee('public-app-key');
        $response->assertSee('localhost');
        $response->assertDontSee('secret-that-must-stay-here');

        // Handing the browser the internal address would leave every page
        // trying to open a WebSocket to a host it cannot resolve.
        $response->assertDontSee('"host":"reverb"', escape: false);
    }

    public function test_nothing_is_handed_over_when_broadcasting_is_off(): void
    {
        config(['broadcasting.default' => 'log']);

        [$workspace, $member] = $this->workspaceWithPendingDocument();

        $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->assertOk()
            ->assertDontSee('id="broadcasting-config"', escape: false);
    }
}
