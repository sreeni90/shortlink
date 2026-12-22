<x-layouts.app title="Import links from CSV">
    <section class="card mb-6 max-w-3xl" aria-labelledby="format-heading">
        <h2 id="format-heading" class="mb-2 text-lg font-semibold">File format</h2>
        <p class="mb-2 text-sm">A UTF-8 CSV file with a header row, up to {{ $maxRows }} links and {{ (int) config('shortlink.bulk.max_kilobytes') }} KB. Columns:</p>
        <ul class="mb-3 grid gap-1 text-sm">
            <li><span class="font-mono">destination</span> · required, an http:// or https:// address</li>
            <li><span class="font-mono">alias</span> · optional; empty gets a random alias</li>
            <li><span class="font-mono">expires_at</span> · optional, YYYY-MM-DD HH:MM in {{ $timezone }} time</li>
            <li><span class="font-mono">domain</span> · optional{{ $domains->isNotEmpty() ? ', one of: '.$domains->implode(', ') : '; add a branded domain first' }}</li>
        </ul>
        <a class="btn-secondary" href="{{ route('links.import.template', $workspace->slug) }}">Download a template</a>
    </section>

    <form method="POST" action="{{ route('links.import.store', $workspace->slug) }}" enctype="multipart/form-data" class="card mb-6 max-w-3xl">
        @csrf
        <input type="hidden" name="import_key" value="{{ $importKey }}">
        @php($fileError = $errors->first('file'))
        <div class="mb-4">
            <label for="field-file" class="block text-sm font-medium">CSV file</label>
            <input id="field-file" name="file" type="file" accept=".csv,text/csv" required class="field-input"
                aria-describedby="field-file-help{{ $fileError ? ' field-file-error' : '' }}" @if ($fileError) aria-invalid="true" @endif>
            <p id="field-file-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Check the file first to see each row's problems. Nothing is created until you choose Create links.</p>
            @if ($fileError)
                <p id="field-file-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $fileError }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="btn-secondary" name="mode" value="check">Check the file</button>
            <button class="btn-primary" name="mode" value="create">Create links</button>
        </div>
    </form>

    @if ($checked)
        <section class="card mb-6" aria-labelledby="check-heading">
            <h2 id="check-heading" class="mb-2 text-lg font-semibold">Check of {{ $checked['filename'] }}</h2>
            <p class="mb-3 text-sm" role="status">{{ $checked['ready'] }} of {{ count($checked['results']) }} rows are ready. Nothing was created. Fix the file and check it again, or upload it with Create links to create the ready rows.</p>
            <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                @foreach (collect($checked['results'])->sortBy(fn ($r) => $r['result'] === 'ready' ? 1 : 0) as $row)
                    <li class="py-2">
                        <span class="font-semibold">Line {{ $row['line'] }}</span>
                        · <span class="{{ $row['result'] === 'ready' ? 'text-green-800 dark:text-green-300' : 'text-red-800 dark:text-red-300' }}">{{ $row['message'] }}</span>
                        <span class="block text-zinc-600 break-all dark:text-zinc-400">{{ $row['alias'] !== '' ? $row['alias'].' → ' : '' }}{{ \Illuminate\Support\Str::limit($row['destination'], 120) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card" aria-labelledby="recent-heading">
        <h2 id="recent-heading" class="mb-2 text-lg font-semibold">Recent imports</h2>
        @if ($recent->isEmpty())
            <p>No imports yet.</p>
        @else
            <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                @foreach ($recent as $item)
                    <li class="py-2">
                        <a class="link break-all" href="{{ route('links.import.show', [$workspace->slug, $item->id]) }}">{{ $item->filename }}</a>
                        · {{ $item->created_count }} created, {{ $item->failed_count }} refused · {{ $item->created_at->copy()->setTimezone($timezone)->format('j M Y, H:i') }}
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
