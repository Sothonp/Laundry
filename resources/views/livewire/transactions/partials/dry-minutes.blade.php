{{-- Drying time box. Expects $dryer (the 5-minute dryer service), $dryMinutes and $t (page translator). --}}
<div class="rounded-xl border border-slate-200 bg-white p-4">
    <label for="dryMinutes" class="label flex items-center gap-2"><x-icon name="wind" class="size-4 text-teal-600" /> {{ $t('Drying time (minutes)') }}</label>
    <div class="flex flex-wrap items-center gap-3">
        <input id="dryMinutes" type="text" inputmode="numeric" wire:model="dryMinutes" @if ($serviceType === 'dry') wire:keydown.enter="confirmDry" @endif
            class="input w-28 text-center text-lg font-semibold" placeholder="{{ $t('e.g. 30') }}" autocomplete="off" maxlength="3">
        <span class="text-sm text-slate-500">{{ $t('min') }}</span>
    </div>
    @error('dryMinutes') <p class="field-error">{{ $message }}</p> @enderror
    @if ($serviceType === 'dry')
        <button type="button" wire:click="confirmDry" wire:loading.attr="disabled" wire:target="confirmDry" class="btn btn-primary btn-lg mt-4 w-full">
            <x-icon name="check" class="size-5" /> {{ $t('Confirm') }}
        </button>
    @endif
</div>
