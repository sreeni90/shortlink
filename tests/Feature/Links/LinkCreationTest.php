<?php

namespace Tests\Feature\Links;

use App\Enums\Role;
use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\Workspace;
use App\ShortLinks\Alias;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** A02-01: link creation, alias rules and the A02-T01 duplicate case. */
class LinkCreationTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    protected function tearDown(): void
    {
        Alias::$generator = null;
        parent::tearDown();
    }

    public function test_the_form_shows_the_exact_public_address_before_saving(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $response = $this->actingAs($member)->get(route('links.create', $workspace->slug))->assertOk();
        preg_match('/name="alias"[^>]*value="([a-z0-9]+)"/', $response->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null);
        $response->assertSee(ShortLink::publicUrlFor($m[1]));
    }

    public function test_a_member_creates_a_link_with_a_chosen_alias(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://cafe.example.com/menu.pdf?week=12',
            'alias' => 'Lunch',
        ])->assertStatus(303);

        $link = ShortLink::query()->sole();
        $this->assertSame('lunch', $link->alias);
        $this->assertSame($workspace->id, $link->workspace_id);
        $this->assertSame($member->id, $link->created_by);
        $this->assertSame(ShortLink::ENABLED, $link->status);
        $this->assertSame(1, $link->revision);
        $this->assertSame('http://localhost/r/lunch', $link->publicUrl());

        $change = LinkChange::query()->sole();
        $this->assertSame('created', $change->action);
        $this->assertSame('cafe.example.com', $change->destination_host);
    }

    public function test_an_empty_alias_gets_a_random_one(): void
    {
        $workspace = Workspace::factory()->create();

        $this->actingAs($workspace->owner)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com',
            'alias' => '',
        ])->assertStatus(303);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', ShortLink::query()->sole()->alias);
    }

    public function test_a02_t01_the_same_alias_twice_saves_one_row(): void
    {
        $workspace = Workspace::factory()->create();
        $other = Workspace::factory()->create();

        $this->actingAs($workspace->owner)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com/a', 'alias' => 'lunch',
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $this->actingAs($other->owner)->post(route('links.store', $other->slug), [
            'destination' => 'https://example.com/b', 'alias' => 'lunch',
        ])->assertSessionHasErrors('alias');

        $this->assertSame(1, ShortLink::query()->where('alias', 'lunch')->count());
        $this->assertSame('https://example.com/a', ShortLink::query()->sole()->destination);
    }

    public function test_a_claim_that_loses_the_race_at_the_unique_index_gets_a_validation_error(): void
    {
        $workspace = Workspace::factory()->create();

        // Another request wins the alias between our availability check and our insert.
        ShortLink::creating(function (ShortLink $link) {
            throw new UniqueConstraintViolationException('testing', 'insert into short_links', [], new \RuntimeException('Duplicate entry'));
        });

        $this->actingAs($workspace->owner)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://loser.example.com', 'alias' => 'lunch',
        ])->assertSessionHasErrors(['alias' => 'This alias is already taken. Aliases stay reserved even after a link is deleted.']);

        $this->assertSame(0, ShortLink::query()->count());
        $this->assertSame(0, LinkChange::query()->count());
    }

    public function test_generated_collisions_are_retried_a_bounded_number_of_times(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'taken01']);

        $sequence = ['taken01', 'taken01', 'fresh01'];
        Alias::$generator = function () use (&$sequence) {
            return array_shift($sequence);
        };
        $this->assertSame('fresh01', $this->makeLink($workspace)->alias);

        $calls = 0;
        Alias::$generator = function () use (&$calls) {
            $calls++;

            return 'taken01';
        };
        $this->actingAs($workspace->owner)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com', 'alias' => '',
        ])->assertSessionHasErrors('alias');
        $this->assertSame(Alias::GENERATE_ATTEMPTS, $calls);
    }

    public function test_deleted_aliases_stay_reserved(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'spring-sale']);
        $this->actingAs($workspace->owner)->delete(route('links.destroy', [$workspace->slug, $link->id]))->assertStatus(303);

        $this->assertSoftDeleted($link);
        $this->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com', 'alias' => 'spring-sale',
        ])->assertSessionHasErrors('alias');
        $this->visit('spring-sale')->assertNotFound();
    }

    public function test_a_repeated_submit_of_the_same_form_creates_one_link(): void
    {
        $workspace = Workspace::factory()->create();
        $key = (string) Str::uuid();
        $payload = ['destination' => 'https://example.com', 'alias' => 'once', 'creation_key' => $key];

        $first = $this->actingAs($workspace->owner)->post(route('links.store', $workspace->slug), $payload)->assertStatus(303);
        $second = $this->post(route('links.store', $workspace->slug), $payload)->assertStatus(303)->assertSessionHasNoErrors();

        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $this->assertSame(1, ShortLink::query()->count());
        $this->assertSame(1, LinkChange::query()->count());
    }

    public function test_invalid_aliases_are_refused(): void
    {
        $workspace = Workspace::factory()->create();
        $this->actingAs($workspace->owner);

        foreach (['abc', '-lunch', 'lunch-', 'lunch_menu', 'lunch menu', 'café-menu', str_repeat('a', 41)] as $alias) {
            $this->post(route('links.store', $workspace->slug), ['destination' => 'https://example.com', 'alias' => $alias])
                ->assertSessionHasErrors('alias');
        }
        $this->assertSame(0, ShortLink::query()->count());
    }

    public function test_unsafe_destinations_are_refused(): void
    {
        $workspace = Workspace::factory()->create();
        $this->actingAs($workspace->owner);

        $unsafe = [
            'javascript:alert(1)', 'ftp://example.com/file', 'data:text/html,hi', '//example.com', 'example.com',
            'https://user:pass@example.com', 'https://user@example.com', 'https://example.com@evil.example.org',
            'https://exa mple.com', 'https://example.com\\@evil.org', 'https://-bad-.example.com', 'https://localhost/',
            'https://127.1/', 'https://0x7f.0.0.1/', 'https://2130706433/', 'http://localhost/r/other', 'https://',
        ];
        foreach ($unsafe as $url) {
            $this->post(route('links.store', $workspace->slug), ['destination' => $url, 'alias' => ''])
                ->assertSessionHasErrors('destination', 'Accepted '.$url);
        }
        $this->assertSame(0, ShortLink::query()->count());

        foreach (['https://example.com/menu.pdf?x=1#top', 'http://192.0.2.10:8080/a', 'https://bücher.example/', 'https://[2001:db8::1]/'] as $url) {
            $this->post(route('links.store', $workspace->slug), ['destination' => $url, 'alias' => ''])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(4, ShortLink::query()->count());
    }

    public function test_expiry_is_entered_in_the_workspace_timezone_and_must_be_in_the_future(): void
    {
        $this->travelTo('2026-03-10 08:00:00');
        $workspace = Workspace::factory()->create(['timezone' => 'Asia/Kolkata']);
        $this->actingAs($workspace->owner);

        $this->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com', 'alias' => 'lunch', 'expires_at' => '2026-03-10T22:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10 16:30:00', ShortLink::query()->sole()->expires_at->utc()->toDateTimeString());

        $this->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com', 'alias' => 'past', 'expires_at' => '2026-03-10T13:00',
        ])->assertSessionHasErrors('expires_at');
    }

    public function test_hidden_fields_cannot_set_status_suspension_owner_or_revision(): void
    {
        $workspace = Workspace::factory()->create();
        $other = Workspace::factory()->create();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->post(route('links.store', $workspace->slug), [
            'destination' => 'https://example.com', 'alias' => 'sneaky',
            'status' => 'paused', 'suspended_at' => null, 'revision' => 99, 'created_by' => $workspace->owner_user_id,
            'workspace_id' => $other->id, 'password_hash' => 'x',
        ])->assertStatus(303);

        $link = ShortLink::query()->sole();
        $this->assertSame([$workspace->id, $member->id, 'enabled', 1, null], [$link->workspace_id, $link->created_by, $link->status, $link->revision, $link->password_hash]);
    }

    public function test_guests_cannot_create_links(): void
    {
        $workspace = Workspace::factory()->create();
        $this->post(route('links.store', $workspace->slug), ['destination' => 'https://example.com'])->assertRedirect(route('login'));
        $this->assertSame(0, ShortLink::query()->count());
    }

    public function test_unverified_accounts_cannot_create_links(): void
    {
        $workspace = Workspace::factory()->create();
        $user = $this->memberOf($workspace, Role::Member, ['email_verified_at' => null]);
        $this->actingAs($user)->post(route('links.store', $workspace->slug), ['destination' => 'https://example.com'])
            ->assertRedirect(route('verification.notice'));
        $this->assertSame(0, ShortLink::query()->count());
    }
}
