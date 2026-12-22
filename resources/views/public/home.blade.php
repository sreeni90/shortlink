<x-layouts.guest :title="config('app.name')">
    <p class="mb-6 text-zinc-700 dark:text-zinc-300">Short, editable campaign links with printable QR codes. Pause a campaign and every printed code stops at once.</p>
    <div class="flex flex-wrap gap-3">
        @auth
            <a href="{{ route('dashboard') }}" class="btn-primary">Open dashboard</a>
        @else
            <a href="{{ route('login') }}" class="btn-primary">Sign in</a>
            @if (app(\App\Support\Settings::class)->registrationMode() === 'open')
                <a href="{{ route('register') }}" class="btn-secondary">Create an account</a>
            @endif
        @endauth
    </div>
    <p class="mt-8 text-sm"><a class="link" href="{{ route('reports.create') }}">Report a link</a></p>
</x-layouts.guest>
