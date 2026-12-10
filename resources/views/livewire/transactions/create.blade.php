@php
    $editing = (bool) $transaction;
    $method = $this->activeMethod();
    $totals = $this->totals;
    $balance = $this->balance;
    $hasLines = count($lines) > 0;
    $preview = $this->preview;
    $t = fn (string $text, array $replace = []) => $this->t($text, $replace);
@endphp
<div lang="{{ $lang }}" @if ($lang === 'km') style="font-family: 'Kantumruy Pro', 'Khmer OS Siemreap', 'Khmer UI', 'Leelawadee UI', ui-sans-serif, system-ui, sans-serif" @endif>
    <x-page-header
        :title="$editing ? $t('Edit :code', ['code' => $transaction->code]) : $t('New Transaction')"
        :subtitle="$editing ? $t('Correct customer details, services or discount. Every change is recorded in the audit log.') : $t(':date · date and time are recorded automatically', ['date' => now()->format('j/m/Y')])"
    >
        <x-slot:actions>
            {{-- Language for this page only --}}
            <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1" role="radiogroup" aria-label="Language / ភាសា">
                @foreach (['en' => 'English', 'km' => 'ខ្មែរ'] as $code => $name)
                    <button type="button" wire:click="setLang('{{ $code }}')" role="radio" aria-checked="{{ $lang === $code ? 'true' : 'false' }}" wire:key="lang-{{ $code }}"
                        @class([
                            'rounded-lg px-3 py-1.5 text-sm font-semibold transition',
                            'bg-teal-600 text-white' => $lang === $code,
                            'text-slate-600 hover:bg-slate-100' => $lang !== $code,
                        ])>{{ $name }}</button>
                @endforeach
            </div>
            @if ($editing)
                <a href="{{ route('transactions.show', $transaction->code) }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> {{ $t('Back to transaction') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-5">

        {{-- ============================== LEFT: what was washed ============================== --}}
        <div class="space-y-6 xl:col-span-3">

            <section class="card p-5">
                <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="user" class="size-5 text-teal-600" /> {{ $t('Customer') }} <span class="text-sm font-normal text-slate-500">{{ $t('(optional, walk-ins welcome)') }}</span></h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="customerName" class="label">{{ $t('Name') }}</label>
                        <input id="customerName" type="text" wire:model.blur="customerName" class="input" placeholder="{{ $t('Walk-in customer') }}" autocomplete="off" maxlength="120">
                    </div>
                    <div>
                        <label for="customerPhone" class="label">{{ $t('Phone') }}</label>
                        <input id="customerPhone" type="tel" wire:model.blur="customerPhone" class="input" placeholder="{{ $t('e.g. 012 345 678') }}" autocomplete="off" maxlength="30">
                    </div>
                </div>
            </section>

            <section class="card p-5">
                <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="washing-machine" class="size-5 text-teal-600" /> 1 · {{ $t('Choose the service') }}</h2>

                @if ($this->services->isEmpty())
                    <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">{{ $t('No services are set up yet. An admin can add them under Services & Pricing.') }}</p>
                @else
                    @php
                        $menu = $this->serviceMenu;
                        $dryer = $this->defaultDryer();
                        $types = [
                            'wash' => [$t('Wash'), 'washing-machine', $t('Choose 15 kg or 20 kg')],
                            'dry' => [$t('Dry'), 'wind', $t('Enter minutes')],
                            'wash_dry' => [$t('Wash + Dry'), 'washing-machine', $t('Wash, then dry by minutes')],
                        ];
                        $typeLabel = $types[$serviceType][0] ?? '';
                        $tile = 'relative flex flex-col items-start gap-1 rounded-2xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500';
                        $idle = 'border-slate-200 bg-white hover:border-teal-300 hover:bg-teal-50/40';
                        $active = 'border-teal-500 bg-teal-50';
                    @endphp

                    {{-- Step 1: Wash | Dry | Wash + Dry --}}
                    <div class="grid grid-cols-3 gap-3" role="radiogroup" aria-label="{{ $t('Service type') }}">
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
                                <button type="button" wire:click="pickerBack" class="btn btn-ghost size-8 !p-0" aria-label="{{ $t('Back') }}"><x-icon name="arrow-left" class="size-4" /></button>
                                <p class="text-sm font-semibold text-slate-700">
                                    {{ $typeLabel }}@if ($washSize !== '') · {{ $washSize }} {{ $t('kg') }} @endif
                                </p>
                            </div>

                            @if ($serviceType === 'dry')
                                {{-- Dry: type the minutes, the price is worked out --}}
                                @if (! $dryer)
                                    <p class="text-sm text-amber-800">{{ $t('No dryer service is set up. An admin can add one under Services & Pricing.') }}</p>
                                @else
                                    @include('livewire.transactions.partials.dry-minutes')
                                @endif
                            @elseif ($washSize === '')
                                {{-- Wash / Wash + Dry, step 2: machine size --}}
                                @if (empty($menu['wash']))
                                    <p class="text-sm text-amber-800">{{ $t('No washing prices are set up. An admin can add them under Services & Pricing.') }}</p>
                                @else
                                    <div class="grid grid-cols-2 gap-3">
                                        @foreach ($menu['wash'] as $kg => $byTemp)
                                            <button type="button" wire:click="chooseSize('{{ $kg }}')" wire:key="size-{{ $kg }}" @class([$tile, 'items-center text-center', $idle])>
                                                <x-icon name="washing-machine" class="size-7 text-teal-600" />
                                                <span class="mt-1 text-2xl font-bold text-slate-900">{{ $kg }} {{ $t('kg') }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            @else
                                {{-- Wash / Wash + Dry, step 3: (drying minutes, then) water temperature --}}
                                @if ($serviceType === 'wash_dry')
                                    @if ($dryer)
                                        <div class="mb-4">@include('livewire.transactions.partials.dry-minutes')</div>
                                    @else
                                        <p class="mb-3 text-sm text-amber-800">{{ $t('No dryer service is set up, so only the wash will be added.') }}</p>
                                    @endif
                                @endif
                                <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">{{ $t('Water temperature') }}</p>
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
                                            <span class="mt-1 text-base font-semibold text-slate-900">{{ $t(\App\Livewire\Transactions\Create::TEMPERATURES[$temp]) }}</span>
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
                        <p class="mb-2 mt-5 text-xs font-medium uppercase tracking-wide text-slate-500">{{ $t('Other services') }}</p>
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
                                <span class="mt-1 text-base font-semibold text-slate-900">{{ $this->serviceName($service) }}</span>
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
                    <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-icon name="list-checks" class="size-5 text-teal-600" /> 2 · {{ $t('Quantity') }}</h2>
                </div>

                @if (! $hasLines)
                    <p class="px-5 pb-6 pt-3 text-sm text-slate-500">{{ $t('Tap a service above to add it. Tap again to add one more load. Drying is entered in minutes.') }}</p>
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
                                    <p class="font-semibold text-slate-900">{{ $this->serviceName($svc) }}</p>
                                    <p class="text-xs text-slate-500">{{ khr($unit) }} {{ $isDryer ? $t('per :n minutes', ['n' => \App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES]) : $t('each') }}</p>
                                </div>
                                <div class="flex items-center gap-1">
                                    <button type="button" wire:click="decrement({{ $i }})" class="btn btn-secondary size-10 !p-0" aria-label="{{ $isDryer ? $t('5 minutes less') : $t('One less') }}"><x-icon name="minus" class="size-4" /></button>
                                    @if ($isDryer)
                                        <span class="w-20 text-center text-base font-semibold tabular-nums text-slate-900" data-testid="dry-line-minutes">{{ \App\Support\Money::isNumeric($line['quantity']) ? (int) round((float) $line['quantity'] * \App\Livewire\Transactions\Create::DRY_CYCLE_MINUTES) : '' }} {{ $t('min') }}</span>
                                    @else
                                        <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" class="input w-20 text-center text-base font-semibold" aria-label="{{ $t('Quantity') }}">
                                    @endif
                                    <button type="button" wire:click="increment({{ $i }})" class="btn btn-secondary size-10 !p-0" aria-label="{{ $isDryer ? $t('5 minutes more') : $t('One more') }}"><x-icon name="plus" class="size-4" /></button>
                                </div>
                                <p class="w-28 text-right font-semibold tabular-nums text-slate-900">{{ khr($sub) }}</p>
                                <button type="button" wire:click="removeLine({{ $i }})" class="btn btn-ghost size-9 !p-0 text-slate-400 hover:text-rose-600" aria-label="{{ $t('Remove') }}"><x-icon name="x" class="size-4" /></button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="grid gap-4 border-t border-slate-100 bg-slate-50/60 p-5 sm:grid-cols-2">
                    <div>
                        <label for="discountPercent" class="label">{{ $t('Discount') }} <span class="font-normal text-slate-400">{{ $t('(%, optional)') }}</span></label>
                        <div class="relative">
                            <input id="discountPercent" type="text" inputmode="decimal" wire:model.live.debounce.400ms="discountPercent" class="input pr-9" placeholder="0" maxlength="6" autocomplete="off">
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm font-semibold text-slate-400">%</span>
                        </div>
                        @error('discountPercent') <p class="field-error">{{ $message }}</p> @enderror
                        @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="notes" class="label">{{ $t('Note') }} <span class="font-normal text-slate-400">{{ $t('(optional)') }}</span></label>
                        <input id="notes" type="text" wire:model.blur="notes" class="input" maxlength="500" placeholder="{{ $t('e.g. delicate clothes, pick-up at 5 pm') }}">
                    </div>
                </div>
            </section>
        </div>

        {{-- ============================== RIGHT: money ============================== --}}
        <div class="xl:col-span-2">
            <div class="space-y-6 xl:sticky xl:top-6">

                <section class="card p-5">
                    <h2 class="mb-3 text-base font-semibold text-slate-900">{{ $t('Order total') }}</h2>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Services') }}</dt><dd class="tabular-nums">{{ khr($totals['subtotal']) }}</dd></div>
                        @if (\App\Support\Money::gt($totals['additional'], 0))
                            <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Additional charges') }}</dt><dd class="tabular-nums">+ {{ khr($totals['additional']) }}</dd></div>
                        @endif
                        @if (\App\Support\Money::gt($totals['discount'], 0))
                            <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Discount') }} ({{ trim($discountPercent) }}%)</dt><dd class="tabular-nums text-rose-600">− {{ khr($totals['discount']) }}</dd></div>
                        @endif
                    </dl>
                    <div class="mt-3 flex items-baseline justify-between border-t border-slate-200 pt-3">
                        <span class="text-sm font-semibold text-slate-700">{{ $t('Total') }}</span>
                        <span class="text-3xl font-bold tracking-tight text-slate-900 tabular-nums" data-testid="order-total">{{ khr($totals['total']) }}</span>
                    </div>
                    @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                </section>

                @if ($editing)
                    <section class="card p-5">
                        <h2 class="mb-2 text-base font-semibold text-slate-900">{{ $t('Payments') }}</h2>
                        <p class="text-sm text-slate-600">{{ $t('Collected so far:') }} <strong>{{ khr($this->paid) }}</strong>. {{ $t('Record, void or refund payments on the transaction page. The total cannot be lowered below the amount already paid.') }}</p>
                    </section>
                @else
                    <section class="card p-5">
                        <h2 class="mb-1 text-base font-semibold text-slate-900">3 · {{ $t('Payment') }}</h2>
                        <p class="mb-4 text-xs text-slate-500">{{ $t('Check the money has really arrived (in the drawer, or in the ABA app), then enter the amount and confirm. Confirming saves the transaction.') }}</p>

                        @if (count($payments) > 0)
                            <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                                @foreach ($payments as $i => $p)
                                    <li class="flex items-center gap-3 px-3 py-2.5" wire:key="pay-{{ $i }}">
                                        <x-icon name="circle-check" class="size-5 shrink-0 text-emerald-600" />
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-slate-900">{{ $t($p['name']) }} · {{ money($p['amount'], $p['currency']) }}</p>
                                            <p class="truncate text-xs text-slate-500">
                                                {{ $t('Applied') }} {{ khr($p['credited']) }}@if (\App\Support\Money::gt($p['change'], 0)) · {{ $t('change') }} {{ khr($p['change']) }}@endif @if ($p['reference'] !== '') · {{ $t('ref') }} {{ $p['reference'] }}@endif
                                            </p>
                                        </div>
                                        <button type="button" wire:click="removePayment({{ $i }})" class="btn btn-ghost size-8 !p-0 text-slate-400 hover:text-rose-600" aria-label="{{ $t('Remove payment') }}"><x-icon name="x" class="size-4" /></button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if (\App\Support\Money::isZero($balance) && $hasLines)
                            <p class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ $t('Nothing to collect (100% discount).') }}</p>
                            <button type="button" wire:click="addPayment" wire:loading.attr="disabled" wire:target="addPayment" class="btn btn-primary btn-lg mt-4 w-full">
                                <x-icon name="check" class="size-5" /> {{ $t('Confirm and save') }}
                            </button>
                            @error('discountPercent') <p class="field-error">{{ $message }}</p> @enderror
                        @else
                            <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="{{ $t('Payment method') }}">
                                @foreach ($this->methods as $m)
                                    <button type="button" role="radio" aria-checked="{{ $payMethod === $m->code ? 'true' : 'false' }}" wire:click="selectMethod('{{ $m->code }}')" wire:key="m-{{ $m->code }}"
                                        @class([
                                            'flex flex-col items-center gap-1 rounded-2xl border-2 px-2 py-3 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500',
                                            'border-teal-500 bg-teal-50 text-teal-800' => $payMethod === $m->code,
                                            'border-slate-200 bg-white text-slate-600 hover:border-teal-300' => $payMethod !== $m->code,
                                        ])>
                                        <x-icon :name="$m->code === 'aba_khqr' ? 'qr-code' : ($m->currency->value === 'USD' ? 'circle-dollar-sign' : 'banknote')" class="size-6" />
                                        <span class="text-sm font-bold leading-tight">{{ $t($m->name) }}</span>
                                        <span class="text-xs opacity-70">{{ $m->currency->symbol() }} {{ $m->currency->value }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('payMethod') <p class="field-error">{{ $message }}</p> @enderror

                            @if ($method)
                                <div class="mt-4">
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="payAmount" class="label !mb-0">{{ $t('Amount received (:currency)', ['currency' => $method->currency->value]) }}</label>
                                        @if ($method->currency->value === 'KHR' && $hasLines && \App\Support\Money::gt($balance, 0))
                                            <button type="button" wire:click="fillBalance" class="text-xs font-semibold text-teal-700 hover:underline">{{ $t('Full balance') }} {{ khr($balance) }}</button>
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
                                                    <p>= <strong>{{ khr($preview['amount_khr']) }}</strong> {{ $t('at ៛:rate per $1', ['rate' => number_format((float) $this->rate)]) }}</p>
                                                @endif
                                                @if (\App\Support\Money::gt($preview['change_khr'], 0))
                                                    <p class="text-sm font-semibold text-amber-700">{{ $t('Give change:') }} {{ khr($preview['change_khr']) }}</p>
                                                @endif
                                                <p>{{ $t('Applied to this order:') }} <strong>{{ khr($preview['credited_khr']) }}</strong></p>
                                            </div>
                                        @endif
                                    @elseif ($method->currency->value === 'USD' && $hasLines && \App\Support\Money::gt($balance, 0))
                                        <p class="mt-2 text-xs text-slate-500">{{ $t('Balance') }} {{ khr($balance) }} ≈ {{ usd(\App\Support\Money::fromKhr($balance, 'USD', $this->rate)) }} {{ $t('at ៛:rate per $1', ['rate' => number_format((float) $this->rate)]) }}</p>
                                    @endif

                                    @if ($preview && ! $preview['error'] && \App\Support\Money::gt($preview['change_khr'], 0))
                                        <div class="mt-3">
                                            <label for="payChange" class="label">{{ $t('Change handed back (៛)') }}</label>
                                            <input id="payChange" type="text" inputmode="numeric" wire:model.live.debounce.300ms="payChange" class="input" placeholder="{{ (int) $preview['change_khr'] }}">
                                            <p class="mt-1 text-xs text-slate-500">{{ $t('Leave as is unless you gave a different amount of change.') }}</p>
                                            @error('payChange') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    @if ($method->code === 'aba_khqr')
                                        <div class="mt-3">
                                            <label for="payReference" class="label">{{ $t('ABA transaction ID') }} <span class="font-normal text-slate-400">{{ $t('(optional, prevents duplicates)') }}</span></label>
                                            <input id="payReference" type="text" wire:model.blur="payReference" class="input" maxlength="100" autocomplete="off" placeholder="{{ $t('From the ABA payment notification') }}">
                                            @error('payReference') <p class="field-error">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    <button type="button" wire:click="addPayment" wire:loading.attr="disabled" wire:target="addPayment" class="btn btn-primary btn-lg mt-4 w-full">
                                        <x-icon name="check" class="size-5" /> {{ $t('Confirm payment received') }}
                                    </button>
                                </div>
                            @endif
                        @endif
                    </section>
                @endif

                {{-- Save button: only when an admin is editing. New orders are saved by "Confirm payment received". --}}
                @if ($editing)
                    <section class="card p-5">
                        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled(! $hasLines) class="btn btn-primary btn-lg w-full">
                            <x-icon name="save" class="size-5" />
                            <span wire:loading.remove wire:target="save">{{ $t('Save changes') }}</span>
                            <span wire:loading wire:target="save">{{ $t('Saving…') }}</span>
                        </button>
                    </section>
                @endif
            </div>
        </div>
    </div>
</div>
