<x-layouts.guest title="Too many attempts">
    <p>Too many wrong passwords were entered for this link. Try again in {{ max(1, (int) ceil($seconds / 60)) }} {{ \Illuminate\Support\Str::plural('minute', max(1, (int) ceil($seconds / 60))) }}.</p>
</x-layouts.guest>
