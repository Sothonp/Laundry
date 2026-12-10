{{-- Drying time box. Expects $dryer (the 5-minute dryer service) and $dryMinutes. --}}
@php
    $cycleMinutes = \App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES;
    $typed = trim($dryMinutes);
    $valid = $typed !== '' && ctype_digit($typed) && (int) $typed > 0 && (int) $typed <= \App\Livewire\Transactions\Create::DRY_MAX_MINUTES;
    $cycles = $valid ? \App\Livewire\Transactions\Create::dryCycles((int) $typed) : 0;
@endphp
<div class="rounded-xl border border-slate-200 bg-white p-4">
    <label for="dryMinutes" class="label flex items-center gap-2"><x-icon name="wind" class="size-4 text-teal-600" /> Drying time (minutes)</label>
    <div class="flex flex-wrap items-center gap-3">
        <input id="dryMinutes" type="text" inputmode="numeric" wire:model.live.debounce.500ms="dryMinutes"
            class="input w-28 text-center text-lg font-semibold" placeholder="e.g. 30" autocomplete="off" maxlength="3">
        <span class="text-sm text-slate-500">min</span>
        <span class="text-sm text-slate-500">· {{ khr($dryer->price_khr) }} per {{ $cycleMinutes }} minutes</span>
    </div>
    @error('dryMinutes')
        <p class="field-error">{{ $message }}</p>
    @else
        @if ($valid)
            <p class="mt-2 text-sm text-slate-700" data-testid="dry-price">
                @if ($cycles * $cycleMinutes !== (int) $typed)
                    {{ $typed }} min is charged as {{ $cycles * $cycleMinutes }} min ·
                @endif
                {{ $cycles * $cycleMinutes }} min ÷ {{ $cycleMinutes }} = {{ $cycles }} × {{ khr($dryer->price_khr) }} =
                <strong class="text-teal-700">{{ khr(\App\Support\Money::mul($cycles, $dryer->price_khr, 2)) }}</strong>
            </p>
        @endif
    @enderror
</div>
