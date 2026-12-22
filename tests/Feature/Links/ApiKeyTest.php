<?php

namespace Tests\Feature\Links;

use App\Actions\ApiKeys\CreateApiKey;
use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\Membership;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** API keys: hashed at rest, shown once, revocable, scoped, and a small rate-limited links API. */
class ApiKeyTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->manager = $this->memberOf($this->workspace, Role::Manager);
    }

    private function key(array $scopes = ['links:read', 'links:write'], ?User $user = null, ?Workspace $workspace = null): array
    {
        return app(CreateApiKey::class)->handle($user ?? $this->manager, $workspace ?? $this->workspace, 'Test key', $scopes);
    }

    private function api(string $plain): static
    {
        $this->flushHeaders();

        return $this->withHeaders(['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json']);
    }

    public function test_a_manager_creates_a_key_that_is_shown_once_and_stored_hashed(): void
    {
        $response = $this->actingAs($this->manager)->post(route('api-keys.store', $this->workspace->slug), [
            'name' => 'Newsletter tool', 'scopes' => ['links:read'],
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        preg_match('/(slk_[A-Za-z0-9]{40})/', $response->getContent(), $m);
        $plain = $m[1] ?? null;
        $this->assertNotNull($plain);

        $key = ApiKey::query()->sole();
        $this->assertSame(hash('sha256', $plain), $key->token_hash);
        $this->assertSame(['links:read'], $key->scopes);
        $this->assertSame(substr($plain, 4, 8), $key->prefix);
        foreach (DB::table('api_keys')->first() as $value) {
            $this->assertNotSame($plain, $value);
        }
        $this->assertDatabaseHas('activity_logs', ['event' => 'api_key.created']);

        $this->actingAs($this->manager)->get(route('api-keys.index', $this->workspace->slug))
            ->assertOk()->assertSee('slk_'.$key->prefix.'…', false)->assertDontSee($plain);
    }

    public function test_members_cannot_see_or_create_keys(): void
    {
        $member = $this->memberOf($this->workspace);

        $this->actingAs($member)->get(route('api-keys.index', $this->workspace->slug))->assertForbidden();
        $this->actingAs($member)->post(route('api-keys.store', $this->workspace->slug), ['name' => 'x', 'scopes' => ['links:write']])->assertForbidden();
        $this->assertDatabaseCount('api_keys', 0);
    }

    public function test_a_key_needs_a_name_and_a_known_scope(): void
    {
        $this->actingAs($this->manager)->post(route('api-keys.store', $this->workspace->slug), ['name' => '', 'scopes' => ['admin']])
            ->assertSessionHasErrorsIn('createKey', ['name', 'scopes.0']);
        $this->actingAs($this->manager)->post(route('api-keys.store', $this->workspace->slug), ['name' => 'x'])
            ->assertSessionHasErrorsIn('createKey', ['scopes']);
        $this->assertDatabaseCount('api_keys', 0);
    }

    public function test_requests_without_a_valid_key_are_refused(): void
    {
        $this->getJson('/api/v1/links')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $this->api('slk_'.Str::random(40))->getJson('/api/v1/links')->assertUnauthorized();
        $this->api('not-a-key')->getJson('/api/v1/links')->assertUnauthorized();
    }

    public function test_a_revoked_key_stops_working_at_once(): void
    {
        [$key, $plain] = $this->key();
        $this->api($plain)->getJson('/api/v1/links')->assertOk();

        $this->actingAs($this->manager)->delete(route('api-keys.destroy', [$this->workspace->slug, $key->id]))->assertRedirect();
        $this->assertNotNull($key->fresh()->revoked_at);

        $this->api($plain)->getJson('/api/v1/links')->assertUnauthorized();
    }

    public function test_scopes_are_enforced(): void
    {
        [, $read] = $this->key(['links:read']);
        [, $write] = $this->key(['links:write']);
        $link = $this->makeLink($this->workspace);

        $this->api($read)->postJson('/api/v1/links', ['destination' => 'https://example.com/a'])->assertForbidden();
        $this->api($read)->deleteJson('/api/v1/links/'.$link->id)->assertForbidden();
        $this->api($write)->getJson('/api/v1/links')->assertForbidden();
        $this->assertNotSoftDeleted($link);
    }

    public function test_a_key_stops_working_when_its_creator_is_no_longer_a_manager(): void
    {
        [, $plain] = $this->key();
        $this->api($plain)->getJson('/api/v1/links')->assertOk();

        Membership::query()->where('user_id', $this->manager->id)->update(['role' => Role::Member->value]);
        $this->api($plain)->getJson('/api/v1/links')->assertForbidden();

        Membership::query()->where('user_id', $this->manager->id)->update(['role' => Role::Manager->value, 'revoked_at' => now()]);
        $this->api($plain)->getJson('/api/v1/links')->assertForbidden();
    }

    public function test_the_list_shows_only_the_keys_workspace(): void
    {
        $mine = $this->makeLink($this->workspace, null, ['alias' => 'mine-link']);
        $other = Workspace::factory()->create();
        $theirs = $this->makeLink($other, null, ['alias' => 'their-link']);
        [, $plain] = $this->key(['links:read']);

        $response = $this->api($plain)->getJson('/api/v1/links')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['mine-link'], array_column($response->json('data'), 'alias'));
        $response->assertJsonPath('data.0.url', $mine->publicUrl())->assertJsonPath('meta.total', 1);
        $this->assertArrayNotHasKey('password_hash', $response->json('data.0'));

        $this->api($plain)->getJson('/api/v1/links/'.$theirs->id)->assertNotFound();
        $this->api($plain)->getJson('/api/v1/links/'.$mine->id)->assertOk()->assertJsonPath('data.alias', 'mine-link');
    }

    public function test_the_list_can_be_filtered_by_status(): void
    {
        $this->makeLink($this->workspace, null, ['alias' => 'running']);
        $paused = $this->makeLink($this->workspace, null, ['alias' => 'stopped']);
        $paused->forceFill(['status' => ShortLink::PAUSED])->save();
        [, $plain] = $this->key(['links:read']);

        $response = $this->api($plain)->getJson('/api/v1/links?status=paused')->assertOk();
        $this->assertSame(['stopped'], array_column($response->json('data'), 'alias'));
        $this->api($plain)->getJson('/api/v1/links?status=nonsense')->assertUnprocessable();
    }

    public function test_creating_a_link_uses_the_same_rules_as_the_form(): void
    {
        [, $plain] = $this->key(['links:write']);

        $response = $this->api($plain)->postJson('/api/v1/links', [
            'destination' => 'https://example.com/menu.pdf', 'alias' => 'Lunch-Menu', 'expires_at' => now()->addDay()->toIso8601String(), 'password' => 'secret-pass',
        ])->assertCreated()->assertJsonPath('data.alias', 'lunch-menu')->assertJsonPath('data.password_protected', true);

        $link = ShortLink::query()->where('alias', 'lunch-menu')->sole();
        $this->assertSame($this->manager->id, (int) $link->created_by);
        $this->assertSame($link->id, $response->json('data.id'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'link.created', 'actor_id' => $this->manager->id]);

        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'https://example.com/x', 'alias' => 'lunch-menu'])
            ->assertUnprocessable()->assertJsonValidationErrors('alias');
        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'javascript:alert(1)'])
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'http://localhost/r/lunch-menu'])
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'https://example.com/x', 'expires_at' => now()->subMinute()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'https://example.com/x', 'domain' => 'go.example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('domain');

        $this->assertSame(1, ShortLink::query()->count());
    }

    public function test_an_idempotency_key_returns_the_first_link(): void
    {
        [, $plain] = $this->key(['links:write']);
        $id = (string) Str::uuid();

        $first = $this->api($plain)->withHeader('Idempotency-Key', $id)->postJson('/api/v1/links', ['destination' => 'https://example.com/a'])->assertCreated();
        $second = $this->api($plain)->withHeader('Idempotency-Key', $id)->postJson('/api/v1/links', ['destination' => 'https://example.com/a'])->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, ShortLink::query()->count());

        $this->api($plain)->withHeader('Idempotency-Key', 'not-a-uuid')->postJson('/api/v1/links', ['destination' => 'https://example.com/a'])
            ->assertUnprocessable();
    }

    public function test_deleting_a_link_keeps_its_alias_reserved(): void
    {
        [, $plain] = $this->key(['links:write']);
        $link = $this->makeLink($this->workspace, null, ['alias' => 'gone-soon']);
        $other = $this->makeLink(Workspace::factory()->create(), null, ['alias' => 'not-yours']);

        $this->api($plain)->deleteJson('/api/v1/links/'.$other->id)->assertNotFound();
        $this->assertNotSoftDeleted($other);

        $this->api($plain)->deleteJson('/api/v1/links/'.$link->id)->assertNoContent();
        $this->assertSoftDeleted($link);
        $this->visit('gone-soon')->assertNotFound();

        $this->api($plain)->postJson('/api/v1/links', ['destination' => 'https://example.com/b', 'alias' => 'gone-soon'])
            ->assertUnprocessable()->assertJsonValidationErrors('alias');
    }

    public function test_requests_are_rate_limited_per_key(): void
    {
        config(['shortlink.api.per_minute' => 3]);
        [, $plain] = $this->key(['links:read']);
        [, $second] = $this->key(['links:read']);

        for ($i = 0; $i < 3; $i++) {
            $this->api($plain)->getJson('/api/v1/links')->assertOk();
        }
        $this->api($plain)->getJson('/api/v1/links')->assertTooManyRequests();
        $this->api($second)->getJson('/api/v1/links')->assertOk();
    }

    public function test_failed_attempts_are_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->api('slk_'.Str::random(40))->getJson('/api/v1/links')->assertUnauthorized();
        }
        [, $plain] = $this->key(['links:read']);
        $this->api($plain)->getJson('/api/v1/links')->assertTooManyRequests();
    }

    public function test_last_use_is_recorded(): void
    {
        [$key, $plain] = $this->key(['links:read']);
        $this->assertNull($key->last_used_at);

        $this->api($plain)->getJson('/api/v1/links')->assertOk();
        $this->assertNotNull($key->fresh()->last_used_at);
    }

    public function test_a_manager_cannot_revoke_another_workspaces_key(): void
    {
        $other = Workspace::factory()->create();
        [$theirs] = $this->key(['links:read'], $other->owner, $other);

        $this->actingAs($this->manager)->delete(route('api-keys.destroy', [$this->workspace->slug, $theirs->id]))->assertNotFound();
        $this->assertNull($theirs->fresh()->revoked_at);
    }
}
