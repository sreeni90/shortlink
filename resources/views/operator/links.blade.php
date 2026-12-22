<x-layouts.app title="Abuse review">
    <form method="GET" action="{{ route('operator.links.index') }}" class="card mb-6 flex flex-wrap items-end gap-3" role="search">
        <div class="min-w-0 flex-1">
            <label for="alias" class="block text-sm font-medium">Find a link by alias</label>
            <input id="alias" name="alias" value="{{ $alias }}" class="field-input" autocapitalize="none" spellcheck="false">
        </div>
        <button class="btn-secondary">Find</button>
    </form>

    @if ($searched)
        <section class="card mb-6" aria-labelledby="found-heading">
            <h2 id="found-heading" class="mb-2 text-lg font-semibold">Search result</h2>
            @if ($found)
                @include('operator.partials.link', ['link' => $found])
            @else
                <p>No link uses that alias.</p>
            @endif
        </section>
    @endif

    <section class="card mb-6" aria-labelledby="reports-heading">
        <h2 id="reports-heading" class="mb-4 text-lg font-semibold">Open reports</h2>
        @if ($reports->isEmpty())
            <p>No open reports.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($reports as $report)
                    <li class="py-4">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $report->created_at->toDayDateTimeString() }} UTC · {{ $report->categoryLabel() }}</p>
                        <p class="mb-2 whitespace-pre-line break-words">{{ $report->description }}</p>
                        @include('operator.partials.link', ['link' => $report->shortLink])
                        <form method="POST" action="{{ route('operator.reports.dismiss', $report->id) }}" class="mt-2">
                            @csrf
                            <button class="btn-secondary">Dismiss report</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $reports->links() }}</div>
        @endif
    </section>

    <section class="card" aria-labelledby="suspended-heading">
        <h2 id="suspended-heading" class="mb-4 text-lg font-semibold">Suspended links</h2>
        @if ($suspended->isEmpty())
            <p>No suspended links.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($suspended as $link)
                    <li class="py-4">@include('operator.partials.link', ['link' => $link])</li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
