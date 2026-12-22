<?php

namespace Tests\Feature\Checks;

use App\Models\Workspace;
use App\Support\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Links\Concerns\MakesLinks;
use Tests\TestCase;

/** S-T09 for ShortLink: links, counts, reports and the audit trail survive a restore. */
class LinkBackupTest extends TestCase
{
    use MakesLinks, RefreshDatabase;

    private string $target = 'restore_target';

    protected function setUp(): void
    {
        parent::setUp();

        $default = config('database.default');
        if ($default === 'sqlite') {
            $file = $this->privateRoot.'/restore.sqlite';
            touch($file);
            config(['database.connections.'.$this->target => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        } else {
            $database = getenv('RESTORE_TEST_DB_DATABASE');
            if (! $database) {
                $this->markTestSkipped('Set RESTORE_TEST_DB_DATABASE to an empty database on the same server.');
            }
            config(['database.connections.'.$this->target => array_merge(config('database.connections.'.$default), ['database' => $database])]);
            Schema::connection($this->target)->dropAllTables();
        }
    }

    protected function tearDown(): void
    {
        if (config('database.default') !== 'sqlite' && getenv('RESTORE_TEST_DB_DATABASE')) {
            Schema::connection($this->target)->dropAllTables();
        }
        DB::purge($this->target);
        parent::tearDown();
    }

    public function test_links_and_their_counts_restore_into_a_separate_database(): void
    {
        $workspace = Workspace::factory()->create();
        $link = $this->makeLink($workspace, null, ['alias' => 'lunch', 'password' => 'menu-pass']);
        $this->post('/r/lunch/unlock', ['password' => 'menu-pass']);
        $this->visit('lunch', ['Referer' => 'https://news.example.org/a'])->assertStatus(302);
        $this->post(route('reports.store'), ['alias' => 'lunch', 'category' => 'spam', 'description' => 'Sent to me unasked.']);

        $zip = $this->privateRoot.'/backup.zip';
        $result = Backup::create($zip, 'backup-pass-123');
        foreach (['short_links', 'daily_visits', 'abuse_reports', 'link_changes'] as $table) {
            $this->assertArrayHasKey($table, $result['manifest']['tables']);
        }

        $restored = Backup::restore($zip, 'backup-pass-123', $this->target);
        $this->assertSame($result['manifest']['tables'], $restored['counts']);

        $db = DB::connection($this->target);
        $row = $db->table('short_links')->where('alias', 'lunch')->first();
        $this->assertSame($link->destination, $row->destination);
        $this->assertTrue(Hash::check('menu-pass', $row->password_hash));
        $this->assertSame(1, (int) $db->table('daily_visits')->sum('count'));
        $this->assertSame(1, $db->table('abuse_reports')->count());
        $this->assertTrue(Hash::check('password', $db->table('users')->where('id', $workspace->owner_user_id)->value('password')));
    }
}
