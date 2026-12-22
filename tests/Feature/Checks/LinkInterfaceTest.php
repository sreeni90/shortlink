<?php

namespace Tests\Feature\Checks;

use App\Actions\Links\ModerateShortLink;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** S-T08 (markup part) for the ShortLink screens, with long labels. */
class LinkInterfaceTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private function assertAccessibleMarkup(string $html, string $page): void
    {
        $this->assertStringContainsString('href="#main"', $html, "$page has a skip link");
        $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $html, "$page sets the viewport");

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $control) {
            $id = $control->getAttribute('id');
            $labelled = $id !== '' && $xpath->query("//label[@for='$id']")->length > 0;
            $this->assertTrue($labelled || $control->hasAttribute('aria-label'), "$page: control {$control->getAttribute('name')} has a label");
        }
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        $this->assertSame(array_unique($ids), $ids, "$page: ids are unique");
        foreach ($xpath->query('//button') as $button) {
            $this->assertNotSame('', trim($button->textContent), "$page: buttons have visible text");
        }
    }

    public function test_link_screens_are_labelled_with_long_values(): void
    {
        $workspace = Workspace::factory()->create(['name' => trim(str_repeat('Extraordinarily long workspace name ', 4))]);
        $owner = $workspace->owner;
        $owner->forceFill(['is_operator' => true])->save();
        $long = $this->makeLink($workspace, null, ['alias' => str_repeat('a', 40), 'destination' => 'https://example.com/'.str_repeat('very-long-path/', 40).'?q='.str_repeat('x', 200), 'password' => 'secret-pass']);
        $suspended = $this->makeLink($workspace, null, ['alias' => 'suspended-one']);
        app(ModerateShortLink::class)->suspend($owner, $suspended, str_repeat('Long reason ', 30));
        $this->post(route('reports.store'), ['alias' => $long->alias, 'category' => 'other', 'description' => str_repeat('Long report ', 100)]);

        $pages = [
            route('links.index', $workspace->slug),
            route('links.create', $workspace->slug),
            route('links.show', [$workspace->slug, $long->id]),
            route('links.edit', [$workspace->slug, $long->id]),
            route('links.show', [$workspace->slug, $suspended->id]),
            route('operator.links.index', ['alias' => $suspended->alias]),
        ];

        foreach ($pages as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            $this->assertAccessibleMarkup($html, $url);
            $this->assertStringContainsString('break-all', $html, "$url wraps long addresses");
            $this->assertStringContainsString('aria-current="page"', $html, "$url marks the current page");
        }
    }

    public function test_public_link_pages_are_labelled(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeLink($workspace, null, ['alias' => 'vip-room', 'password' => 'secret-pass']);
        $this->makeLink($workspace, null, ['alias' => 'closing', 'expires_at' => now()->addMinute()]);
        $this->travel(2)->minutes();

        foreach (['/r/vip-room' => 200, '/r/closing' => 410, '/report' => 200, '/report/thanks' => 200] as $url => $status) {
            $this->assertAccessibleMarkup($this->get($url)->assertStatus($status)->getContent(), $url);
        }
    }

    public function test_a_report_error_is_shown_beside_the_details_box(): void
    {
        $html = $this->from('/report')->followingRedirects()
            ->post(route('reports.store'), ['alias' => 'no-such-link', 'category' => 'other', 'description' => 'short'])
            ->getContent();

        $this->assertStringContainsString('aria-describedby="description-error"', $html);
        $this->assertMatchesRegularExpression('/<p id="description-error"[^>]*>[^<]*10 characters/', $html);
    }
}
