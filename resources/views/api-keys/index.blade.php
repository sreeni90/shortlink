<x-layouts.app title="API keys">
    @if ($plain)
        <section class="card mb-6 border-green-300 dark:border-green-700" aria-labelledby="new-key-heading">
            <h2 id="new-key-heading" class="mb-2 text-lg font-semibold">Your new key “{{ $created->name }}”</h2>
            <p class="mb-2 text-sm">Copy it now and keep it somewhere safe. It is shown only once; this site stores only a fingerprint of it.</p>
            <p class="mb-3 rounded-md border border-zinc-200 bg-zinc-50 p-3 font-mono text-sm break-all dark:border-zinc-700 dark:bg-zinc-900" id="new-key">{{ $plain }}</p>
            <button type="button" class="btn-secondary" data-copy="{{ $plain }}">Copy key</button>
        </section>
    @endif

    <section class="card mb-6" aria-labelledby="create-key-heading">
        <h2 id="create-key-heading" class="mb-2 text-lg font-semibold">Create a key</h2>
        <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">A key works for this workspace only and acts with your rights. It stops working if you stop being a manager here.</p>
        <form method="POST" action="{{ route('api-keys.store', $workspace->slug) }}">
            @csrf
            <x-field name="name" label="Name" bag="createKey" required maxlength="100" help="What uses the key, such as “Newsletter tool”." />
            @php($scopeError = $errors->getBag('createKey')->first('scopes'))
            <fieldset class="mb-4" @if ($scopeError) aria-describedby="scopes-error" @endif>
                <legend class="mb-2 text-sm font-semibold">Permissions</legend>
                @foreach ($scopes as $value => $label)
                    <div class="mb-1 flex items-center gap-2">
                        <input type="checkbox" id="scope-{{ \Illuminate\Support\Str::slug($value) }}" name="scopes[]" value="{{ $value }}" @checked(in_array($value, old('scopes', ['links:read']), true))>
                        <label for="scope-{{ \Illuminate\Support\Str::slug($value) }}"><span class="font-mono">{{ $value }}</span> · {{ $label }}</label>
                    </div>
                @endforeach
                @if ($scopeError)
                    <p id="scopes-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $scopeError }}</p>
                @endif
            </fieldset>
            <button class="btn-primary">Create key</button>
        </form>
    </section>

    <section class="card mb-6" aria-labelledby="keys-heading">
        <h2 id="keys-heading" class="mb-4 text-lg font-semibold">Keys</h2>
        @if ($keys->isEmpty())
            <p>No keys yet.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($keys as $key)
                    <li class="flex flex-wrap items-start gap-3 py-4">
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-semibold break-words">{{ $key->name }} <span class="font-mono font-normal">slk_{{ $key->prefix }}…</span></p>
                            <p class="text-zinc-600 dark:text-zinc-400">{{ implode(', ', (array) $key->scopes) }} · made by {{ $key->user?->name ?? 'a former member' }} on {{ $key->created_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y') }}</p>
                            <p class="text-zinc-600 dark:text-zinc-400">
                                @if ($key->isRevoked())
                                    Revoked {{ $key->revoked_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') }}
                                @else
                                    {{ $key->last_used_at ? 'Last used '.$key->last_used_at->copy()->setTimezone($workspace->timezone ?: 'UTC')->format('j M Y, H:i') : 'Not used yet' }}
                                @endif
                            </p>
                        </div>
                        @unless ($key->isRevoked())
                            <form method="POST" action="{{ route('api-keys.destroy', [$workspace->slug, $key->id]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn-danger" aria-label="Revoke key {{ $key->name }}">Revoke</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card" aria-labelledby="api-heading">
        <h2 id="api-heading" class="mb-2 text-lg font-semibold">Using the API</h2>
        <p class="mb-2 text-sm">Send the key as a bearer token. Up to {{ (int) config('shortlink.api.per_minute') }} requests a minute per key.</p>
        <ul class="mb-3 grid gap-1 font-mono text-sm break-all">
            <li>GET {{ $apiBase }}/links</li>
            <li>GET {{ $apiBase }}/links/{id}</li>
            <li>POST {{ $apiBase }}/links</li>
            <li>DELETE {{ $apiBase }}/links/{id}</li>
        </ul>
        <pre class="overflow-x-auto rounded-md border border-zinc-200 bg-zinc-50 p-3 text-xs whitespace-pre-wrap break-all dark:border-zinc-700 dark:bg-zinc-900">curl -X POST {{ $apiBase }}/links \
  -H "Authorization: Bearer slk_…" \
  -H "Content-Type: application/json" \
  -d '{"destination": "https://example.com/menu.pdf", "alias": "lunch"}'</pre>
        <p class="mt-2 text-sm">The README describes every field.</p>
    </section>
</x-layouts.app>
