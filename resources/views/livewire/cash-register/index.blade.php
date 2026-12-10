@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Cash Register" :subtitle="\Carbon\CarbonImmutable::parse($date)->format('l, j F Y').' · KHR cash, USD cash and ABA are kept completely separate'">
        <x-slot:actions>
            <button type="button" wire:click="previous" class="btn btn-secondary" aria-label="Previous day"><x-icon name="chevron-left" class="size-4" /></button>
            <input type="date" wire:model.live="date" class="input w-44" aria-label="Date">
            <button type="button" wire:click="next" class="btn btn-secondary" aria-label="Next day"><x-icon name="chevron-right" class="size-4" /></button>
            <button type="button" wire:click="today" class="btn btn-secondary">Today</button>
            <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Print</button>
        </x-slot:actions>
    </x-page-header>

    <p class="mb-5 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-600">
        <strong>Expected closing = Opening balance + Money received − Money paid out.</strong>
        Count the money at closing time and enter it below; the system shows the difference and uses your counted amount as tomorrow's opening balance.
    </p>

    <div class="grid gap-5 xl:grid-cols-3">
        @foreach ($summaries as $s)
            @php
                $reg = $s['register'];
                $f = $s['flows'];
                $cur = $reg->currency;
                $rec = $s['reconciliation'];
                $isAba = ! $reg->isCash();
                $tone = $isAba ? 'blue' : ($cur->value === 'USD' ? 'amber' : 'teal');
            @endphp
            <section class="card flex flex-col overflow-hidden" wire:key="reg-{{ $reg->id }}">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div class="flex items-center gap-3">
                        <span @class(['flex size-10 items-center justify-center rounded-xl', 'bg-teal-50 text-teal-600' => $tone === 'teal', 'bg-amber-50 text-amber-600' => $tone === 'amber', 'bg-blue-50 text-blue-600' => $tone === 'blue'])>
                            <x-icon :name="$isAba ? 'qr-code' : ($cur->value === 'USD' ? 'circle-dollar-sign' : 'banknote')" class="size-5" />
                        </span>
                        <div><h2 class="font-semibold text-slate-900">{{ $reg->name }}</h2><p class="text-xs text-slate-500">{{ $isAba ? 'Digital balance' : 'Physical cash' }} · {{ $cur->value }}</p></div>
                    </div>
                    @if ($rec)<x-badge color="emerald">Reconciled</x-badge>@endif
                </div>

                <dl class="space-y-2 px-5 py-4 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Opening balance</dt><dd class="font-semibold tabular-nums">{{ money($s['opening'], $cur) }}</dd></div>
                    <div class="flex justify-between text-emerald-700"><dt>+ {{ $isAba ? 'ABA payments received' : $cur->value.' cash received' }}</dt><dd class="tabular-nums">{{ money($f['received'], $cur) }}</dd></div>
                    @if (Money::gt($f['manual_in'], 0))<div class="flex justify-between text-emerald-700"><dt>+ Other money in</dt><dd class="tabular-nums">{{ money($f['manual_in'], $cur) }}</dd></div>@endif
                    <div class="flex justify-between text-rose-600"><dt>− Expenses paid</dt><dd class="tabular-nums">{{ money($f['expenses_out'], $cur) }}</dd></div>
                    @if ($reg->isCash() && $cur->value === 'KHR')<div class="flex justify-between text-rose-600"><dt>− Change given to customers</dt><dd class="tabular-nums">{{ money($f['change_out'], $cur) }}</dd></div>@endif
                    <div class="flex justify-between text-rose-600"><dt>− Refunds paid out</dt><dd class="tabular-nums">{{ money($f['refunds_out'], $cur) }}</dd></div>
                    @if (Money::gt($f['manual_out'], 0))<div class="flex justify-between text-rose-600"><dt>− Other money out</dt><dd class="tabular-nums">{{ money($f['manual_out'], $cur) }}</dd></div>@endif
                    <div class="flex items-baseline justify-between border-t border-slate-200 pt-3"><dt class="font-semibold text-slate-800">Expected closing</dt><dd class="text-2xl font-bold tabular-nums text-slate-900">{{ money($s['expected_closing'], $cur) }}</dd></div>
                </dl>

                <div class="mt-auto border-t border-slate-100 bg-slate-50/70 px-5 py-4">
                    @if ($rec)
                        <dl class="space-y-1.5 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-500">{{ $isAba ? 'Actual ABA balance' : 'Actual cash counted' }}</dt><dd class="font-semibold tabular-nums">{{ money($rec->actual_balance, $cur) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">{{ $isAba ? 'Balance difference' : 'Cash difference' }}</dt>
                                <dd @class(['font-bold tabular-nums', 'text-emerald-600' => Money::isZero($s['difference']), 'text-amber-600' => Money::gt($s['difference'], 0), 'text-rose-600' => Money::lt($s['difference'], 0)])>
                                    {{ Money::gt($s['difference'], 0) ? '+' : '' }}{{ money($s['difference'], $cur) }}
                                    <span class="text-xs font-normal">{{ Money::isZero($s['difference']) ? 'matches' : (Money::gt($s['difference'], 0) ? 'over' : 'short') }}</span>
                                </dd></div>
                        </dl>
                        <p class="mt-2 text-xs text-slate-400">Counted by {{ $rec->reconciler?->name }} on {{ $rec->reconciled_at->format('j M, h:i A') }}@if ($rec->notes) · {{ $rec->notes }}@endif</p>
                        @if (Money::isZero(Money::sub($rec->expected_closing, $s['expected_closing'])) === false)
                            <p class="mt-1 text-xs text-amber-700">Figures changed since this was counted (expected was {{ money($rec->expected_closing, $cur) }}). Count again to update.</p>
                        @endif
                    @endif

                    <form wire:submit="reconcile({{ $reg->id }})" class="@if ($rec) mt-3 border-t border-slate-200 pt-3 @endif">
                        <label for="actual-{{ $reg->id }}" class="label">{{ $rec ? 'Count again' : ($isAba ? 'Actual ABA balance' : 'Actual cash counted') }} ({{ $cur->value }})</label>
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center font-semibold text-slate-400">{{ $cur->symbol() }}</span>
                                <input id="actual-{{ $reg->id }}" type="text" inputmode="decimal" wire:model="actual.{{ $reg->id }}" class="input !pl-8 font-semibold tabular-nums" placeholder="{{ $cur->value === 'USD' ? '0.00' : '0' }}" autocomplete="off">
                            </div>
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="reconcile">Reconcile</button>
                        </div>
                        @error("actual.{$reg->id}") <p class="field-error">{{ $message }}</p> @enderror
                        <input type="text" wire:model="notes.{{ $reg->id }}" class="input mt-2 text-xs" maxlength="255" placeholder="Note (optional)">
                    </form>

                    <div class="mt-3">
                        @if ($startingFor === $reg->id)
                            <form wire:submit="saveStarting" class="space-y-2 rounded-xl border border-slate-200 bg-white p-3">
                                <p class="text-xs text-slate-500">Money in this account when you started using the system. Everything is counted from the start date.</p>
                                <input type="text" inputmode="decimal" wire:model="startBalance" class="input" aria-label="Starting balance">
                                @error('startBalance') <p class="field-error">{{ $message }}</p> @enderror
                                <input type="date" wire:model="startDate" class="input" aria-label="Start date">
                                <div class="flex gap-2"><button type="submit" class="btn btn-primary btn-sm">Save</button><button type="button" wire:click="$set('startingFor', null)" class="btn btn-secondary btn-sm">Cancel</button></div>
                            </form>
                        @else
                            <button type="button" wire:click="editStarting({{ $reg->id }})" class="text-xs font-medium text-slate-500 hover:text-teal-700 hover:underline print:hidden">Starting balance: {{ money($reg->initial_balance, $cur) }} from {{ $reg->initial_date?->format('j M Y') ?? 'the beginning' }} · change</button>
                        @endif
                    </div>
                </div>
            </section>
        @endforeach
    </div>

    {{-- Manual cash in / out --}}
    <div class="mt-6 grid gap-5 lg:grid-cols-3 print:hidden">
        <section class="card p-5">
            <h3 class="mb-1 font-semibold text-slate-900">Other money in / out</h3>
            <p class="mb-4 text-xs text-slate-500">For cash that is neither a customer payment nor an expense: owner takes cash out, bank deposit, adding change float.</p>
            <form wire:submit="addMovement" class="space-y-3">
                <select wire:model.live="moveRegister" class="input" aria-label="Account">
                    @foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <label @class(['flex cursor-pointer items-center justify-center rounded-xl border-2 px-3 py-2 text-sm font-semibold', 'border-teal-500 bg-teal-50 text-teal-800' => $moveDirection === 'in', 'border-slate-200 text-slate-600' => $moveDirection !== 'in'])><input type="radio" wire:model.live="moveDirection" value="in" class="sr-only">Money in</label>
                    <label @class(['flex cursor-pointer items-center justify-center rounded-xl border-2 px-3 py-2 text-sm font-semibold', 'border-rose-500 bg-rose-50 text-rose-800' => $moveDirection === 'out', 'border-slate-200 text-slate-600' => $moveDirection !== 'out'])><input type="radio" wire:model.live="moveDirection" value="out" class="sr-only">Money out</label>
                </div>
                <select wire:model="moveCategory" class="input" aria-label="Category">@foreach ($categories as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                <input type="text" inputmode="decimal" wire:model="moveAmount" class="input" placeholder="Amount" aria-label="Amount" autocomplete="off">
                @error('moveAmount') <p class="field-error">{{ $message }}</p> @enderror
                @error('moveCategory') <p class="field-error">{{ $message }}</p> @enderror
                <input type="text" wire:model="moveNote" class="input" maxlength="255" placeholder="Note (optional)">
                <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled" wire:target="addMovement">Record movement</button>
            </form>
        </section>

        <section class="card overflow-hidden lg:col-span-2">
            <h3 class="px-5 pt-5 font-semibold text-slate-900">Other movements on this day ({{ $movements->count() }})</h3>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                    <thead class="bg-slate-50"><tr><th class="th">Time</th><th class="th">Account</th><th class="th">Category</th><th class="th text-right">Amount</th><th class="th">By</th><th class="th"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($movements as $mv)
                            <tr @class(['opacity-50' => $mv->voided_at])>
                                <td class="td whitespace-nowrap">{{ $mv->occurred_at->format('h:i A') }}</td>
                                <td class="td">{{ $mv->register?->name }}</td>
                                <td class="td">{{ $categories[$mv->category] ?? $mv->category }}@if ($mv->note)<span class="block text-xs text-slate-400">{{ $mv->note }}</span>@endif @if ($mv->voided_at)<span class="block text-xs text-rose-500">voided: {{ $mv->void_reason }}</span>@endif</td>
                                <td @class(['td whitespace-nowrap text-right font-semibold tabular-nums', 'text-emerald-700' => $mv->direction === 'in', 'text-rose-600' => $mv->direction === 'out'])>{{ $mv->direction === 'in' ? '+' : '−' }}{{ money($mv->amount, $mv->register->currency) }}</td>
                                <td class="td whitespace-nowrap text-slate-500">{{ $mv->creator?->name }}</td>
                                <td class="td text-right">@unless ($mv->voided_at)<button type="button" wire:click="openVoid({{ $mv->id }})" class="btn btn-ghost btn-sm text-rose-600">Void</button>@endunless</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">No manual cash movements on this day.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if ($voidingId)
        <div class="fixed inset-0 z-[70] flex items-end justify-center bg-slate-900/50 p-4 sm:items-center" role="dialog" aria-modal="true">
            <div class="card w-full max-w-md p-6 shadow-xl" @click.outside="$wire.closeVoid()">
                <h3 class="text-lg font-bold text-slate-900">Void this cash movement?</h3>
                <div class="mt-4">
                    <label for="voidReason" class="label">Reason (required)</label>
                    <input id="voidReason" type="text" wire:model="voidReason" wire:keydown.enter="confirmVoid" class="input" maxlength="255" autofocus>
                    @error('voidReason') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="mt-6 flex justify-end gap-2"><button type="button" wire:click="closeVoid" class="btn btn-secondary">Keep it</button><button type="button" wire:click="confirmVoid" class="btn btn-danger">Void</button></div>
            </div>
        </div>
    @endif
</div>
