<x-layouts.app title="Domains review">
    <form method="GET" action="{{ route('operator.domains.index') }}" class="card mb-6 flex flex-wrap items-end gap-3" role="search">
        <div class="min-w-0 flex-1">
            <label for="q" class="block text-sm font-medium">Find a domain</label>
            <input id="q" name="q" value="{{ $search }}" class="field-input" autocapitalize="none" spellcheck="false">
        </div>
        <button class="btn-secondary">Find</button>
    </form>

    <section class="card" aria-labelledby="domains-heading">
        <h2 id="domains-heading" class="mb-2 text-lg font-semibold">Branded domains</h2>
        <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">Suspending a domain stops every link on it at once, on the domain and on this site's own address. Its workspace cannot remove or re-verify it until you restore it.</p>
        @if ($domains->isEmpty())
            <p>{{ $search === '' ? 'No workspace has added a domain yet.' : 'No domain matches.' }}</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($domains as $domain)
                    @php($fieldId = 'domain-reason-'.$domain->id)
                    <li class="py-4">
                        <p class="font-mono font-semibold break-all">{{ $domain->hostname }}</p>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">Workspace: {{ $domain->workspace?->name }} · {{ $domain->statusLabel() }} · {{ $domain->short_links_count }} {{ \Illuminate\Support\Str::plural('link', $domain->short_links_count) }}</p>
                        @if ($domain->isSuspended())
                            <p class="mt-1 text-sm text-red-800 dark:text-red-300">Suspended {{ $domain->suspended_at->toDayDateTimeString() }} UTC: {{ $domain->suspension_reason }}</p>
                            <form method="POST" action="{{ route('operator.domains.restore', $domain->id) }}" class="mt-2">
                                @csrf
                                <button class="btn-secondary" aria-label="Restore {{ $domain->hostname }}">Restore domain</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('operator.domains.suspend', $domain->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-0 flex-1">
                                    <label for="{{ $fieldId }}" class="block text-sm font-medium">Reason for suspension</label>
                                    <input id="{{ $fieldId }}" name="reason" required minlength="3" maxlength="500" class="field-input">
                                </div>
                                <button class="btn-danger" aria-label="Suspend {{ $domain->hostname }}">Suspend domain</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $domains->links() }}</div>
        @endif
    </section>
</x-layouts.app>
