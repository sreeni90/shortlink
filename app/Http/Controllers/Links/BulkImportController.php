<?php

namespace App\Http\Controllers\Links;

use App\Actions\Links\ImportShortLinks;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\BulkImport;
use App\ShortLinks\BulkCsv;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk link creation from a CSV file. "Check the file" reports every row's
 * problems and creates nothing; "Create links" creates the rows that pass
 * and keeps a result file that can be downloaded for 30 days.
 */
class BulkImportController extends Controller
{
    public const RESULT_HEADER = ['line', 'destination', 'alias', 'short_url', 'result', 'message'];

    public function create(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('view', $workspace);

        return view('links.import', [
            'workspace' => $workspace,
            'importKey' => (string) Str::uuid(),
            'domains' => $workspace->linkDomains()->whereNotNull('verified_hostname')->whereNull('suspended_at')->orderBy('hostname')->pluck('hostname'),
            'recent' => $this->visible($current, $request)->latest('id')->limit(10)->get(),
            'checked' => null,
            'maxRows' => (int) config('shortlink.bulk.max_rows'),
            'timezone' => $workspace->timezone ?: 'UTC',
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, ImportShortLinks $import): Response
    {
        $workspace = $current->workspace;
        $this->authorize('view', $workspace);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('shortlink.bulk.max_kilobytes'), 'mimes:csv,txt'],
            'import_key' => ['required', 'uuid'],
            'mode' => ['required', 'in:check,create'],
        ], [
            'file.required' => 'Choose a CSV file to upload.',
            'file.max' => 'The file is larger than '.(int) config('shortlink.bulk.max_kilobytes').' KB. Split it into smaller files.',
            'file.mimes' => 'Upload a CSV file (.csv).',
        ]);

        $rows = BulkCsv::parse($request->file('file')->getRealPath(), (int) config('shortlink.bulk.max_rows'));
        $filename = (string) $request->file('file')->getClientOriginalName();

        if ($data['mode'] === 'check') {
            $results = $import->check($workspace, $rows);

            return response(view('links.import', [
                'workspace' => $workspace,
                'importKey' => $data['import_key'],
                'domains' => $workspace->linkDomains()->whereNotNull('verified_hostname')->whereNull('suspended_at')->orderBy('hostname')->pluck('hostname'),
                'recent' => $this->visible($current, $request)->latest('id')->limit(10)->get(),
                'checked' => [
                    'filename' => $filename,
                    'results' => $results,
                    'ready' => count(array_filter($results, fn ($r) => $r['result'] === 'ready')),
                ],
                'maxRows' => (int) config('shortlink.bulk.max_rows'),
                'timezone' => $workspace->timezone ?: 'UTC',
            ]));
        }

        $record = $import->handle($request->user(), $workspace, strtolower($data['import_key']), $filename, $rows);

        return redirect()->route('links.import.show', [$workspace->slug, $record->id])
            ->with('status', $record->created_count.' of '.$record->total_rows.' links created.')->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current, string $import): View
    {
        $record = $this->find($current, $request, $import);
        $results = collect($record->results);

        return view('links.import-result', [
            'workspace' => $current->workspace,
            'import' => $record,
            'failed' => $results->where('result', 'error')->values(),
            'created' => $results->where('result', 'created')->take(100)->values(),
        ]);
    }

    public function download(Request $request, CurrentWorkspace $current, string $import): StreamedResponse
    {
        $record = $this->find($current, $request, $import);
        $rows = collect($record->results)->map(fn ($r) => [$r['line'], $r['destination'], $r['alias'], $r['url'], $r['result'], $r['message']]);

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(self::RESULT_HEADER, $rows));
        }, 'link-import-'.$record->id.'-result.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function template(CurrentWorkspace $current): StreamedResponse
    {
        $this->authorize('view', $current->workspace);
        $later = now($current->workspace->timezone ?: 'UTC')->addMonth()->setTime(18, 0)->format(BulkCsv::EXPIRY_FORMAT);

        return response()->streamDownload(function () use ($later) {
            fpassthru(Csv::toStream(BulkCsv::COLUMNS, [
                ['https://example.com/spring-menu.pdf', 'spring-menu', $later, ''],
                ['https://example.com/contact', '', '', ''],
            ]));
        }, 'links-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** Members see their own uploads; managers and the owner see all of the workspace's. */
    private function visible(CurrentWorkspace $current, Request $request)
    {
        $query = $current->workspace->bulkImports();
        if (! $current->role?->atLeast(Role::Manager)) {
            $query->where('user_id', $request->user()->getKey());
        }

        return $query;
    }

    private function find(CurrentWorkspace $current, Request $request, string $id): BulkImport
    {
        $this->authorize('view', $current->workspace);
        abort_unless(ctype_digit($id), 404);

        return $this->visible($current, $request)->whereKey((int) $id)->firstOrFail();
    }
}
