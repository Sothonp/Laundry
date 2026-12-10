@php
    $editing = (bool) $transaction;
    $method = $this->activeMethod();
    $totals = $this->totals;
    $balance = $this->balance;
    $hasLines = count($lines) > 0;
    $preview = $this->preview;
@endphp
<div>
    <x-page-header
        :title="$editing ? 'Edit '.$transaction->code : 'New Transaction'"
        :subtitle="$editing ? 'Correct customer details, services, charges or discount. Every change is recorded in the audit log.' : now()->format('l, j F Y').' · date and time are recorded automatically'"
    >
        @if ($editing)
            <x-slot:actions>
                <a href="{{ route('transactions.show', $transaction->code) }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Back to transaction</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-5">

        {{-- ============================== LEFT: what was washed ============================== --}}
        <div class="space-y-6 xl:col-span-3">

            <section class="card p-5">
                <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="user" class="size-5 text-teal-600" /> Customer <span class="text-sm font-normal text-slate-500">(optional, walk-ins welcome)</span></h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="customerName" class="label">Name</label>
                        <input id="customerName" type="text" wire:model.blur="customerName" class="input" placeholder="Walk-in customer" autocomplete="off" maxlength="120">
                    </div>
                    <div>
                        <label for="customerPhone" class="label">Phone</label>
                        <input id="customerPhone" type="tel" wire:model.blur="customerPhone" class="input" placeholder="e.g. 012 345 678" autocomplete="off" maxlength="30">
                    </div>
                </div>
            </section>

            <section class="card p-5">
                <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="washing-machine" class="size-5 text-teal-600" /> 1 · Choose the service</h2>

                @if ($this->services->isEmpty())
                    <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">No services are set up yet. An admin can add them under Services &amp; Pricing.</p>
                @else
                    @php
                        $menu = $this->serviceMenu;
                        $dryer = $this->defaultDryer();
                        $types = [
                            'wash' => ['Wash', 'washing-machine', 'Choose 15 kg or 20 kg'],
                            'dry' => ['Dry', 'wind', $dryer ? 'Enter minutes · '.khr($dryer->price_khr).' / 5 min' : 'Dryer'],
                            'wash_dry' => ['Wash + Dry', 'washing-machine', 'Wash, then dry by minutes'],
                        ];
                        $typeLabel = $types[$serviceType][0] ?? '';
                        $tile = 'relative flex flex-col items-start gap-1 rounded-2xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500';
                        $idle = 'border-slate-200 bg-white hover:border-teal-300 hover:bg-teal-50/40';
                        $active = 'border-teal-500 bg-teal-50';
                    @endphp

                    {{-- Step 1: Wash | Dry | Wash + Dry --}}
                    <div class="grid grid-cols-3 gap-3" role="radiogroup" aria-label="Service type">
                        @foreach ($types as $code => [$label, $icon, $hint])
                            <button type="button" wire:click="chooseType('{{ $code }}')" wire:key="type-{{ $code }}" role="radio" aria-checked="{{ $serviceType === $code ? 'true' : 'false' }}"
                                @class([$tile, 'items-center text-center', $active => $serviceType === $code, $idle => $serviceType !== $code])>
                                <span class="flex items-center gap-1">
                                    <x-icon :name="$icon" class="size-7 text-teal-600" />
                                    @if ($code === 'wash_dry') <x-icon name="wind" class="size-6 text-teal-600" /> @endif
                                </span>
                                <span class="mt-1 text-lg font-bold text-slate-900">{{ $label }}</span>
                                <span class="text-xs text-slate-500">{{ $hint }}</span>
                            </button>
                        @endforeach
                    </div>

                    @if ($serviceType !== '')
                        <div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50/60 p-4">
                            <div class="mb-3 flex items-center gap-2">
                                <button type="button" wire:click="pickerBack" class="btn btn-ghost size-8 !p-0" aria-label="Back"><x-icon name="arrow-left" class="size-4" /></button>
                                <p class="text-sm font-semibold text-slate-700">
                                    {{ $typeLabel }}@if ($washSize !== '') · {{ $washSize }} kg @endif
                                </p>
                            </div>

                            @if ($serviceType === 'dry')
                                {{-- Dry: type the minutes, the price is worked out --}}
                                @if (! $dryer)
                                    <p class="text-sm text-amber-800">No dryer service is set up. An admin can add one under Services &amp; Pricing.</p>
                                @else
                                    @include('livewire.transactions.partials.dry-minutes')
                                @endif
                            @elseif ($washSize === '')
                                {{-- Wash / Wash + Dry, step 2: machine size --}}
                                @if (empty($menu['wash']))
                                    <p class="text-sm text-amber-800">No washing prices are set up. An admin can add them under Services &amp; Pricing.</p>
                                @else
                                    <div class="grid grid-cols-2 gap-3">
                                        @foreach ($menu['wash'] as $kg => $byTemp)
                                            <button type="button" wire:click="chooseSize('{{ $kg }}')" wire:key="size-{{ $kg }}" @class([$tile, 'items-center text-center', $idle])>
                                                <x-icon name="washing-machine" class="size-7 text-teal-600" />
                                                <span class="mt-1 text-2xl font-bold text-slate-900">{{ $kg }} kg</span>
                                                <span class="text-xs text-slate-500">from {{ khr(collect($byTemp)->min('price_khr')) }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            @else
                                {{-- Wash / Wash + Dry, step 3: (drying minutes, then) water temperature with price --}}
                                @if ($serviceType === 'wash_dry')
                                    @if ($dryer)
                                        <div class="mb-4">@include('livewire.transactions.partials.dry-minutes')</div>
                                    @else
                                        <p class="mb-3 text-sm text-amber-800">No dryer service is set up, so only the wash will be added.</p>
                                    @endif
                                @endif
                                <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">Water temperature</p>
                                <div class="grid grid-cols-3 gap-3">
                                    @foreach ($menu['wash'][$washSize] ?? [] as $temp => $service)
                                        @php $count = collect($lines)->firstWhere('service_id', $service->id)['quantity'] ?? null; @endphp
                                        <button type="button" wire:click="chooseWash({{ $service->id }})" wire:key="temp-{{ $service->id }}"
                                            @class([$tile, 'items-center text-center', $active => $count !== null, $idle => $count === null])>
                                            <span @class([
                                                'size-3 rounded-full',
                                                'bg-sky-400' => $temp === 'cold',
                                                'bg-amber-400' => $temp === 'warm',
                                                'bg-rose-500' => $temp === 'hot',
                                            ])></span>
                                            <span class="mt-1 text-base font-semibold text-slate-900">{{ \App\Livewire\Transactions\Create::TEMPERATURES[$temp] }}</span>
                                            <span class="text-lg font-bold text-teal-700">{{ khr($service->price_khr) }}</span>
                                            @if ($count !== null)
                                                <span class="absolute right-2 top-2 flex min-w-7 items-center justify-center rounded-full bg-teal-600 px-2 py-0.5 text-xs font-bold text-white">×{{ $count }}</span>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($menu['other']->isNotEmpty())
                        <p class="mb-2 mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">Other services</p>
                    @endif
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        @foreach ($menu['other'] as $service)
                            @php $count = collect($lines)->firstWhere('service_id', $service->id)['quantity'] ?? null; @endphp
                            <button type="button" wire:click="addService({{ $service->id }})" wire:key="svc-{{ $service->id }}"
                                @class([
                                    'relative flex flex-col items-start gap-1 rounded-2xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500',
                                    'border-teal-500 bg-teal-50' => $count !== null,
                                    'border-slate-200 bg-white hover:border-teal-300 hover:bg-teal-50/40' => $count === null,
                                ])>
                                <x-icon :name="str_contains(strtolower($service->name), 'dry') && ! str_contains(strtolower($service->name), 'wash') ? 'wind' : 'washing-machine'" class="size-7 text-teal-600" />
                                <span class="mt-1 text-base font-semibold text-slate-900">{{ $service->name }}</span>
                                <span class="text-sm font-medium text-slate-600">{{ khr($service->price_khr) }}</span>
                                @if ($count !== null)
                                    <span class="absolute right-3 top-3 flex min-w-7 items-center justify-center rounded-full bg-teal-600 px-2 py-0.5 text-xs font-bold text-white">×{{ $count }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endif
                @error('items') <p class="field-error mt-3">{{ $message }}</p> @enderror
            </section>

            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 pt-5">
                    <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="list-checks" class="size-5 text-teal-600" /> 2 · Quantity</h2>
                </div>

                @if (! $hasLines)
                    <p class="px-5 pb-6 pt-3 text-sm text-slate-500">Tap a service above to add it. Tap again to add one more load. Drying is entered in minutes.</p>
                @else
                    <div class="mt-3 divide-y divide-slate-100">
                        @foreach ($lines as $i => $line)
                            @php
                                $svc = $this->services->firstWhere('id', $line['service_id']);
                                $unit = $transaction?->items->firstWhere('service_id', $line['service_id'])?->unit_price_khr ?? $svc?->price_khr;
                                $sub = ($svc && \App\Support\Money::isNumeric($line['quantity'])) ? \App\Support\Money::round(\App\Support\Money::mul($line['quantity'], $unit, 4), 0) : '0';
                                $isDryer = $i === $this->dryerLineIndex();
                            @endphp
                            <div class="flex flex-wrap items-center gap-3 px-5 py-3" wire:key="line-{{ $line['service_id'] }}">
                                <div class="min-w-40 flex-1">
                                    <p class="font-semibold text-slate-900">{{ $svc?->name ?? 'Service' }}</p>
                                    <p class="text-xs text-slate-500">{{ khr($unit) }} {{ $isDryer ? 'per '.\App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES.' minutes' : 'each' }}</p>
                                </div>
                                <div class="flex items-center gap-1">
                                    <button type="button" wire:click="decrement({{ $i }})" class="btn btn-secondary size-10 !p-0" aria-label="{{ $isDryer ? '5 minutes less' : 'One less' }}"><x-icon name="minus" class="size-4" /></button>
                                    @if ($isDryer)
                                        <span class="w-20 text-center text-base font-semibold tabular-nums text-slate-900" data-testid="dry-line-minutes">{{ \App\Support\Money::isNumeric($line['quantity']) ? (int) round((float) $line['quantity'] * \App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES) : '' }} min</span>
                                    @else
                                        <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" class="input w-20 text-center text-base font-semibold" aria-label="Quantity">
                                    @endif
                                    <button type="button" wire:click="increment({{ $i }})" class="btn btn-secondary size-10 !p-0" aria-label="{{ $isDryer ? '5 minutes more' : 'One more' }}"><x-icon name="plus" class="size-4" /></button>
                                </div>
                                <p class="w-28 text-right font-semibold tabular-nums text-slate-900">{{ khr($sub) }}</p>
                                <button type="button" wire:click="removeLine({{ $i }})" class="btn btn-ghost size-9 !p-0 text-slate-400 hover:text-rose-600" aria-label="Remove"><x-icon name="x" class="size-4" /></button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="grid gap-4 border-t border-slate-100 bg-slate-50/60 p-5 sm:grid-cols-2">
                    <div>
                        <label for="additionalCharge" class="label">Additional charges <span class="font-normal text-slate-400">(៛, optional)</span></label>
                        <input id="additionalCharge" type="text" inputmode="numeric" wire:model.live.debounce.400ms="additionalCharge" class="input" placeholder="0">
                        @error('additional_charge') <p class="field-error">{{ $message }}</p> @enderror
                        @error('additionalCharge') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="discount" class="label">Discount <span class="font-normal text-slate-400">(៛, optional)</span></label>
                        <input id="discount" type="text" inputmode="numeric" wire:model.live.debounce.400ms="discount" class="input" placeholder="0">
                        @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="notes" class="label">Note <span class="font-normal text-slate-400">(optional)</span></label>
                        <input id="notes" type="text" wire:model.blur="notes" class="input" maxlength="500" placeholder="e.g. delicate clothes, pick-up at 5 pm">
                    </div>
                </div>
            </section>
        </div>

        {{-- ============================== RIGHT: money ============================== --}}
        <div class="xl:col-span-2">
            <div class="space-y-6 xl:sticky xl:top-6">

                <section class="card p-5">
                    <h2 class="mb-3 text-base font-semibold text-slate-900">Order total</h2>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Services</dt><dd class="tabular-nums">{{ khr($totals['subtotal']) }}</dd></div>
                        @if (\App\Support\Money::gt($totals['additional'], 0))
                            <div class="flex justify-between"><dt class="text-slate-500">Additional charges</dt><dd class="tabular-nums">+ {{ khr($totals['additional']) }}</dd></div>
                        @endif
                        @if (\App\Support\Money::gt($totals['discount'], 0))
                            <div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd class="tabular-nums text-rose-600">− {{ khr($totals['discount']) }}</dd></div>
                        @endif
                    </dl>
                    <div class="mt-3 flex items-baseline justify-between border-t border-slate-200 pt-3">
                        <span class="text-sm font-semibold text-slate-700">Total</span>
                        <span class="text-3xl font-bold tracking-tight text-slate-900 tabular-nums" data-testid="order-total">{{ khr($totals['total']) }}</span>
                    </div>
                    @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                </section>

                @if ($editing)
                    <section class="card p-5">
                        <h2 class="mb-2 text-base font-semibold text-slate-900">Payments</h2>
                        <p class="text-sm text-slate-600">Collected so far: <strong>{{ khr($this->paid) }}</strong>. Record, void or refund payments on the transaction page. The total cannot be lowered below the amount already paid.</p>
                    </section>
                @else
                    <section class="card p-5">
                        <h2 class="mb-1 text-base font-semibold text-slate-900">3 · Payment</h2>
                        <p class="mb-4 text-xs text-slate-500">Check the money has really arrived (in the drawer, or in the ABA app), then enter the amount and confirm.</p>

                        @if (count($payments) > 0)
                            <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                                @foreach ($payments as $i => $p)
                                    <li class="flex items-center gap-3 px-3 py-2.5" wire:key="pay-{{ $i }}">
                                        <x-icon name="circle-check" class="size-5 shrink-0 text-emerald-600" />
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-slate-900">{{ $p['name'] }} · {{ money($p['amount'], $p['currency']) }}</p>
                                            <p class="truncate text-xs text-slate-500">
                                                Applied {{ khr($p['credited']) }}@if (\App\Support\Money::gt($p['change'], 0)) · change {{ khr($p['change']) }}@endif @if ($p['reference'] !== '') · ref {{ $p['reference'] }}@endif
                                            </p>
                                        </div>
                                        <button type="button" wire:click="removePayment({{ $i }})" class="btn btn-ghost size-8 !p-0 text-slate-400 hover:text-rose-600" aria-label="Remove payment"><x-icon name="x" class="size-4" /></button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if (\App\Support\Money::isZero($balance) && $hasLines)
                            <p class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">Fully paid. Nothing left to collect.</p>
                        @else
                            <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Payment method">
                                @foreach ($this->methods as $m)
                                    <button type="button" role="radio" aria-checked="{{ $payMethod === $m->code ? 'true' : 'false' }}" wire:click="selectMethod('{{ $m->code }}')" wire:key="m-{{ $m->code }}"
                                        @class([
                                            'flex flex-col items-center gap-1 rounded-2xl border-2 px-2 py-3 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500',
                                            'border-teal-500 bg-teal-50 text-teal-800' => $payMethod === $m->code,
                                            'border-slate-200 bg-white text-slate-600 hover:border-teal-300' => $payMethod !== $m->code,
                                        ])>
                                        <x-icon :name="$m->code === 'aba_khqr' ? 'qr-code' : ($m->currency->value === 'USD' ? 'circle-dollar-sign' : 'banknote')" class="size-6" />
                                        <span class="text-sm font-bold leading-tight">{{ $m->name }}</span>
                                        <span class="text-xs opacity-70">{{ $m->currency->symbol() }} {{ $m->currency->value }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('payMethod') <p class="field-error">{{ $message }}</p> @enderror

                            @if ($method)
                                <div class="mt-4">
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="payAmount" class="label !mb-0">Amount received ({{ $method->currency->value }})</label>
                                        @if ($method->currency->value === 'KHR' && $hasLines && \App\Support\Money::gt($balance, 0))
                                            <button type="button" wire:click="fillBalance" class="text-xs font-semibold text-teal-700 hover:underline">Full balance {{ khr($balance) }}</button>
                                        @endif
                                    </div>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-lg font-semibold text-slate-400">{{ $method->currency->symbol() }}</span>
                                        <input id="payAmount" type="text" inputmode="decimal" autocomplete="off"
                                            wire:model.live.debounce.300ms="payAmount" wire:keydown.enter="addPayment"
                                            class="input !py-3.5 !pl-9 text-xl font-bold tabular-nums" placeholder="{{ $method->currency->value === 'USD' ? '0.00' : '0' }}">
                                    </div>
                                    @error('payAmount') <p class="field-error">{{ $message }}</p> @enderror

                                    @if ($preview)
                                        @if ($preview['error'])
                                            <p class="mt-2 text-xs text-rose-600">{{ $preview['error'] }}</p>
                                        @else
                                            <div class="mt-2 space-y-1 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                                @if ($method->currency->value === 'USD')
                                                    <p>= <strong>{{ khr($preview['amount_khr']) }}</strong> at ៛{{ number_format((float) $this->rate) }} per $1</p>
                                                @endif
                                                @if (\App\Support\Money::gt($preview['change_khr'], 0))
                                                    <p class="text-sm font-semibold text-amber-700">Give change: {{ khr($preview['change_khr']) }}</p>
                                                @endif
                                                <p>Applied to this order: <strong>{{ khr($preview['credited_khr']) }}</strong></p>
                                            </div>
                                        @endif
                                    @elseif ($method->currency->value === 'USD' && $hasLines && \App\Support\Money::gt($balance, 0))
                                        <p class="mt-2 text-xs text-slate-500">Balance {{ khr($balance) }} ≈ {{ usd(\App\Support\Money::fromKhr($balance, 'USD', $this->rate)) }} at ៛{{ number_format((float) $this->rate) }} per $1</p>
                                    @endif

                                    @if ($preview && ! $preview['error'] && \App\Support\Money::gt($preview['change_khr'], 0))
                                        <div class="mt-3">
                                            <label for="payChange" class="label">Change handed back (៛)</label>
                                            <input id="payChange" type="text" inputmode="numeric" wire:model.live.debounce.300ms="payChange" class="input" placeholder="{{ (int) $preview['change_khr'] }}">
                                            <p class="mt-1 text-xs text-slate-500">Leave as is unless you gave a different amount of change.</p>
                                            @error('payChange') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    @if ($method->code === 'aba_khqr')
                                        <div class="mt-3">
                                            <label for="payReference" class="label">ABA transaction ID <span class="font-normal text-slate-400">(optional, prevents duplicates)</span></label>
                                            <input id="payReference" type="text" wire:model.blur="payReference" class="input" maxlength="100" autocomplete="off" placeholder="From the ABA payment notification">
                                            @error('payReference') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    <button type="button" wire:click="addPayment" wire:loading.attr="disabled" wire:target="addPayment" class="btn btn-primary btn-lg mt-4 w-full">
                                        <x-icon name="check" class="size-5" /> Confirm payment received
                                    </button>
                                </div>
                            @endif
                        @endif
                    </section>
                @endif

                {{-- Balance + save --}}
                <section class="card p-5">
                    @if (! $editing)
                        <dl class="mb-4 space-y-1.5 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-500">Paid so far</dt><dd class="font-semibold tabular-nums">{{ khr($this->paid) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-500">Remaining balance</dt>
                                <dd @class(['font-bold tabular-nums', 'text-rose-600' => \App\Support\Money::gt($balance, 0) && $hasLines, 'text-emerald-600' => \App\Support\Money::isZero($balance) && $hasLines])>{{ khr($balance) }}</dd></div>
                        </dl>
                    @endif

                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled(! $hasLines) class="btn btn-primary btn-lg w-full">
                        <x-icon name="save" class="size-5" />
                        <span wire:loading.remove wire:target="save">
                            @if ($editing) Save changes
                            @elseif (count($payments) === 0 && $hasLines) Save transaction (unpaid)
                            @elseif (\App\Support\Money::gt($balance, 0)) Save transaction ({{ khr($balance) }} unpaid)
                            @else Save transaction @endif
                        </span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </button>
                    @if (! $hasLines)
                        <p class="mt-2 text-center text-xs text-slate-400">Add a service to enable saving.</p>
                    @endif
                </section>
            </div>
        </div>
    </div>
</div>
