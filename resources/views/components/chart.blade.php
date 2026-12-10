@props(['path', 'height' => 'h-64'])
{{-- Chart.js canvas bound to a Livewire property (see resources/js/app.js: lwChart). --}}
<div x-data="lwChart('{{ $path }}')" wire:ignore {{ $attributes->merge(['class' => "relative {$height}"]) }}>
    <canvas x-ref="canvas"></canvas>
</div>
