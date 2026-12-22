<?php

namespace Tests\Feature\Checks;

use App\Actions\Links\CreateShortLink;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A02-01 on a real MySQL-family server: two processes claim the same alias at
 * the same moment. Exactly one row is saved; the other claim gets a
 * validation error. Runs in its own database because the two processes need
 * committed fixtures.
 */
class ConcurrentAliasClaimTest extends TestCase
{
    private string $connection = 'race';

    protected function setUp(): void
    {
        parent::setUp();

        $default = config('database.default');
        $database = getenv('RACE_TEST_DB_DATABASE');
        if ($default === 'sqlite' || ! $database) {
            $this->markTestSkipped('Set RACE_TEST_DB_DATABASE to a database on the same MySQL or MariaDB server.');
        }
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('The pcntl extension is needed to run two processes.');
        }

        config(['database.connections.'.$this->connection => array_merge(config('database.connections.'.$default), ['database' => $database])]);
        config(['database.default' => $this->connection]);
        Artisan::call('migrate:fresh', ['--database' => $this->connection, '--force' => true]);
    }

    protected function tearDown(): void
    {
        if (config('database.default') === $this->connection) {
            DB::connection($this->connection)->getSchemaBuilder()->dropAllTables();
            DB::purge($this->connection);
        }
        parent::tearDown();
    }

    public function test_two_processes_claiming_one_alias_save_one_row(): void
    {
        $workspace = Workspace::factory()->create();
        $other = Workspace::factory()->create();
        $results = sys_get_temp_dir().'/race-'.getmypid();
        @mkdir($results);
        $start = microtime(true) + 1.0;

        // Children must not share the parent's database socket.
        foreach (array_keys(DB::getConnections()) as $name) {
            DB::disconnect($name);
        }

        $pids = [];
        foreach ([[$workspace->id, 'https://first.example.com'], [$other->id, 'https://second.example.com']] as $i => [$workspaceId, $destination]) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::purge($this->connection);
                $ws = Workspace::query()->findOrFail($workspaceId);
                while (microtime(true) < $start) {
                    usleep(200);
                }
                try {
                    app(CreateShortLink::class)->handle(User::query()->findOrFail($ws->owner_user_id), $ws, ['destination' => $destination, 'alias' => 'grand-opening']);
                    $outcome = 'saved';
                } catch (ValidationException $e) {
                    $outcome = 'refused:'.implode(' ', $e->errors()['alias'] ?? []);
                } catch (\Throwable $e) {
                    $outcome = 'error:'.$e::class.' '.$e->getMessage();
                }
                file_put_contents($results.'/'.$i, $outcome);
                // Leave without running the parent's shutdown handlers.
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $outcomes = [file_get_contents($results.'/0'), file_get_contents($results.'/1')];
        array_map('unlink', glob($results.'/*'));
        rmdir($results);
        sort($outcomes);

        // Sorted: "refused:…" comes before "saved".
        $this->assertSame('saved', $outcomes[1], implode(' | ', $outcomes));
        $this->assertStringStartsWith('refused:This alias is already taken', $outcomes[0], implode(' | ', $outcomes));
        $this->assertSame(1, ShortLink::query()->where('alias', 'grand-opening')->count());
    }
}
