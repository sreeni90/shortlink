<?php

namespace Tests\Feature\Links;

use App\Actions\Domains\AddLinkDomain;
use App\Actions\Domains\VerifyLinkDomain;
use App\Enums\Role;
use App\Models\BulkImport;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;
use App\ShortLinks\Dns\DnsResolver;
use App\ShortLinks\Dns\FakeDnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** Bulk link creation from a CSV upload, with per-row errors and a downloadable result. */
class BulkImportTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private Workspace $workspace;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create(['timezone' => 'Asia/Kolkata']);
        $this->member = $this->memberOf($this->workspace);
    }

    private function upload(string $csv, string $mode = 'create', ?string $key = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->member)->post(route('links.import.store', $this->workspace->slug), [
            'file' => UploadedFile::fake()->createWithContent('links.csv', $csv),
            'import_key' => $key ?? (string) Str::uuid(),
            'mode' => $mode,
        ]);
    }

    private function sample(): string
    {
        $this->makeLink($this->workspace, null, ['alias' => 'already-here']);
        $future = now('Asia/Kolkata')->addWeek()->format('Y-m-d H:i');

        return "\xEF\xBB\xBFdestination,alias,expires_at\n"
            ."https://example.com/menu.pdf,Spring-Menu,{$future}\n"
            ."https://example.com/contact,,\n"
            ."\n"
            ."javascript:alert(1),bad-dest,\n"
            ."https://example.com/a,already-here,\n"
            ."https://example.com/b,spring-menu,\n"
            ."https://example.com/c,no,\n"
            ."https://example.com/d,late-one,2020-01-01 10:00\n"
            ."https://example.com/e,odd-date,31/12/2030\n"
            ."https://example.com/f,=cmd,\n";
    }

    public function test_the_import_screen_is_open_to_members(): void
    {
        $this->actingAs($this->member)->get(route('links.import', $this->workspace->slug))->assertOk()->assertSee('Check the file');
        $this->actingAs($this->member)->get(route('links.import.template', $this->workspace->slug))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->actingAs(User::factory()->create())->get(route('links.import', $this->workspace->slug))->assertNotFound();
    }

    public function test_checking_reports_each_row_and_creates_nothing(): void
    {
        $response = $this->upload($this->sample(), 'check')->assertOk();

        $this->assertSame(1, ShortLink::query()->count());
        $response->assertSee('2 of 9 rows are ready')
            ->assertSee('Line 5')->assertSee('This alias is already taken.')
            ->assertSee('The alias is used twice in this file (line 2).')
            ->assertSee('The expiry is in the past.')
            ->assertSee('Write expires_at as YYYY-MM-DD HH:MM in Asia/Kolkata time');
        $this->assertDatabaseCount('bulk_imports', 0);
    }

    public function test_creating_makes_the_valid_rows_and_reports_the_rest(): void
    {
        $response = $this->upload($this->sample());

        $import = BulkImport::query()->sole();
        $response->assertRedirect(route('links.import.show', [$this->workspace->slug, $import->id]));
        $this->assertSame([9, 2, 7], [$import->total_rows, $import->created_count, $import->failed_count]);

        $menu = ShortLink::query()->where('alias', 'spring-menu')->sole();
        $this->assertSame($this->member->id, (int) $menu->created_by);
        $this->assertSame(
            now('Asia/Kolkata')->addWeek()->format('Y-m-d H:i'),
            $menu->expires_at->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'),
        );
        $this->assertSame(3, ShortLink::query()->count());

        $results = collect($import->results)->keyBy('line');
        $this->assertSame('created', $results[2]['result']);
        $this->assertSame($menu->publicUrl(), $results[2]['url']);
        $this->assertSame('created', $results[3]['result']);
        $this->assertSame('error', $results[5]['result']);
        $this->assertSame('error', $results[7]['result']);
        $this->assertStringContainsString('already taken', $results[7]['message']);

        $this->actingAs($this->member)->get(route('links.import.show', [$this->workspace->slug, $import->id]))->assertOk()
            ->assertSee('2 of 9 links created')->assertSee($menu->publicUrl());
        $this->assertDatabaseHas('activity_logs', ['event' => 'links.imported']);
    }

    public function test_the_result_file_lists_every_row_and_is_spreadsheet_safe(): void
    {
        $this->upload($this->sample());
        $import = BulkImport::query()->sole();

        $csv = $this->actingAs($this->member)->get(route('links.import.download', [$this->workspace->slug, $import->id]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->streamedContent();

        $lines = array_filter(explode("\n", trim($csv)));
        $this->assertSame('line,destination,alias,short_url,result,message', $lines[0]);
        $this->assertCount(10, $lines);
        $this->assertStringContainsString("'=cmd", $csv);
        $this->assertStringNotContainsString(',=cmd', $csv);
    }

    public function test_sending_the_same_upload_twice_creates_nothing_new(): void
    {
        $key = (string) Str::uuid();
        $csv = "destination,alias\nhttps://example.com/x,\nhttps://example.com/y,\n";

        $this->upload($csv, 'create', $key);
        $this->upload($csv, 'create', $key)->assertRedirect(route('links.import.show', [$this->workspace->slug, BulkImport::query()->sole()->id]));

        $this->assertSame(2, ShortLink::query()->count());
        $this->assertDatabaseCount('bulk_imports', 1);
    }

    public function test_problems_with_the_whole_file_are_shown_on_the_file_field(): void
    {
        $this->upload("alias,destination,colour\nabcd,https://example.com,red\n")->assertSessionHasErrors(['file' => 'Unknown column “colour”. Use destination, alias, expires_at and domain.']);
        $this->upload("alias\nabcd\n")->assertSessionHasErrors('file');
        $this->upload("destination\n")->assertSessionHasErrors('file');
        $this->upload('')->assertSessionHasErrors('file');
        $this->upload("destination\nhttps://example.com/\xff\n")->assertSessionHasErrors('file');

        config(['shortlink.bulk.max_rows' => 2]);
        $this->upload("destination\nhttps://example.com/1\nhttps://example.com/2\nhttps://example.com/3\n")->assertSessionHasErrors('file');

        $this->assertSame(0, ShortLink::query()->count());
    }

    public function test_rows_with_more_cells_than_the_header_are_refused(): void
    {
        $this->upload("destination,alias\nhttps://example.com/x,abcd,extra\n");

        $this->assertSame(0, ShortLink::query()->count());
        $this->assertSame('The row has more cells than the header.', BulkImport::query()->sole()->results[0]['message']);
    }

    public function test_rows_can_use_a_verified_domain_of_the_workspace(): void
    {
        $dns = new FakeDnsResolver;
        $this->app->instance(DnsResolver::class, $dns);
        $domain = app(AddLinkDomain::class)->handle($this->workspace->owner, $this->workspace, 'go.example.com');
        $dns->set($domain->recordName(), [$domain->recordValue()]);
        app(VerifyLinkDomain::class)->handle($this->workspace->owner, $domain);

        $this->upload("destination,alias,domain\nhttps://example.com/x,branded-one,go.example.com\nhttps://example.com/y,branded-two,other.example.com\n");

        $this->assertSame((int) $domain->id, (int) ShortLink::query()->where('alias', 'branded-one')->sole()->link_domain_id);
        $this->assertFalse(ShortLink::query()->where('alias', 'branded-two')->exists());
    }

    public function test_members_see_only_their_own_imports_and_managers_see_all(): void
    {
        $this->upload("destination\nhttps://example.com/x\n");
        $import = BulkImport::query()->sole();
        $colleague = $this->memberOf($this->workspace);
        $manager = $this->memberOf($this->workspace, Role::Manager);

        $this->actingAs($colleague)->get(route('links.import.show', [$this->workspace->slug, $import->id]))->assertNotFound();
        $this->actingAs($colleague)->get(route('links.import.download', [$this->workspace->slug, $import->id]))->assertNotFound();
        $this->actingAs($manager)->get(route('links.import.download', [$this->workspace->slug, $import->id]))->assertOk();

        $other = Workspace::factory()->create();
        $this->actingAs($other->owner)->get(route('links.import.show', [$other->slug, $import->id]))->assertNotFound();
    }

    public function test_old_results_are_purged(): void
    {
        $this->upload("destination\nhttps://example.com/x\n");
        BulkImport::query()->update(['created_at' => now()->subDays(31)]);

        $this->artisan('imports:purge')->assertSuccessful();
        $this->assertDatabaseCount('bulk_imports', 0);
        $this->assertSame(1, ShortLink::query()->count());
    }
}
