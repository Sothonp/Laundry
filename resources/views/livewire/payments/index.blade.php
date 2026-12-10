@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Payment History" :subtitle="$this->rangeLabel().' · by the day each payment was received'" />

    <div class="card mb-5 p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <label for="search" class="label">Search</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                    <input id="search" type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Transaction ID, payment ID, customer or reference">
                </div>
            </div>
            <div>
                <label for="range" class="label">Date received</label>
                <select id="range" wire:model.live="range" class="input">
                    @foreach ($this->rangeOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="method" class="label">Payment method</label>
                <select id="method" wire:model.live="method" class="input">
                    <option value="">All methods</option>
                    @foreach ($methods as $m)<option value="{{ $m->code }}">{{ $m->name }}</option>@endforeach
                </select>
            </div>
            @if ($range === 'custom')
                <div><label for="from" class="label">From</label><input id="from" type="date" wire:model.live="from" class="input"></div>
                <div><label for="to" class="label">To</label><input id="to" type="date" wire:model.live="to" class="input"></div>
            @endif
            <div>
                <label for="status" class="label">Payment status</label>
                <select id="status" wire:model.live="status" class="input">
                    <option value="">Any status</option>
                    @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="clearFilters" class="btn btn-secondary w-full"><x-icon name="rotate-ccw" class="size-4" /> Reset</button>
            </div>
        </div>
    </div>

    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        <x-stat label="KHR received (shown)" :value="khr($totals->get('KHR')->amount ?? 0)" :sub="($totals->get('KHR')->n ?? 0).' payments · KHR cash + ABA'" icon="banknote" />
        <x-stat label="USD received (shown)" :value="usd($totals->get('USD')->amount ?? 0)" :sub="($totals->get('USD')->n ?? 0).' payments'" icon="circle-dollar-sign" tone="amber" />
        <x-stat label="Matching payments" :value="number_format($payments->total())" sub="including voided and refunded rows" icon="list-checks" tone="slate" />
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="th">Payment ID</th><th class="th">Transaction</th><th class="th">Customer</th><th class="th">Method</th><th class="th">Currency</th>
                        <th class="th text-right">Amount</th><th class="th">Date</th><th class="th">Time</th><th class="th">Employee</th><th class="th">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $p)
                        <tr wire:key="pay-{{ $p->id }}" @class(['hover:bg-slate-50', 'opacity-60' => ! $p->isConfirmed()])>
                            <td class="td whitespace-nowrap font-medium">{{ $p->code }}</td>
                            <td class="td whitespace-nowrap"><a href="{{ route('transactions.show', $p->transaction->code) }}" class="font-medium text-teal-700 hover:underline">{{ $p->transaction->code }}</a></td>
                            <td class="td">{{ $p->transaction->customer?->displayName() ?? 'Walk-in' }}</td>
                            <td class="td whitespace-nowrap">{{ $p->method?->name }}@if ($p->reference)<span class="block text-xs text-slate-400">ref {{ $p->reference }}</span>@endif</td>
                            <td class="td">{{ $p->currency->value }}</td>
                            <td class="td whitespace-nowrap text-right font-semibold tabular-nums">{{ money($p->amount, $p->currency) }}@if (Money::gt($p->change_khr, 0))<span class="block text-xs font-normal text-slate-400">change {{ khr($p->change_khr) }}</span>@endif</td>
                            <td class="td whitespace-nowrap">{{ $p->paid_at->format('j M Y') }}</td>
                            <td class="td whitespace-nowrap">{{ $p->paid_at->format('h:i A') }}</td>
                            <td class="td whitespace-nowrap text-slate-500">{{ $p->recorder?->name }}</td>
                            <td class="td whitespace-nowrap"><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge>@if ($p->status === \App\Enums\PaymentStatus::Refunded)<span class="block text-xs text-slate-400">refunded {{ $p->refunded_at->format('j M') }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-4 py-12 text-center text-sm text-slate-500">No payments match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($payments->hasPages())<div class="border-t border-slate-200 px-4 py-3">{{ $payments->links() }}</div>@endif
    </div>
</div>
