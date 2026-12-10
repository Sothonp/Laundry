{{-- Drying time box. Expects $dryer (the 5-minute dryer service) and $dryMinutes. --}}
@php
    $cycleMinutes = \App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES;
@endphp
<div class="rounded-xl border border-slate-200 bg-white p-4">
    <label for="dryMinutes" class="label flex items-center gap-2"><x-icon name="wind" class="size-4 text-teal-600" /> Drying time (minutes)</label>
    <div class="flex flex-wrap items-center gap-3">
        <input id="dryMinutes" type="text" inputmode="numeric" wire:model.live.debounce.500ms="dryMinutes"
            class="input w-28 text-center text-lg font-semibold" placeholder="e.g. 30" autocomplete="off" maxlength="3">
        <span class="text-sm text-slate-500">min</span>
        <span class="text-sm text-slate-500">· {{ khr($dryer->price_khr) }} per {{ $cycleMinutes }} minutes</span>
    </div>
    @error('dryMinutes') <p class="field-error">{{ $message }}</p> @enderror
</div>
