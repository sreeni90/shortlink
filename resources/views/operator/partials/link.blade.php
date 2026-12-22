@php($fieldId = 'reason-'.$link->id.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)))
<div class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
    <p class="font-mono text-sm break-all">{{ $link->link_domain_id && $link->domain ? $link->domain->hostname : '' }}/r/{{ $link->alias }}{{ $link->trashed() ? ' (deleted)' : '' }}</p>
    @if ($link->link_domain_id && $link->domain)
        <p class="text-sm">On branded domain {{ $link->domain->hostname }}{{ $link->domain->isSuspended() ? ' (domain suspended)' : '' }}. <a class="link" href="{{ route('operator.domains.index', ['q' => $link->domain->hostname]) }}">Review the domain</a></p>
    @endif
    <p class="text-sm break-all">Destination: {{ $link->destination }}</p>
    <p class="text-sm text-zinc-600 dark:text-zinc-400">Workspace: {{ $link->workspace?->name }} · Owner status: {{ $link->displayStatus() }}</p>
    @if ($link->isSuspended())
        <p class="mt-1 text-sm text-red-800 dark:text-red-300">Suspended {{ $link->suspended_at->toDayDateTimeString() }} UTC: {{ $link->suspension_reason }}</p>
        <form method="POST" action="{{ route('operator.links.restore', $link->id) }}" class="mt-2">
            @csrf
            <button class="btn-secondary">Restore access</button>
        </form>
    @else
        <form method="POST" action="{{ route('operator.links.suspend', $link->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
            @csrf
            <div class="min-w-0 flex-1">
                <label for="{{ $fieldId }}" class="block text-sm font-medium">Reason for suspension</label>
                <input id="{{ $fieldId }}" name="reason" required minlength="3" maxlength="500" class="field-input">
            </div>
            <button class="btn-danger">Suspend</button>
        </form>
    @endif
</div>
