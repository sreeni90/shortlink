<x-layouts.app title="New link">
    <form method="POST" action="{{ route('links.store', $workspace->slug) }}" class="card max-w-2xl" data-link-form>
        @csrf
        <input type="hidden" name="creation_key" value="{{ old('creation_key', $creationKey) }}">

        <x-field name="destination" label="Destination address" type="url" required maxlength="2048" placeholder="https://example.com/menu.pdf"
            help="The page the link opens. Only http:// and https:// addresses. It is never fetched by this server." />

        @if ($domains->isNotEmpty())
            <div class="mb-4">
                <label for="field-domain" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">Domain</label>
                <select id="field-domain" name="domain" class="field-input" data-domain-select aria-describedby="field-domain-help">
                    <option value="" data-base="{{ $base }}">{{ parse_url($base, PHP_URL_HOST) }} (this site)</option>
                    @foreach ($domains as $domain)
                        <option value="{{ $domain->id }}" data-base="{{ \App\Models\ShortLink::publicUrlFor('', $domain) }}" @selected((string) old('domain') === (string) $domain->id)>{{ $domain->hostname }}</option>
                    @endforeach
                </select>
                <p id="field-domain-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">The domain is part of the printed address, so it cannot be changed later.</p>
                @error('domain')<p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </div>
        @endif

        <x-field name="alias" label="Alias" :value="$suggestedAlias" maxlength="40" pattern="[a-z0-9][a-z0-9\-]{2,38}[a-z0-9]" autocapitalize="none" spellcheck="false" data-alias-input
            help="4–40 lowercase letters, digits and dashes. Keep the suggestion, type your own, or clear it for a random alias." />

        <div class="mb-4 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-900" aria-live="polite">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Public address</p>
            <p class="font-mono break-all" data-alias-preview data-base="{{ $base }}" data-random="a random alias is chosen when you save">{{ $base }}{{ old('alias', $suggestedAlias) ?: 'a random alias is chosen when you save' }}</p>
        </div>

        <fieldset class="mb-4">
            <legend class="mb-2 text-sm font-semibold">Protection (optional)</legend>
            <x-field name="password" label="Password" type="password" autocomplete="new-password" maxlength="200"
                help="Visitors must enter it before they are sent on. The destination is never shown on the password page." />
            <x-field name="expires_at" label="Expires at ({{ $workspace->timezone ?: 'UTC' }})" type="datetime-local"
                help="At this moment the address starts returning “expired”. Leave empty to keep it running." />
        </fieldset>

        <button class="btn-primary">Create link</button>
    </form>
</x-layouts.app>
