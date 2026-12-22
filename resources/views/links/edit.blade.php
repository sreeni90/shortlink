<x-layouts.app :title="'Edit /r/'.$link->alias">
    @if ($link->isSuspended())
        <div role="status" class="mb-4 max-w-2xl rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
            The site operator suspended this link{{ $link->suspension_reason ? ': '.$link->suspension_reason : '' }}. You can still edit it, but it stays suspended until the operator restores it.
        </div>
    @endif
    <form method="POST" action="{{ route('links.update', [$workspace->slug, $link->id]) }}" class="card max-w-2xl">
        @csrf
        @method('PATCH')
        <p class="mb-4 text-sm">Public address <span class="font-mono break-all">{{ $link->publicUrl() }}</span>. It does not change when you edit the destination, so printed QR codes keep working.</p>

        <x-field name="destination" label="Destination address" type="url" :value="$link->destination" required maxlength="2048" />

        <fieldset class="mb-4">
            <legend class="mb-2 text-sm font-semibold">Password</legend>
            @php($action = old('password_action', 'keep'))
            @foreach (['keep' => $link->isProtected() ? 'Keep the current password' : 'No password', 'set' => $link->isProtected() ? 'Set a new password' : 'Add a password', 'remove' => 'Remove the password'] as $value => $label)
                @continue($value === 'remove' && ! $link->isProtected())
                <div class="mt-2 flex items-center gap-2">
                    <input type="radio" id="password-{{ $value }}" name="password_action" value="{{ $value }}" class="h-5 w-5" @checked($action === $value)>
                    <label for="password-{{ $value }}">{{ $label }}</label>
                </div>
            @endforeach
            <x-field name="password" label="New password" type="password" autocomplete="new-password" maxlength="200"
                help="Changing the password, or anything else here, signs out visitors who unlocked an earlier version." />
        </fieldset>

        <x-field name="expires_at" label="Expires at ({{ $workspace->timezone ?: 'UTC' }})" type="datetime-local" :value="$expiresLocal"
            help="Set a time in the future to renew an expired link. Clear it to run without expiry." />

        <div class="flex flex-wrap gap-3">
            <button class="btn-primary">Save changes</button>
            <a href="{{ route('links.show', [$workspace->slug, $link->id]) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>

    <form method="POST" action="{{ route('links.destroy', [$workspace->slug, $link->id]) }}" class="card mt-6 max-w-2xl">
        @csrf
        @method('DELETE')
        <h2 class="mb-2 text-lg font-semibold">Delete link</h2>
        <p class="mb-4 text-sm">The address stops working and the alias stays reserved, so nobody else can take it over.</p>
        <button class="btn-danger">Delete link</button>
    </form>
</x-layouts.app>
