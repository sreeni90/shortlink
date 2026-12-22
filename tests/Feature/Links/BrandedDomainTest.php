<?php

namespace Tests\Feature\Links;

use App\Actions\Domains\AddLinkDomain;
use App\Actions\Domains\ModerateLinkDomain;
use App\Actions\Domains\RecheckLinkDomains;
use App\Actions\Domains\VerifyLinkDomain;
use App\Actions\Links\DeleteShortLink;
use App\Enums\Role;
use App\Models\LinkDomain;
use App\Models\User;
use App\Models\Workspace;
use App\ShortLinks\Dns\DnsResolver;
use App\ShortLinks\Dns\FakeDnsResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** Branded domains: DNS TXT ownership check, host rules and per-domain abuse handling. */
class BrandedDomainTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private FakeDnsResolver $dns;

    private Workspace $workspace;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns = new FakeDnsResolver;
        $this->app->instance(DnsResolver::class, $this->dns);
        $this->workspace = Workspace::factory()->create();
        $this->manager = $this->memberOf($this->workspace, Role::Manager);
    }

    private function publish(LinkDomain $domain): void
    {
        $this->dns->set($domain->recordName(), ['v=spf1 -all', $domain->recordValue()]);
    }

    private function verifiedDomain(string $host = 'go.example.com', ?Workspace $workspace = null): LinkDomain
    {
        $workspace ??= $this->workspace;
        $domain = app(AddLinkDomain::class)->handle($workspace->owner, $workspace, $host);
        $this->publish($domain);

        return app(VerifyLinkDomain::class)->handle($workspace->owner, $domain);
    }

    public function test_a_manager_adds_a_domain_and_sees_the_txt_record_to_publish(): void
    {
        $this->actingAs($this->manager)->post(route('domains.store', $this->workspace->slug), ['hostname' => ' https://Go.Example.com/ '])
            ->assertRedirect(route('domains.index', $this->workspace->slug));

        $domain = LinkDomain::query()->sole();
        $this->assertSame('go.example.com', $domain->hostname);
        $this->assertFalse($domain->isVerified());

        $this->actingAs($this->manager)->get(route('domains.index', $this->workspace->slug))->assertOk()
            ->assertSee('_shortlink-challenge.go.example.com')->assertSee('shortlink-verification='.$domain->verification_token)
            ->assertSee('Waiting for DNS');
    }

    public function test_members_cannot_manage_domains(): void
    {
        $member = $this->memberOf($this->workspace);

        $this->actingAs($member)->get(route('domains.index', $this->workspace->slug))->assertForbidden();
        $this->actingAs($member)->post(route('domains.store', $this->workspace->slug), ['hostname' => 'go.example.com'])->assertForbidden();
        $this->assertDatabaseCount('link_domains', 0);
    }

    public function test_bad_hostnames_are_refused(): void
    {
        foreach (['', '192.0.2.1', '[::1]', 'localhost', 'intranet', 'go.example.com/path', 'go.example.com:8080', 'user@go.example.com', 'bad_host.example.com', '-x.example.com'] as $value) {
            $this->actingAs($this->manager)->post(route('domains.store', $this->workspace->slug), ['hostname' => $value])
                ->assertSessionHasErrorsIn('addDomain', 'hostname');
        }
        $this->assertDatabaseCount('link_domains', 0);
    }

    public function test_verification_needs_the_exact_txt_record(): void
    {
        $domain = app(AddLinkDomain::class)->handle($this->manager, $this->workspace, 'go.example.com');
        $verify = route('domains.verify', [$this->workspace->slug, $domain->id]);

        $this->actingAs($this->manager)->post($verify)->assertSessionHasErrorsIn('domain'.$domain->id, 'verify');
        $this->dns->set($domain->recordName(), ['shortlink-verification=wrong']);
        $this->actingAs($this->manager)->post($verify)->assertSessionHasErrorsIn('domain'.$domain->id, 'verify');
        $this->dns->set($domain->recordName(), null);
        $this->actingAs($this->manager)->post($verify)->assertSessionHasErrorsIn('domain'.$domain->id, 'verify');
        $this->assertFalse($domain->fresh()->isVerified());

        $this->publish($domain);
        $this->actingAs($this->manager)->post($verify)->assertSessionHasNoErrors();
        $this->assertTrue($domain->fresh()->isVerified());
        $this->assertSame(['_shortlink-challenge.go.example.com'], array_values(array_unique($this->dns->asked)));
        $this->assertDatabaseHas('activity_logs', ['event' => 'domain.verified']);
    }

    public function test_only_one_workspace_can_hold_a_verified_host(): void
    {
        $other = Workspace::factory()->create();
        $mine = app(AddLinkDomain::class)->handle($this->manager, $this->workspace, 'go.example.com');
        $theirs = app(AddLinkDomain::class)->handle($other->owner, $other, 'go.example.com');
        $this->publish($mine);
        $this->dns->set($mine->recordName(), [$mine->recordValue(), $theirs->recordValue()]);

        app(VerifyLinkDomain::class)->handle($this->manager, $mine);

        try {
            app(VerifyLinkDomain::class)->handle($other->owner, $theirs);
            $this->fail('A second workspace verified a host that is already held.');
        } catch (ValidationException) {
            $this->assertFalse($theirs->fresh()->isVerified());
        }

        $third = Workspace::factory()->create();
        $this->expectException(ValidationException::class);
        app(AddLinkDomain::class)->handle($third->owner, $third, 'go.example.com');
    }

    public function test_the_database_refuses_a_second_verified_row_for_one_host(): void
    {
        $this->verifiedDomain();
        $other = Workspace::factory()->create();
        // Written straight to the table, as two verifications racing each other would.
        $theirs = $other->linkDomains()->create(['hostname' => 'go.example.com', 'verification_token' => str_repeat('a', 32)]);

        $this->expectException(UniqueConstraintViolationException::class);
        $theirs->forceFill(['verified_hostname' => 'go.example.com', 'verified_at' => now()])->save();
    }

    public function test_new_links_can_use_a_verified_domain_only(): void
    {
        $pending = app(AddLinkDomain::class)->handle($this->manager, $this->workspace, 'pending.example.com');
        $domain = $this->verifiedDomain();
        $foreign = $this->verifiedDomain('go.other.org', Workspace::factory()->create());

        $this->actingAs($this->manager)->get(route('links.create', $this->workspace->slug))->assertOk()
            ->assertSee('go.example.com')->assertDontSee('pending.example.com')->assertDontSee('go.other.org');

        $this->actingAs($this->manager)->post(route('links.store', $this->workspace->slug), [
            'destination' => 'https://example.com/menu.pdf', 'alias' => 'lunch', 'domain' => $domain->id,
        ])->assertRedirect();
        $link = $this->workspace->shortLinks()->sole();
        // The scheme follows APP_URL (http in tests, https in production).
        $this->assertSame('http://go.example.com/r/lunch', $link->publicUrl());

        foreach ([$pending->id, $foreign->id] as $id) {
            $this->actingAs($this->manager)->post(route('links.store', $this->workspace->slug), [
                'destination' => 'https://example.com/menu.pdf', 'domain' => $id,
            ])->assertSessionHasErrors('domain');
        }
        $this->assertSame(1, $this->workspace->shortLinks()->count());
    }

    public function test_a_branded_host_serves_only_its_own_links(): void
    {
        $domain = $this->verifiedDomain();
        $branded = $this->makeLink($this->workspace, null, ['alias' => 'lunch', 'domain' => $domain]);
        $plain = $this->makeLink($this->workspace, null, ['alias' => 'plain-link']);
        $foreign = $this->makeLink(Workspace::factory()->create(), null, ['alias' => 'foreign']);

        $this->get('http://go.example.com/r/lunch')->assertStatus(302)->assertRedirect($branded->destination)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('http://go.example.com/r/plain-link')->assertNotFound();
        $this->get('http://go.example.com/r/foreign')->assertNotFound();

        // The installation's own address keeps working for every link.
        $this->get('http://localhost/r/lunch')->assertStatus(302);
        $this->get('http://localhost/r/plain-link')->assertStatus(302);
        $this->assertNotNull($plain);
        $this->assertNotNull($foreign);
    }

    public function test_a_branded_host_offers_no_sign_in_dashboard_or_api(): void
    {
        $this->verifiedDomain();
        $this->actingAs($this->manager);

        foreach (['/', '/login', '/dashboard', '/w/'.$this->workspace->slug.'/links', '/operator', '/api/v1/links'] as $path) {
            $this->get('http://go.example.com'.$path)->assertNotFound();
        }
        $this->get('http://go.example.com/report')->assertOk();
    }

    public function test_a_claimed_but_unverified_host_serves_nothing(): void
    {
        app(AddLinkDomain::class)->handle($this->manager, $this->workspace, 'go.example.com');
        $this->makeLink($this->workspace, null, ['alias' => 'lunch']);

        $this->get('http://go.example.com/r/lunch')->assertNotFound();
        $this->get('http://localhost/r/lunch')->assertStatus(302);
    }

    public function test_password_prompts_work_on_the_branded_host(): void
    {
        $domain = $this->verifiedDomain();
        $this->makeLink($this->workspace, null, ['alias' => 'members', 'password' => 'club-pass', 'domain' => $domain]);

        $this->get('http://go.example.com/r/members')->assertOk()->assertSee('http://go.example.com/r/members/unlock', false);
        $this->post('http://go.example.com/r/members/unlock', ['password' => 'club-pass'])->assertRedirect('http://go.example.com/r/members');
        $this->get('http://go.example.com/r/members')->assertStatus(302);
    }

    public function test_a_branded_host_cannot_be_used_as_a_destination(): void
    {
        $this->verifiedDomain();

        $this->actingAs($this->manager)->post(route('links.store', $this->workspace->slug), [
            'destination' => 'https://go.example.com/r/lunch',
        ])->assertSessionHasErrors('destination');
    }

    public function test_an_operator_suspension_stops_every_link_on_the_domain(): void
    {
        $domain = $this->verifiedDomain();
        $link = $this->makeLink($this->workspace, null, ['alias' => 'lunch', 'domain' => $domain]);
        $operator = User::factory()->create(['is_operator' => true]);

        $this->actingAs($operator)->post(route('operator.domains.suspend', $domain->id), ['reason' => 'Phishing pages'])->assertRedirect();
        $this->assertTrue($domain->fresh()->isSuspended());

        $this->flushSession();
        $this->get('http://go.example.com/r/lunch')->assertStatus(410);
        $this->get('http://localhost/r/lunch')->assertStatus(410);

        // The owner cannot remove, re-verify or work around it.
        $this->actingAs($this->manager)->delete(route('domains.destroy', [$this->workspace->slug, $domain->id]))
            ->assertSessionHasErrorsIn('domain'.$domain->id, 'remove');
        $this->assertNotNull($domain->fresh());
        $this->actingAs($this->manager)->post(route('links.store', $this->workspace->slug), [
            'destination' => 'https://example.com/x', 'domain' => $domain->id,
        ])->assertSessionHasErrors('domain');
        $this->actingAs($this->manager)->get(route('links.index', [$this->workspace->slug, 'status' => 'suspended']))
            ->assertSee('Domain suspended by operator');

        $other = Workspace::factory()->create();
        app(ModerateLinkDomain::class)->restore($operator, $domain);
        $this->get('http://go.example.com/r/lunch')->assertStatus(302);
        $this->assertTrue($link->fresh()->domain->isActive());
        $this->assertNotNull($other);
    }

    public function test_members_cannot_reach_operator_domain_review(): void
    {
        $domain = $this->verifiedDomain();

        $this->actingAs($this->manager)->get(route('operator.domains.index'))->assertNotFound();
        $this->actingAs($this->manager)->post(route('operator.domains.suspend', $domain->id), ['reason' => 'nope'])->assertNotFound();
        $this->assertFalse($domain->fresh()->isSuspended());
    }

    public function test_a_domain_in_use_cannot_be_removed(): void
    {
        $domain = $this->verifiedDomain();
        $link = $this->makeLink($this->workspace, null, ['alias' => 'lunch', 'domain' => $domain]);
        $remove = route('domains.destroy', [$this->workspace->slug, $domain->id]);

        $this->actingAs($this->manager)->delete($remove)->assertSessionHasErrorsIn('domain'.$domain->id, 'remove');
        $this->assertNotNull($domain->fresh());

        app(DeleteShortLink::class)->handle($this->manager, $link);
        $this->actingAs($this->manager)->delete($remove)->assertSessionHasNoErrors();
        $this->assertNull($domain->fresh());
        $this->get('http://go.example.com/r/lunch')->assertNotFound();
    }

    public function test_the_daily_recheck_stops_a_domain_whose_record_is_gone(): void
    {
        $domain = $this->verifiedDomain();
        $this->makeLink($this->workspace, null, ['alias' => 'lunch', 'domain' => $domain]);
        $recheck = app(RecheckLinkDomains::class);

        $this->dns->set($domain->recordName(), null);
        $recheck->handle();
        $this->assertSame(0, $domain->fresh()->failed_checks);

        $this->dns->set($domain->recordName(), []);
        $recheck->handle();
        $recheck->handle();
        $this->assertTrue($domain->fresh()->isVerified());
        $this->assertSame(2, $domain->fresh()->failed_checks);

        $this->publish($domain);
        $recheck->handle();
        $this->assertSame(0, $domain->fresh()->failed_checks);

        $this->dns->set($domain->recordName(), []);
        $this->artisan('domains:recheck')->assertSuccessful();
        $this->artisan('domains:recheck')->assertSuccessful();
        $this->artisan('domains:recheck')->assertSuccessful();
        $this->assertFalse($domain->fresh()->isVerified());
        $this->assertDatabaseHas('activity_logs', ['event' => 'domain.lapsed']);
        $this->get('http://go.example.com/r/lunch')->assertNotFound();
    }

    public function test_another_workspaces_domain_is_not_reachable(): void
    {
        $other = Workspace::factory()->create();
        $theirs = $this->verifiedDomain('go.other.org', $other);

        $this->actingAs($this->manager)->post(route('domains.verify', [$this->workspace->slug, $theirs->id]))->assertNotFound();
        $this->actingAs($this->manager)->delete(route('domains.destroy', [$this->workspace->slug, $theirs->id]))->assertNotFound();
        $this->assertNotNull($theirs->fresh());
    }
}
