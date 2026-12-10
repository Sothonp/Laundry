@php
    use App\Support\Money;
    $t = $transaction;
    $isAdmin = auth()->user()->isAdmin();
    $balance = $t->balanceKhr();
    $method = $this->activeMethod();
    $preview = $this->preview;
    $canPay = ! $t->isCancelled() && Money::gt($balance, 0);
@endphp
<div>
    <x-page-header :title="$t->code" :subtitle="'Created '.$t->transacted_at->format('l, j F Y').' at '.$t->transacted_at->format('h:i A')">
        <x-slot:actions>
            <a href="{{ route('transactions.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> All transactions</a>
            <a href="{{ route('receipts.show', $t->code) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Receipt</a>
            <a href="{{ route('receipts.pdf', $t->code) }}" class="btn btn-secondary"><x-icon name="file-down" class="size-4" /> PDF</a>
            @can('update', $t)
                <a href="{{ route('transactions.edit', $t->code) }}" class="btn btn-secondary"><x-icon name="pencil" class="size-4" /> Edit</a>
            @endcan
            @can('cancel', $t)
                <button type="button" wire:click="openModal('cancel')" class="btn btn-danger"><x-icon name="ban" class="size-4" /> Cancel order</button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($t->isCancelled())
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
            <p class="font-semibold">This order was cancelled on {{ $t->cancelled_at->format('j M Y, h:i A') }} by {{ $t->canceller?->name }}.</p>
            <p class="mt-1">Reason: {{ $t->cancel_reason }}</p>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">

            {{-- Order --}}
            <section class="card overflow-hidden">
                <div class="grid gap-4 p-5 sm:grid-cols-3">
                    <div><p class="stat-label">Customer</p><p class="mt-1 font-semibold text-slate-900">{{ $t->customer?->displayName() ?? 'Walk-in' }}</p>@if ($t->customer?->phone && $t->customer?->name)<p class="text-sm text-slate-500">{{ $t->customer->phone }}</p>@endif</div>
                    <div><p class="stat-label">Date &amp; time</p><p class="mt-1 font-semibold text-slate-900">{{ $t->transacted_at->format('j M Y') }}</p><p class="text-sm text-slate-500">{{ $t->transacted_at->format('l, h:i A') }}</p></div>
                    <div><p class="stat-label">Recorded by</p><p class="mt-1 font-semibold text-slate-900">{{ $t->creator?->name }}</p></div>
                </div>

                <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                    <thead class="bg-slate-50"><tr><th class="th">Service</th><th class="th text-right">Qty</th><th class="th text-right">Unit price</th><th class="th text-right">Subtotal</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($t->items as $item)
                            <tr><td class="td font-medium text-slate-900">{{ $item->service_name }}</td><td class="td text-right tabular-nums">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td><td class="td text-right tabular-nums">{{ khr($item->unit_price_khr) }}</td><td class="td text-right tabular-nums">{{ khr($item->subtotal_khr) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>

                <dl class="space-y-1.5 border-t border-slate-200 bg-slate-50/60 p-5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Services</dt><dd class="tabular-nums">{{ khr($t->subtotal_khr) }}</dd></div>
                    @if (Money::gt($t->additional_charge_khr, 0))<div class="flex justify-between"><dt class="text-slate-500">Additional charges</dt><dd class="tabular-nums">+ {{ khr($t->additional_charge_khr) }}</dd></div>@endif
                    @if (Money::gt($t->discount_khr, 0))<div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd class="tabular-nums text-rose-600">− {{ khr($t->discount_khr) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base"><dt class="font-semibold text-slate-800">Total</dt><dd class="font-bold tabular-nums text-slate-900">{{ khr($t->total_khr) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="font-semibold tabular-nums">{{ khr($t->paid_khr) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Balance</dt><dd @class(['font-bold tabular-nums', 'text-rose-600' => Money::gt($balance, 0), 'text-emerald-600' => Money::isZero($balance)])>{{ khr($balance) }}</dd></div>
                    @if ($t->notes)<p class="border-t border-slate-200 pt-2 text-slate-600"><span class="font-medium">Note:</span> {{ $t->notes }}</p>@endif
                </dl>
            </section>

            {{-- Payments --}}
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Payments</h2>
                    @unless ($t->isCancelled())<x-badge :color="$t->payment_status->color()">{{ $t->payment_status->label() }}</x-badge>@endunless
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                        <thead class="bg-slate-50"><tr><th class="th">Payment</th><th class="th">Received</th><th class="th">Method</th><th class="th text-right">Amount</th><th class="th text-right">Applied</th><th class="th">Status</th>@if ($isAdmin)<th class="th"></th>@endif</tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($t->payments as $p)
                                <tr wire:key="p-{{ $p->id }}" @class(['opacity-60' => ! $p->isConfirmed()])>
                                    <td class="td whitespace-nowrap font-medium">{{ $p->code }}<span class="block text-xs text-slate-400">by {{ $p->recorder?->name }}</span></td>
                                    <td class="td whitespace-nowrap">{{ $p->paid_at->format('j M Y') }}<span class="block text-xs text-slate-400">{{ $p->paid_at->format('h:i A') }}</span></td>
                                    <td class="td">{{ $p->method?->name }}@if ($p->reference)<span class="block text-xs text-slate-400">ref {{ $p->reference }}</span>@endif</td>
                                    <td class="td whitespace-nowrap text-right font-semibold tabular-nums">{{ money($p->amount, $p->currency) }}@if ($p->currency->value === 'USD')<span class="block text-xs font-normal text-slate-400">≈ {{ khr($p->amount_khr) }} @ {{ number_format((float) $p->exchange_rate) }}</span>@endif</td>
                                    <td class="td whitespace-nowrap text-right tabular-nums">{{ khr($p->credited_khr) }}@if (Money::gt($p->change_khr, 0))<span class="block text-xs text-slate-400">change {{ khr($p->change_khr) }}</span>@endif</td>
                                    <td class="td whitespace-nowrap">
                                        <x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge>
                                        @if ($p->status === \App\Enums\PaymentStatus::Voided)<span class="block text-xs text-slate-400" title="{{ $p->void_reason }}">{{ \Illuminate\Support\Str::limit($p->void_reason, 28) }}</span>@endif
                                        @if ($p->status === \App\Enums\PaymentStatus::Refunded)<span class="block text-xs text-slate-400" title="{{ $p->refund_reason }}">{{ money($p->refunded_amount, $p->currency) }} back · {{ $p->refunded_at->format('j M') }}</span>@endif
                                    </td>
                                    @if ($isAdmin)
                                        <td class="td whitespace-nowrap text-right">
                                            @can('refund', $p)<button type="button" wire:click="openModal('refund', {{ $p->id }})" class="btn btn-ghost btn-sm">Refund</button>@endcan
                                            @can('void', $p)<button type="button" wire:click="openModal('void', {{ $p->id }})" class="btn btn-ghost btn-sm text-rose-600">Void</button>@endcan
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $isAdmin ? 7 : 6 }}" class="px-4 py-8 text-center text-sm text-slate-500">No payments recorded yet. Nothing has been collected for this order.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($isAdmin && $this->history->isNotEmpty())
                <section class="card p-5">
                    <h2 class="mb-3 text-base font-semibold text-slate-900">Change history</h2>
                    <ol class="space-y-3">
                        @foreach ($this->history as $log)
                            <li class="flex gap-3 text-sm" wire:key="log-{{ $log->id }}">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-teal-500"></span>
                                <div>
                                    <p class="text-slate-800">{{ $log->description }}</p>
                                    <p class="text-xs text-slate-400">{{ $log->created_at->format('j M Y, h:i A') }} · {{ $log->user?->name ?? 'System' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        {{-- Record a payment --}}
        <div class="lg:col-span-1">
            @if ($canPay)
                <section class="card p-5 lg:sticky lg:top-6">
                    <h2 class="mb-1 text-base font-semibold text-slate-900">Record a payment</h2>
                    <p class="mb-4 text-sm text-slate-500">Balance due: <strong class="text-rose-600">{{ khr($balance) }}</strong>. The payment counts as income today, the day it is received.</p>

                    <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Payment method">
                        @foreach ($this->methods as $m)
                            <button type="button" role="radio" aria-checked="{{ $payMethod === $m->code ? 'true' : 'false' }}" wire:click="selectMethod('{{ $m->code }}')" wire:key="pm-{{ $m->code }}"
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
                                @if ($method->currency->value === 'KHR')
                                    <button type="button" wire:click="fillBalance" class="text-xs font-semibold text-teal-700 hover:underline">Full balance</button>
                                @endif
                            </div>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-lg font-semibold text-slate-400">{{ $method->currency->symbol() }}</span>
                                <input id="payAmount" type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.300ms="payAmount" wire:keydown.enter="recordPayment"
                                    class="input !py-3.5 !pl-9 text-xl font-bold tabular-nums" placeholder="{{ $method->currency->value === 'USD' ? '0.00' : '0' }}">
                            </div>
                            @error('payAmount') <p class="field-error">{{ $message }}</p> @enderror

                            @if ($preview)
                                @if ($preview['error'])
                                    <p class="mt-2 text-xs text-rose-600">{{ $preview['error'] }}</p>
                                @else
                                    <div class="mt-2 space-y-1 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                        @if ($method->currency->value === 'USD')<p>= <strong>{{ khr($preview['amount_khr']) }}</strong> at ៛{{ number_format((float) $this->rate) }} per $1</p>@endif
                                        @if (Money::gt($preview['change_khr'], 0))<p class="text-sm font-semibold text-amber-700">Give change: {{ khr($preview['change_khr']) }}</p>@endif
                                        <p>Applied to this order: <strong>{{ khr($preview['credited_khr']) }}</strong></p>
                                    </div>
                                @endif
                            @endif

                            @if ($preview && ! $preview['error'] && Money::gt($preview['change_khr'], 0))
                                <div class="mt-3">
                                    <label for="payChange" class="label">Change handed back (៛)</label>
                                    <input id="payChange" type="text" inputmode="numeric" wire:model.live.debounce.300ms="payChange" class="input" placeholder="{{ (int) $preview['change_khr'] }}">
                                    @error('payChange') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            @if ($method->code === 'aba_khqr')
                                <div class="mt-3">
                                    <label for="payReference" class="label">ABA transaction ID <span class="font-normal text-slate-400">(optional)</span></label>
                                    <input id="payReference" type="text" wire:model.blur="payReference" class="input" maxlength="100" autocomplete="off">
                                    @error('payReference') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <button type="button" wire:click="recordPayment" wire:loading.attr="disabled" wire:target="recordPayment" class="btn btn-primary btn-lg mt-4 w-full">
                                <x-icon name="check" class="size-5" /> Confirm payment received
                            </button>
                        </div>
                    @endif
                </section>
            @elseif (! $t->isCancelled())
                <section class="card p-5 text-center">
                    <x-icon name="circle-check" class="mx-auto size-10 text-emerald-500" />
                    <p class="mt-2 font-semibold text-slate-900">Fully paid</p>
                    <p class="text-sm text-slate-500">Nothing left to collect.</p>
                </section>
            @endif
        </div>
    </div>

    {{-- Cancel / void / refund dialog --}}
    @if ($modal)
        <div class="fixed inset-0 z-[70] flex items-end justify-center bg-slate-900/50 p-4 sm:items-center" role="dialog" aria-modal="true">
            <div class="card w-full max-w-md p-6 shadow-xl" @click.outside="$wire.closeModal()">
                @php $target = $modalPaymentId ? $t->payments->firstWhere('id', $modalPaymentId) : null; @endphp
                <h3 class="text-lg font-bold text-slate-900">
                    @if ($modal === 'cancel') Cancel {{ $t->code }}?
                    @elseif ($modal === 'void') Void payment {{ $target?->code }}?
                    @else Refund payment {{ $target?->code }}? @endif
                </h3>
                <p class="mt-2 text-sm text-slate-600">
                    @if ($modal === 'cancel')
                        The order stays on record as cancelled and is excluded from sales. This cannot be undone.
                    @elseif ($modal === 'void')
                        Use this only if the payment was entered by mistake. It will not count as income, but stays visible here and in the audit log.
                    @else
                        Use this when you gave the money back to the customer. The original payment still counts on {{ $target?->paid_at->format('j M') }}; the refund is deducted today.
                    @endif
                </p>

                @if ($modal === 'cancel' && $t->payments->where('status', \App\Enums\PaymentStatus::Confirmed)->isNotEmpty())
                    <label class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                        <input type="checkbox" wire:model="refundPayments" class="mt-0.5 size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500">
                        <span>I have refunded the {{ khr($t->paid_khr) }} collected for this order back to the customer.</span>
                    </label>
                    @error('refundPayments') <p class="field-error">{{ $message }}</p> @enderror
                @endif

                <div class="mt-4">
                    <label for="reason" class="label">Reason (required)</label>
                    <input id="reason" type="text" wire:model="reason" wire:keydown.enter="confirmModal" class="input" maxlength="255" autofocus placeholder="e.g. customer changed their mind">
                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModal" class="btn btn-secondary">Keep it</button>
                    <button type="button" wire:click="confirmModal" wire:loading.attr="disabled" wire:target="confirmModal" class="btn btn-danger">
                        @if ($modal === 'cancel') Cancel order @elseif ($modal === 'void') Void payment @else Refund payment @endif
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
