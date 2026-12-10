@php
    $color = fn (string $e) => match (true) {
        str_contains($e, 'voided'), str_contains($e, 'cancelled'), str_contains($e, 'refunded') => 'rose',
        str_contains($e, 'created'), str_contains($e, 'recorded') => 'emerald',
        str_contains($e, 'updated'), str_contains($e, 'changed'), str_contains($e, 'reconciled') => 'amber',
        default => 'slate',
    };
@endphp
<div>
    <x-page-header title="Audit Log" :subtitle="$this->rangeLabel().' · permanent record of every financial change; entries cannot be edited or deleted'" />

    <div class="card mb-5 p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2"><label for="search" class="label">Search</label><input id="search" type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="e.g. LND-20261210-0001 or PAY-…"></div>
            <div><label for="range" class="label">Date</label><select id="range" wire:model.live="range" class="input">@foreach ($this->rangeOptions() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div><label for="event" class="label">Type</label><select id="event" wire:model.live="event" class="input"><option value="">Everything</option>@foreach ($groups as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div><label for="userId" class="label">Who</label><select id="userId" wire:model.live="userId" class="input"><option value="">Anyone</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
            @if ($range === 'custom')
                <div><label for="from" class="label">From</label><input id="from" type="date" wire:model.live="from" class="input"></div>
                <div><label for="to" class="label">To</label><input id="to" type="date" wire:model.live="to" class="input"></div>
            @endif
        </div>
    </div>

    <div class="card overflow-hidden">
        <ul class="divide-y divide-slate-100">
            @forelse ($logs as $log)
                <li class="px-5 py-3.5" wire:key="log-{{ $log->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-900">{{ $log->description }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $log->created_at->format('j M Y, h:i:s A') }} · {{ $log->user?->name ?? 'System' }}@if ($log->ip_address) · {{ $log->ip_address }}@endif</p>
                        </div>
                        <x-badge :color="$color($log->event)">{{ $log->event }}</x-badge>
                    </div>
                    @if ($log->old_values || $log->new_values)
                        <details class="mt-2 text-xs">
                            <summary class="cursor-pointer text-teal-700 hover:underline">Show what changed</summary>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @if ($log->old_values)<div class="rounded-lg bg-rose-50 p-2"><p class="mb-1 font-semibold text-rose-800">Before</p><pre class="whitespace-pre-wrap break-words text-rose-900">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>@endif
                                @if ($log->new_values)<div class="rounded-lg bg-emerald-50 p-2"><p class="mb-1 font-semibold text-emerald-800">After</p><pre class="whitespace-pre-wrap break-words text-emerald-900">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>@endif
                            </div>
                        </details>
                    @endif
                </li>
            @empty
                <li class="px-5 py-12 text-center text-sm text-slate-500">No audit entries match these filters.</li>
            @endforelse
        </ul>
        @if ($logs->hasPages())<div class="border-t border-slate-200 px-4 py-3">{{ $logs->links() }}</div>@endif
    </div>
</div>
