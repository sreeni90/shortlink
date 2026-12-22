<x-layouts.app :title="'/r/'.$link->alias">
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="link-heading">
            <h2 id="link-heading" class="mb-2 text-lg font-semibold">Link</h2>
            <p class="font-mono break-all">{{ $link->publicUrl() }}</p>
            <p class="mt-1 text-sm text-zinc-600 break-all dark:text-zinc-400">Opens {{ $link->destination }}</p>
            <p class="mt-2 text-sm"><x-link-status :link="$link" /></p>
            @if ($link->expires_at)
                <p class="mt-2 text-sm">{{ $link->isExpired() ? 'Expired' : 'Expires' }} {{ $link->expires_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }} ({{ $workspace->timezone ?: 'UTC' }})</p>
            @endif
            @if ($link->isDomainSuspended())
                <p class="mt-2 text-sm text-red-800 dark:text-red-300">The site operator suspended the domain {{ $link->domain->hostname }}, so this link is stopped too.</p>
            @endif
            @if ($link->isSuspended())
                <p class="mt-2 text-sm text-red-800 dark:text-red-300">Suspended by the site operator{{ $link->suspension_reason ? ': '.$link->suspension_reason : '' }}.</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="btn-secondary" data-copy="{{ $link->publicUrl() }}">Copy address</button>
                @can('update', $link)
                    <a class="btn-secondary" href="{{ route('links.edit', [$workspace->slug, $link->id]) }}">Edit</a>
                    <form method="POST" action="{{ route('links.status', [$workspace->slug, $link->id]) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $link->isPaused() ? 'enabled' : 'paused' }}">
                        <button class="btn-secondary" @disabled($link->isPaused() && $link->isSuspended())>{{ $link->isPaused() ? 'Resume' : 'Pause campaign' }}</button>
                    </form>
                @endcan
            </div>
        </section>

        <section class="card" aria-labelledby="qr-heading">
            <h2 id="qr-heading" class="mb-2 text-lg font-semibold">QR code</h2>
            <img src="{{ route('links.qr', [$workspace->slug, $link->id]) }}" alt="QR code for {{ $link->publicUrl() }}" width="200" height="200" class="mx-auto bg-white">
            <div class="mt-3 flex flex-wrap gap-2">
                <a class="btn-secondary" href="{{ route('links.qr', [$workspace->slug, $link->id, 'download' => 1]) }}">SVG</a>
                @if (\App\ShortLinks\QrCode::canRenderPng())
                    <a class="btn-secondary" href="{{ route('links.qr', [$workspace->slug, $link->id, 'format' => 'png', 'download' => 1]) }}">PNG</a>
                @endif
            </div>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">The code holds the short address, not the destination.</p>
        </section>
    </div>

    <section class="card mt-6" aria-labelledby="results-heading">
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <h2 id="results-heading" class="text-lg font-semibold">Results</h2>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ number_format($total) }} successful {{ \Illuminate\Support\Str::plural('redirect', $total) }} in total. Password prompts, refused attempts and link previews are not counted.</p>
            @can('export', $link)
                <a class="btn-secondary sm:ml-auto" href="{{ route('links.export', [$workspace->slug, $link->id]) }}">Export CSV</a>
            @endcan
        </div>
        @if ($total === 0)
            <p>No redirects yet. Share the address or print the QR code to get the first one.</p>
        @else
            <div class="grid gap-6 md:grid-cols-2">
                <table class="w-full text-sm">
                    <caption class="mb-2 text-left font-semibold">By day (UTC), last 30 days</caption>
                    <thead><tr class="text-left"><th scope="col" class="py-1">Day</th><th scope="col" class="py-1 text-right">Redirects</th></tr></thead>
                    <tbody>
                        @foreach ($daily as $row)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><td class="py-1">{{ \Illuminate\Support\Carbon::parse($row->day_utc)->toDateString() }}</td><td class="py-1 text-right">{{ number_format((int) $row->total) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <table class="w-full text-sm">
                    <caption class="mb-2 text-left font-semibold">By referring site</caption>
                    <thead><tr class="text-left"><th scope="col" class="py-1">Site</th><th scope="col" class="py-1 text-right">Redirects</th></tr></thead>
                    <tbody>
                        @foreach ($referrers as $row)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><td class="py-1 break-all">{{ $row->referrer_host === '' ? 'Direct or QR scan' : $row->referrer_host }}</td><td class="py-1 text-right">{{ number_format((int) $row->total) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="card mt-6" aria-labelledby="history-heading">
        <h2 id="history-heading" class="mb-2 text-lg font-semibold">History</h2>
        <ul class="text-sm">
            @foreach ($changes as $change)
                <li class="border-t border-zinc-200 py-1 first:border-0 dark:border-zinc-700">
                    {{ $change->at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }} · {{ str_replace('_', ' ', ucfirst($change->action)) }} · revision {{ $change->revision }} · {{ $change->actor?->name ?? 'Former member' }}
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.app>
