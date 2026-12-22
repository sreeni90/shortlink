@props(['link'])
@php
    $label = $link->displayStatus();
    $classes = match ($label) {
        'Active' => 'border-green-300 bg-green-50 text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100',
        'Paused' => 'border-zinc-300 bg-zinc-100 text-zinc-800 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-100',
        default => 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100',
    };
@endphp
<span class="inline-flex items-center gap-2">
    <span class="rounded border px-2 py-0.5 text-xs font-semibold {{ $classes }}">{{ $label }}</span>
    @if ($link->isProtected())
        <span class="rounded border border-zinc-300 px-2 py-0.5 text-xs dark:border-zinc-600">Password</span>
    @endif
    @if ($link->isDomainSuspended())
        <span class="rounded border border-red-300 bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">Domain suspended by operator</span>
    @endif
    @if ($link->isSuspended())
        {{-- Suspension is an operator decision, shown apart from the owner's own status. --}}
        <span class="rounded border border-red-300 bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">Suspended by operator</span>
    @endif
</span>
