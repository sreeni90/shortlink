<?php

namespace Tests\Feature\Links;

use App\Actions\Links\ModerateShortLink;
use App\Enums\Role;
use App\Models\LinkChange;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** A02-02: library, editing, QR codes, roles and exports. A02-T06. */
class LinkLibraryTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    public function test_the_library_lists_and_filters_this_workspace_only(): void
    {
        $workspace = Workspace::factory()->create();
        $other = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'active-one']);
        $paused = $this->makeLink($workspace, null, ['alias' => 'paused-one']);
        $paused->forceFill(['status' => 'paused'])->save();
        $this->makeLink($workspace, null, ['alias' => 'expired-one', 'expires_at' => now()->addMinute()]);
        $this->makeLink($other, null, ['alias' => 'not-mine']);
        $this->travel(2)->minutes();

        $this->actingAs($workspace->owner);
        $this->get(route('links.index', $workspace->slug))->assertOk()
            ->assertSee('active-one')->assertSee('paused-one')->assertSee('expired-one')->assertDontSee('not-mine');
        $this->get(route('links.index', [$workspace->slug, 'status' => 'paused']))
            ->assertSee('paused-one')->assertDontSee('active-one');
        $this->get(route('links.index', [$workspace->slug, 'status' => 'expired']))
            ->assertSee('expired-one')->assertDontSee('paused-one');
        $this->get(route('links.index', [$workspace->slug, 'status' => 'active']))
            ->assertSee('active-one')->assertDontSee('expired-one');
        $this->get(route('links.index', [$workspace->slug, 'q' => 'paused']))
            ->assertSee('paused-one')->assertDontSee('active-one');
    }

    public function test_editing_the_target_preserves_the_printed_address_and_qr_code(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'flyer']);
        $this->actingAs($workspace->owner);

        $before = $this->get(route('links.qr', [$workspace->slug, $link->id]))->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')->getContent();
        $this->assertStringContainsString('<svg', $before);

        $this->patch(route('links.update', [$workspace->slug, $link->id]), [
            'destination' => 'https://example.com/new-menu.pdf?secret=1', 'password_action' => 'keep',
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $link->refresh();
        $this->assertSame('flyer', $link->alias);
        $this->assertSame(2, $link->revision);
        $this->assertSame($before, $this->get(route('links.qr', [$workspace->slug, $link->id]))->getContent());
        $this->visit('flyer')->assertRedirect('https://example.com/new-menu.pdf?secret=1');

        // The audit trail records the change and the host, never the query string.
        $change = LinkChange::query()->where('action', 'destination_changed')->sole();
        $this->assertSame(2, $change->revision);
        $this->assertSame('example.com', $change->destination_host);
        $this->assertStringNotContainsString('secret', json_encode(LinkChange::query()->get()));

        $png = $this->get(route('links.qr', [$workspace->slug, $link->id, 'format' => 'png', 'download' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());
        $this->assertStringContainsString('attachment', $png->headers->get('Content-Disposition'));
    }

    public function test_members_edit_their_own_links_and_managers_edit_any(): void
    {
        $workspace = Workspace::factory()->create();
        $author = $this->memberOf($workspace);
        $colleague = $this->memberOf($workspace);
        $manager = $this->memberOf($workspace, Role::Manager);
        $link = $this->makeLink($workspace, $author, ['alias' => 'mine']);
        $payload = ['destination' => 'https://example.com/changed', 'password_action' => 'keep'];

        $this->actingAs($colleague)->patch(route('links.update', [$workspace->slug, $link->id]), $payload)->assertForbidden();
        $this->actingAs($colleague)->post(route('links.status', [$workspace->slug, $link->id]), ['status' => 'paused'])->assertForbidden();
        $this->actingAs($colleague)->delete(route('links.destroy', [$workspace->slug, $link->id]))->assertForbidden();
        $this->actingAs($colleague)->get(route('links.show', [$workspace->slug, $link->id]))->assertOk();
        $this->assertSame(1, $link->fresh()->revision);

        $this->actingAs($author)->patch(route('links.update', [$workspace->slug, $link->id]), $payload)->assertStatus(303);
        $this->actingAs($manager)->post(route('links.status', [$workspace->slug, $link->id]), ['status' => 'paused'])->assertStatus(303);
        $this->assertTrue($link->fresh()->isPaused());
    }

    public function test_a02_t06_a_suspension_survives_owner_edits_and_cannot_be_lifted_by_the_owner(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'promo']);
        $operator = User::factory()->create(['is_operator' => true]);
        app(ModerateShortLink::class)->suspend($operator, $link, 'Phishing page');

        $this->actingAs($workspace->owner);
        $this->patch(route('links.update', [$workspace->slug, $link->id]), [
            'destination' => 'https://example.com/clean', 'password_action' => 'keep', 'expires_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertStatus(303);
        $this->post(route('links.status', [$workspace->slug, $link->id]), ['status' => 'paused'])->assertStatus(303);
        $this->post(route('links.status', [$workspace->slug, $link->id]), ['status' => 'enabled'])->assertSessionHasErrors('status');

        $link->refresh();
        $this->assertTrue($link->isSuspended());
        $this->assertSame('Phishing page', $link->suspension_reason);
        $this->assertTrue($link->isPaused());
        $this->visit('promo')->assertStatus(410);

        $this->get(route('links.index', $workspace->slug))->assertSee('Suspended by operator');
    }

    public function test_managers_export_aggregate_counts_and_members_cannot(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $link = $this->makeLink($workspace, $member, ['alias' => 'lunch']);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        $this->visit('lunch', ['Referer' => 'https://=cmd.example.com/x']);
        $this->visit('lunch', ['Referer' => 'https://news.example.org/x?id=1']);
        $this->visit('lunch');
        $this->visit('lunch', ['User-Agent' => 'Twitterbot/1.0']);

        $this->actingAs($member)->get(route('links.export', [$workspace->slug, $link->id]))->assertForbidden();
        $this->actingAs($member)->get(route('links.show', [$workspace->slug, $link->id]))->assertOk()->assertDontSee('Export CSV');

        $csv = $this->actingAs($workspace->owner)->get(route('links.export', [$workspace->slug, $link->id]))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $lines = array_values(array_filter(explode("\n", $csv)));
        $this->assertSame('alias,day_utc,referrer_host,successful_redirects', $lines[0]);
        $this->assertSame(['lunch,2026-06-01,(direct),2', 'lunch,2026-06-01,news.example.org,1'], array_slice($lines, 1));
        $this->assertStringNotContainsString('id=1', $csv);
    }

    public function test_the_results_page_shows_counts_by_day_and_host(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'lunch']);
        $this->visit('lunch', ['Referer' => 'https://news.example.org/x']);

        $this->actingAs($workspace->owner)->get(route('links.show', [$workspace->slug, $link->id]))->assertOk()
            ->assertSee('1 successful redirect in total')->assertSee('news.example.org')->assertSee(now('UTC')->toDateString())
            ->assertSee('Export CSV');
    }
}
