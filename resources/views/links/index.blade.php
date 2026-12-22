<x-layouts.app title="Links">
    <div class="mb-4 flex flex-wrap items-end gap-3">
        <form method="GET" action="{{ route('links.index', $workspace->slug) }}" class="flex flex-wrap items-end gap-3" role="search">
            <div>
                <label for="status" class="block text-sm font-medium">Status</label>
                <select id="status" name="status" class="field-input">
                    @foreach ($filters as $value => $label)
                        <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="q" class="block text-sm font-medium">Alias or destination</label>
                <input id="q" name="q" type="search" value="{{ $search }}" class="field-input">
            </div>
            <button class="btn-secondary">Filter</button>
        </form>
        <div class="flex flex-wrap gap-2 sm:ml-auto">
            <a href="{{ route('links.import', $workspace->slug) }}" class="btn-secondary">Import CSV</a>
            <a href="{{ route('links.create', $workspace->slug) }}" class="btn-primary">New link</a>
        </div>
    </div>

    <section class="card" aria-labelledby="library-heading">
        <h2 id="library-heading" class="sr-only">Link library</h2>
        @if ($links->isEmpty())
            <p>{{ $filter === 'all' && $search === '' ? 'No links yet. Create one to get a short address and a printable QR code.' : 'No links match this filter.' }}</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($links as $link)
                    <li class="py-4">
                        <div class="flex flex-wrap items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-mono text-sm break-all">
                                    <a class="link" href="{{ route('links.show', [$workspace->slug, $link->id]) }}">{{ $link->publicUrl() }}</a>
                                </p>
                                <p class="text-sm text-zinc-600 break-all dark:text-zinc-400">→ {{ \Illuminate\Support\Str::limit($link->destination, 120) }}</p>
                                <p class="mt-1 text-sm"><x-link-status :link="$link" />
                                    <span class="ml-2 text-zinc-600 dark:text-zinc-400">{{ number_format((int) $link->redirects) }} {{ \Illuminate\Support\Str::plural('redirect', (int) $link->redirects) }}</span>
                                    @if ($link->expires_at)
                                        <span class="ml-2 text-zinc-600 dark:text-zinc-400">{{ $link->isExpired() ? 'Expired' : 'Expires' }} {{ $link->expires_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }}</span>
                                    @endif
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="btn-secondary" data-copy="{{ $link->publicUrl() }}" aria-label="Copy {{ $link->publicUrl() }}">Copy</button>
                                <a class="btn-secondary" href="{{ route('links.qr', [$workspace->slug, $link->id, 'download' => 1]) }}" aria-label="Download QR code for {{ $link->alias }}">QR code</a>
                                @can('update', $link)
                                    <a class="btn-secondary" href="{{ route('links.edit', [$workspace->slug, $link->id]) }}" aria-label="Edit {{ $link->alias }}">Edit</a>
                                    <form method="POST" action="{{ route('links.status', [$workspace->slug, $link->id]) }}">
                                        @csrf
                                        @if ($link->isPaused())
                                            <input type="hidden" name="status" value="enabled">
                                            <button class="btn-secondary" @disabled($link->isSuspended()) aria-label="Resume {{ $link->alias }}">Resume</button>
                                        @else
                                            <input type="hidden" name="status" value="paused">
                                            <button class="btn-secondary" aria-label="Pause {{ $link->alias }}">Pause</button>
                                        @endif
                                    </form>
                                @endcan
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $links->links() }}</div>
        @endif
    </section>
</x-layouts.app>
