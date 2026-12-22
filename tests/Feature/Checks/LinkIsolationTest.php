<?php

namespace Tests\Feature\Checks;

use App\Actions\Workspaces\RevokeMembership;
use App\Models\ActivityLog;
use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** S-T02 and S-T03 for ShortLink routes. */
class LinkIsolationTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    public function test_replayed_link_requests_across_workspaces_return_404_and_change_nothing(): void
    {
        $mine = Workspace::factory()->create(['slug' => 'acme']);
        $theirs = Workspace::factory()->create(['slug' => 'acme-2']);
        $me = $mine->owner;
        $link = $this->makeLink($theirs, null, ['alias' => 'their-link']);
        $before = [$link->fresh()->toArray(), LinkChange::query()->count(), ActivityLog::query()->where('workspace_id', $theirs->id)->count()];

        $this->actingAs($me);
        $this->get(route('links.index', $theirs->slug))->assertNotFound();
        $this->get(route('links.create', $theirs->slug))->assertNotFound();
        $this->get(route('links.index', $mine->slug))->assertOk()->assertDontSee('their-link');
        foreach ([$theirs->slug, $mine->slug] as $slug) {
            $this->get(route('links.show', [$slug, $link->id]))->assertNotFound();
            $this->get(route('links.edit', [$slug, $link->id]))->assertNotFound();
            $this->patch(route('links.update', [$slug, $link->id]), ['destination' => 'https://evil.example.com', 'password_action' => 'keep'])->assertNotFound();
            $this->post(route('links.status', [$slug, $link->id]), ['status' => 'paused'])->assertNotFound();
            $this->delete(route('links.destroy', [$slug, $link->id]))->assertNotFound();
            $this->get(route('links.qr', [$slug, $link->id]))->assertNotFound();
            $this->get(route('links.export', [$slug, $link->id]))->assertNotFound();
        }
        $this->post(route('links.store', $theirs->slug), ['destination' => 'https://example.com', 'alias' => 'sneak'])->assertNotFound();

        $this->assertSame($before, [$link->fresh()->toArray(), LinkChange::query()->count(), ActivityLog::query()->where('workspace_id', $theirs->id)->count()]);
        $this->assertSame(1, ShortLink::query()->count());
    }

    public function test_a_removed_member_loses_link_access_on_the_next_request(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $link = $this->makeLink($workspace, $member, ['alias' => 'mine']);

        $this->actingAs($member)->get(route('links.edit', [$workspace->slug, $link->id]))->assertOk();

        app(RevokeMembership::class)->handle($workspace->owner, $workspace, $workspace->memberships()->where('user_id', $member->id)->value('id'));

        $this->patch(route('links.update', [$workspace->slug, $link->id]), ['destination' => 'https://example.com/late', 'password_action' => 'keep'])->assertNotFound();
        $this->get(route('links.qr', [$workspace->slug, $link->id]))->assertNotFound();
        $this->assertSame('https://example.com/menu.pdf', $link->fresh()->destination);
    }
}
