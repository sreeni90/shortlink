<?php

namespace Tests\Feature\Links;

use App\Actions\Links\SetShortLinkStatus;
use App\Actions\Links\UpdateShortLink;
use App\Models\DailyVisit;
use App\Models\ShortLink;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** A02-03 and A02-04: guarded redirects and the success counter. A02-T02..T05. */
class GuardedRedirectTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
    }

    private function redirects(ShortLink $link): int
    {
        return (int) DailyVisit::query()->where('short_link_id', $link->id)->sum('count');
    }

    public function test_an_active_link_redirects_with_a_revocable_302(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'lunch']);

        $response = $this->visit('lunch')->assertStatus(302)->assertRedirect('https://example.com/menu.pdf');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame(1, $this->redirects($link));
    }

    public function test_a02_t05_pausing_after_one_scan_stops_the_next_scan(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'flyer']);

        $first = $this->visit('flyer')->assertStatus(302);
        $this->assertNotSame(301, $first->getStatusCode());
        $this->assertStringContainsString('no-store', $first->headers->get('Cache-Control'));

        app(SetShortLinkStatus::class)->handle($this->workspace->owner, $link, ShortLink::PAUSED);

        $second = $this->visit('flyer')->assertNotFound();
        $this->assertStringContainsString('no-store', $second->headers->get('Cache-Control'));
        $this->assertSame(1, $this->redirects($link));
    }

    public function test_unknown_paused_and_deleted_aliases_return_404(): void
    {
        $paused = $this->makeLink($this->workspace, null, ['alias' => 'paused']);
        app(SetShortLinkStatus::class)->handle($this->workspace->owner, $paused, ShortLink::PAUSED);
        $deleted = $this->makeLink($this->workspace, null, ['alias' => 'deleted']);
        $deleted->delete();

        $this->visit('nothing-here')->assertNotFound();
        $this->visit('paused')->assertNotFound()->assertDontSee('example.com');
        $this->visit('deleted')->assertNotFound();
        $this->visit('a')->assertNotFound();
        $this->assertSame(0, DailyVisit::query()->count());
    }

    public function test_a02_t03_a_visit_exactly_at_expiry_returns_410_and_records_nothing(): void
    {
        $expiry = Carbon::parse('2026-05-01 18:00:00', 'UTC');
        $link = $this->makeLink($this->workspace, null, ['alias' => 'closing', 'expires_at' => $expiry]);

        $this->travelTo($expiry->copy()->subSecond());
        $this->visit('closing')->assertStatus(302);

        $this->travelTo($expiry);
        $this->visit('closing')->assertStatus(410)->assertDontSee('example.com/menu');
        $this->assertSame(1, $this->redirects($link));

        // Renewing brings it back.
        app(UpdateShortLink::class)->handle($this->workspace->owner, $link, [
            'destination' => $link->destination, 'password_action' => 'keep', 'expires_at' => $expiry->copy()->addDay(),
        ]);
        $this->visit('closing')->assertStatus(302);
    }

    public function test_password_prompts_never_reveal_the_target_and_are_not_counted(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'vip-room', 'password' => 'open-sesame', 'destination' => 'https://secret.example.com/vip?token=abc']);

        $this->visit('vip-room')->assertOk()->assertSee('Password required')->assertDontSee('secret.example.com');

        $this->post('/r/vip-room/unlock', ['password' => 'wrong'])->assertRedirect('/r/vip-room')->assertSessionHasErrors('password');
        $this->visit('vip-room')->assertOk()->assertDontSee('secret.example.com');
        $this->assertSame(0, $this->redirects($link));

        $this->post('/r/vip-room/unlock', ['password' => 'open-sesame'])->assertStatus(303)->assertRedirect('/r/vip-room');
        $this->visit('vip-room', ['Referer' => 'http://localhost/r/vip-room'])->assertRedirect('https://secret.example.com/vip?token=abc');
        $this->assertSame(1, $this->redirects($link));
        // The prompt page on this site is not a referrer.
        $this->assertSame('', DailyVisit::query()->sole()->referrer_host);
    }

    public function test_a02_t02_changing_the_password_ends_earlier_unlocks(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'vip-room', 'password' => 'first-pass']);

        $this->post('/r/vip-room/unlock', ['password' => 'first-pass'])->assertStatus(303);
        $this->visit('vip-room')->assertStatus(302);

        app(UpdateShortLink::class)->handle($this->workspace->owner, $link, [
            'destination' => $link->destination, 'password_action' => 'set', 'password' => 'second-pass', 'expires_at' => null,
        ]);

        $this->visit('vip-room')->assertOk()->assertSee('Password required');
        $this->post('/r/vip-room/unlock', ['password' => 'first-pass'])->assertSessionHasErrors('password');
        $this->post('/r/vip-room/unlock', ['password' => 'second-pass'])->assertStatus(303);
        $this->visit('vip-room')->assertStatus(302);
    }

    public function test_any_edit_increments_the_revision_and_invalidates_grants(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'vip-room', 'password' => 'first-pass']);
        $this->post('/r/vip-room/unlock', ['password' => 'first-pass']);

        app(UpdateShortLink::class)->handle($this->workspace->owner, $link, [
            'destination' => 'https://example.com/new', 'password_action' => 'keep', 'expires_at' => null,
        ]);

        $this->assertSame(2, $link->fresh()->revision);
        $this->visit('vip-room')->assertOk()->assertSee('Password required');
    }

    public function test_a02_t04_repeated_wrong_passwords_are_rate_limited_without_exposing_the_target(): void
    {
        $this->makeLink($this->workspace, null, ['alias' => 'vip-room', 'password' => 'right-one', 'destination' => 'https://secret.example.com/x']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/r/vip-room/unlock', ['password' => 'guess-'.$i])->assertSessionHasErrors('password');
        }
        $limited = $this->post('/r/vip-room/unlock', ['password' => 'right-one'])->assertStatus(429);
        $this->assertStringNotContainsString('secret.example.com', $limited->getContent());
        $this->assertStringContainsString('no-store', $limited->headers->get('Cache-Control'));
        $this->visit('vip-room')->assertOk()->assertSee('Password required');

        // Another visitor is not locked out by one address's guesses.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/r/vip-room/unlock', ['password' => 'right-one'])->assertStatus(303);
    }

    public function test_only_successful_browser_redirects_are_counted_by_day_and_host(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'lunch']);
        $this->travelTo('2026-04-01 23:59:00');

        $this->visit('lunch', ['Referer' => 'https://news.example.org/story?utm=secret&email=a@b.c'])->assertStatus(302);
        $this->visit('lunch', ['Referer' => 'https://NEWS.example.org/other'])->assertStatus(302);
        $this->visit('lunch')->assertStatus(302);
        // Link previews, bots and HEAD requests follow the link but are not counted.
        $this->visit('lunch', ['User-Agent' => 'facebookexternalhit/1.1'])->assertStatus(302);
        $this->visit('lunch', ['User-Agent' => 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)'])->assertStatus(302);
        $this->visit('lunch', ['User-Agent' => ''])->assertStatus(302);
        $this->call('HEAD', '/r/lunch', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0'])->assertStatus(302);

        $this->travelTo('2026-04-02 00:00:30');
        $this->visit('lunch')->assertStatus(302);

        $rows = DailyVisit::query()->orderBy('day_utc')->orderBy('referrer_host')->get()
            ->map(fn ($r) => [$r->day_utc->toDateString(), $r->referrer_host, $r->count])->all();
        $this->assertSame([
            ['2026-04-01', '', 1],
            ['2026-04-01', 'news.example.org', 2],
            ['2026-04-02', '', 1],
        ], $rows);

        // No full referrer is stored anywhere.
        $dump = json_encode(DB::table('daily_visits')->get()).json_encode(DB::table('link_changes')->get());
        $this->assertStringNotContainsString('utm', $dump);
        $this->assertStringNotContainsString('story', $dump);
        $this->assertSame(4, $this->redirects($link));
    }

    public function test_status_and_destination_are_rechecked_on_every_request(): void
    {
        $link = $this->makeLink($this->workspace, null, ['alias' => 'lunch']);
        $this->visit('lunch')->assertRedirect('https://example.com/menu.pdf');

        // A destination stored before a rule tightened is not followed.
        DB::table('short_links')->where('id', $link->id)->update(['destination' => 'javascript:alert(1)']);
        $this->visit('lunch')->assertStatus(410);
    }

    public function test_aliases_are_case_insensitive_in_the_address(): void
    {
        $this->makeLink($this->workspace, null, ['alias' => 'lunch']);
        $this->visit('LUNCH')->assertStatus(302);
    }
}
