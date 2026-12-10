@props(['color' => 'slate'])
@php
    // Full class names so Tailwind can see them.
    $classes = match ($color) {
        'emerald' => 'bg-emerald-100 text-emerald-800',
        'amber' => 'bg-amber-100 text-amber-800',
        'rose' => 'bg-rose-100 text-rose-800',
        'teal' => 'bg-teal-100 text-teal-800',
        'blue' => 'bg-blue-100 text-blue-800',
        'violet' => 'bg-violet-100 text-violet-800',
        default => 'bg-slate-100 text-slate-700',
    };
@endphp
<span {{ $attributes->merge(['class' => "badge {$classes}"]) }}>{{ $slot }}</span>
