<x-layouts.guest title="Password required">
    {{-- The destination is deliberately absent from this page. --}}
    <form method="POST" action="{{ route('links.unlock', $link->alias) }}" class="card">
        @csrf
        <p class="mb-4">This link is protected. Enter the password you were given to continue.</p>
        <x-field name="password" label="Password" type="password" required autocomplete="off" autofocus />
        <button class="btn-primary">Continue</button>
    </form>
    <p class="mt-6 text-sm"><a class="link" href="{{ route('reports.create', ['alias' => $link->alias]) }}">Report this link</a></p>
</x-layouts.guest>
