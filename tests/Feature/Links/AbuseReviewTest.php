<?php

namespace Tests\Feature\Links;

use App\Models\AbuseReport;
use App\Models\DailyVisit;
use App\Models\LinkChange;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** A02-05: reporting without a redirect, operator suspension and restore. */
class AbuseReviewTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    public function test_anyone_can_report_a_link_without_following_it(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'lunch']);

        $this->get(route('reports.create', ['alias' => 'lunch']))->assertOk()
            ->assertSee('value="lunch"', false)->assertDontSee('example.com/menu');

        $this->post(route('reports.store'), [
            'alias' => 'LUNCH', 'category' => 'phishing', 'description' => 'Asks for bank details.',
        ])->assertRedirect(route('reports.thanks'));
        $this->post(route('reports.store.alias', 'lunch'), [
            'category' => 'spam', 'description' => 'Sent to me unasked.',
        ])->assertRedirect(route('reports.thanks'));

        $this->assertSame(2, AbuseReport::query()->where('short_link_id', $link->id)->count());
        $this->assertSame(0, DailyVisit::query()->count());
    }

    public function test_reports_for_unknown_aliases_are_refused(): void
    {
        $this->post(route('reports.store'), ['alias' => 'nope-nope', 'category' => 'spam', 'description' => 'Something odd here.'])
            ->assertSessionHasErrors('alias');
        $this->assertSame(0, AbuseReport::query()->count());
    }

    public function test_a_repeated_report_submission_is_stored_once(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'lunch']);
        $payload = ['alias' => 'lunch', 'category' => 'spam', 'description' => 'Sent to me unasked.', 'submission_key' => (string) Str::uuid()];

        $this->post(route('reports.store'), $payload)->assertRedirect(route('reports.thanks'));
        $this->post(route('reports.store'), $payload)->assertRedirect(route('reports.thanks'));

        $this->assertSame(1, AbuseReport::query()->count());
    }

    public function test_report_submissions_are_throttled(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'lunch']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('reports.store'), ['alias' => 'lunch', 'category' => 'spam', 'description' => 'Report number '.$i]);
        }
        $this->post(route('reports.store'), ['alias' => 'lunch', 'category' => 'spam', 'description' => 'One too many'])->assertStatus(429);
        $this->assertSame(5, AbuseReport::query()->count());
    }

    public function test_only_operators_can_review_reports(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'lunch']);

        $this->actingAs($workspace->owner)->get(route('operator.links.index'))->assertNotFound();
        $this->actingAs($workspace->owner)->post(route('operator.links.suspend', $link->id), ['reason' => 'Mine'])->assertNotFound();
        $this->assertFalse($link->fresh()->isSuspended());
    }

    public function test_an_operator_suspends_with_a_reason_and_later_restores(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'lunch']);
        $operator = User::factory()->create(['is_operator' => true]);
        $this->post(route('reports.store'), ['alias' => 'lunch', 'category' => 'phishing', 'description' => 'Asks for bank details.']);

        $this->actingAs($operator)->get(route('operator.links.index'))->assertOk()
            ->assertSee('Asks for bank details.')->assertSee('/r/lunch')->assertSee('https://example.com/menu.pdf');

        $this->post(route('operator.links.suspend', $link->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('operator.links.suspend', $link->id), ['reason' => 'Confirmed phishing'])->assertStatus(303);

        $link->refresh();
        $this->assertTrue($link->isSuspended());
        $this->assertSame('Confirmed phishing', $link->suspension_reason);
        $report = AbuseReport::query()->sole();
        $this->assertSame(['suspended', $operator->id], [$report->decision, $report->reviewed_by]);
        $this->assertNotNull($report->resolved_at);

        auth()->logout();
        $this->visit('lunch')->assertStatus(410)->assertDontSee('example.com/menu');

        $this->actingAs($operator)->post(route('operator.links.restore', $link->id))->assertStatus(303);
        auth()->logout();
        $this->visit('lunch')->assertStatus(302);

        $this->assertSame(['created', 'suspended', 'restored'], LinkChange::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_an_operator_can_find_a_link_by_alias_and_dismiss_a_report(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'lunch']);
        $operator = User::factory()->create(['is_operator' => true]);
        $this->post(route('reports.store'), ['alias' => 'lunch', 'category' => 'other', 'description' => 'Not sure about this one.']);

        $this->actingAs($operator)->get(route('operator.links.index', ['alias' => 'lunch']))->assertOk()->assertSee('Search result');
        $this->post(route('operator.reports.dismiss', AbuseReport::query()->sole()->id))->assertStatus(303);

        $this->assertSame('dismissed', AbuseReport::query()->sole()->decision);
        $this->get(route('operator.links.index'))->assertSee('No open reports.');
        $this->visit('lunch')->assertStatus(302);
    }
}
