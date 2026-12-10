@props(['label', 'value', 'sub' => null, 'icon' => null, 'tone' => 'teal'])
@php
    $tones = match ($tone) {
        'amber' => 'bg-amber-50 text-amber-600',
        'blue' => 'bg-blue-50 text-blue-600',
        'rose' => 'bg-rose-50 text-rose-600',
        'slate' => 'bg-slate-100 text-slate-600',
        'emerald' => 'bg-emerald-50 text-emerald-600',
        default => 'bg-teal-50 text-teal-600',
    };
@endphp
<div {{ $attributes->merge(['class' => 'card p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="stat-label">{{ $label }}</p>
        @if ($icon)
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl {{ $tones }}"><x-icon :name="$icon" class="size-5" /></span>
        @endif
    </div>
    <p class="stat-value">{{ $value }}</p>
    @if ($sub)
        <p class="mt-1 text-xs text-slate-500">{{ $sub }}</p>
    @endif
</div>
