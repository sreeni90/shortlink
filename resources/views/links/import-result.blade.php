<x-layouts.app title="Import result">
    <section class="card mb-6" aria-labelledby="summary-heading">
        <h2 id="summary-heading" class="mb-2 text-lg font-semibold break-all">{{ $import->filename }}</h2>
        <p class="mb-3">{{ $import->created_count }} of {{ $import->total_rows }} links created. {{ $import->failed_count }} {{ \Illuminate\Support\Str::plural('row', $import->failed_count) }} refused.</p>
        <div class="flex flex-wrap gap-2">
            <a class="btn-primary" href="{{ route('links.import.download', [$workspace->slug, $import->id]) }}">Download the result (CSV)</a>
            <a class="btn-secondary" href="{{ route('links.index', $workspace->slug) }}">Go to links</a>
            <a class="btn-secondary" href="{{ route('links.import', $workspace->slug) }}">Import another file</a>
        </div>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">The result file lists every row with its short address or the reason it was refused. It is kept for {{ \App\Models\BulkImport::KEEP_DAYS }} days.</p>
    </section>

    @if ($failed->isNotEmpty())
        <section class="card mb-6" aria-labelledby="failed-heading">
            <h2 id="failed-heading" class="mb-2 text-lg font-semibold">Refused rows</h2>
            <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                @foreach ($failed as $row)
                    <li class="py-2">
                        <span class="font-semibold">Line {{ $row['line'] }}</span> · <span class="text-red-800 dark:text-red-300">{{ $row['message'] }}</span>
                        <span class="block text-zinc-600 break-all dark:text-zinc-400">{{ $row['alias'] !== '' ? $row['alias'].' → ' : '' }}{{ \Illuminate\Support\Str::limit($row['destination'], 120) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($created->isNotEmpty())
        <section class="card" aria-labelledby="created-heading">
            <h2 id="created-heading" class="mb-2 text-lg font-semibold">Created links{{ $import->created_count > $created->count() ? ' (first '.$created->count().')' : '' }}</h2>
            <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                @foreach ($created as $row)
                    <li class="py-2">
                        <span class="font-semibold">Line {{ $row['line'] }}</span> · <span class="font-mono break-all">{{ $row['url'] }}</span>
                        <span class="block text-zinc-600 break-all dark:text-zinc-400">→ {{ \Illuminate\Support\Str::limit($row['destination'], 120) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
