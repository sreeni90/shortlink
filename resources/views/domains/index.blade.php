<x-layouts.app title="Domains">
    <section class="card mb-6" aria-labelledby="add-domain-heading">
        <h2 id="add-domain-heading" class="mb-2 text-lg font-semibold">Add a branded domain</h2>
        <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">Use a domain you control, such as go.example.com, for short addresses like go.example.com/r/lunch. You prove you control it with a DNS TXT record. Until then it serves nothing.</p>
        <form method="POST" action="{{ route('domains.store', $workspace->slug) }}">
            @csrf
            <x-field name="hostname" label="Domain" bag="addDomain" required maxlength="255" autocapitalize="none" spellcheck="false" placeholder="go.example.com"
                help="A subdomain works best, so the rest of your site stays where it is." />
            <button class="btn-primary">Add domain</button>
        </form>
    </section>

    <section class="card" aria-labelledby="domains-heading">
        <h2 id="domains-heading" class="mb-4 text-lg font-semibold">Your domains</h2>
        @if ($domains->isEmpty())
            <p>No branded domains yet. Links use this site's address.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($domains as $domain)
                    @php($bag = $errors->getBag('domain'.$domain->id))
                    <li class="py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-mono font-semibold break-all">{{ $domain->hostname }}</p>
                            <span class="rounded border px-2 py-0.5 text-xs font-semibold {{ $domain->isSuspended() ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100' : ($domain->isVerified() ? 'border-green-300 bg-green-50 text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100' : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100') }}">{{ $domain->statusLabel() }}</span>
                            <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $domain->short_links_count }} {{ \Illuminate\Support\Str::plural('link', $domain->short_links_count) }}</span>
                        </div>

                        @if ($domain->isSuspended())
                            <p class="mt-2 text-sm text-red-800 dark:text-red-300">Suspended by the site operator{{ $domain->suspension_reason ? ': '.$domain->suspension_reason : '' }}. Every link on this domain is stopped until the operator restores it.</p>
                        @elseif ($domain->isVerified())
                            <p class="mt-2 text-sm">Verified {{ $domain->verified_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }}. Choose it when you create a link. Keep the TXT record in place: the domain is checked daily and stops serving after {{ \App\Models\LinkDomain::ALLOWED_FAILED_CHECKS }} failed checks in a row.</p>
                        @else
                            <div class="mt-2 text-sm">
                                <p class="mb-2">Publish this TXT record with your DNS provider, then choose Check DNS.</p>
                                <dl class="grid gap-1 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-900">
                                    <dt class="font-semibold">Type</dt><dd class="font-mono">TXT</dd>
                                    <dt class="font-semibold">Name</dt><dd class="font-mono break-all">{{ $domain->recordName() }}</dd>
                                    <dt class="font-semibold">Value</dt><dd class="font-mono break-all">{{ $domain->recordValue() }}</dd>
                                </dl>
                                @if ($domain->failed_checks > 0 && $domain->last_checked_at)
                                    <p class="mt-2 text-amber-800 dark:text-amber-300">This domain stopped serving because its TXT record went missing. Publish it again and check DNS.</p>
                                @endif
                                <p class="mt-2">To serve links, the domain must also reach this site: point a CNAME (or A record) at <span class="font-mono break-all">{{ $target }}</span>, and ask the site operator to add it to the web server with a TLS certificate.</p>
                            </div>
                        @endif

                        @if ($bag->any())
                            <p class="mt-2 text-sm text-red-700 dark:text-red-300" role="alert">{{ $bag->first() }}</p>
                        @endif

                        <div class="mt-3 flex flex-wrap gap-2">
                            @unless ($domain->isVerified() || $domain->isSuspended())
                                <form method="POST" action="{{ route('domains.verify', [$workspace->slug, $domain->id]) }}">
                                    @csrf
                                    <button class="btn-primary" aria-label="Check DNS for {{ $domain->hostname }}">Check DNS</button>
                                </form>
                            @endunless
                            @unless ($domain->isSuspended())
                                <form method="POST" action="{{ route('domains.destroy', [$workspace->slug, $domain->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn-secondary" aria-label="Remove {{ $domain->hostname }}">Remove</button>
                                </form>
                            @endunless
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
