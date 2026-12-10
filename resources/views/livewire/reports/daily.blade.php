@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Daily Report" :subtitle="$data['label'].' · income counted on the day payment was received'">
        <x-slot:actions>
            <button type="button" wire:click="previous" class="btn btn-secondary" aria-label="Previous day"><x-icon name="chevron-left" class="size-4" /></button>
            <input type="date" wire:model.live="date" class="input w-44" aria-label="Report date">
            <button type="button" wire:click="next" class="btn btn-secondary" aria-label="Next day"><x-icon name="chevron-right" class="size-4" /></button>
            <button type="button" wire:click="today" class="btn btn-secondary">Today</button>
            <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Print</button>
            <a href="{{ route('reports.daily.pdf', ['date' => $date]) }}" class="btn btn-primary"><x-icon name="file-down" class="size-4" /> PDF</a>
        </x-slot:actions>
    </x-page-header>

    @include('livewire.reports._summary', ['data' => $data])

    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        <section class="card p-5 lg:col-span-2">
            <h3 class="font-semibold text-slate-900">Daily income <span class="text-sm font-normal text-slate-500">· 14 days up to this date</span></h3>
            <p class="mb-3 text-xs text-slate-500">By payment method, valued in KHR.</p>
            <x-chart path="charts.trend" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Payment methods <span class="text-sm font-normal text-slate-500">· this day</span></h3>
            <p class="mb-3 text-xs text-slate-500">Share of the day's revenue.</p>
            @if (Money::isZero($data['report']['income_khr']) && $data['report']['payments_count'] === 0)
                <p class="py-16 text-center text-sm text-slate-400">No payments on this day.</p>
            @else
                <x-chart path="charts.methods" />
            @endif
        </section>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @include('livewire.reports._categories', ['data' => $data])
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Expenses by category</h3>
            @if ($data['report']['expenses']['count'])<x-chart path="charts.categories" height="h-56" class="mt-3" />@else<p class="py-12 text-center text-sm text-slate-400">No expenses on this day.</p>@endif
        </section>
    </div>

    {{-- The day's paperwork, for checking against the drawer --}}
    <section class="card mt-5 overflow-hidden">
        <h3 class="px-5 pt-5 font-semibold text-slate-900">Payments received ({{ $payments->count() }})</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">Time</th><th class="th">Payment</th><th class="th">Transaction</th><th class="th">Customer</th><th class="th">Method</th><th class="th text-right">Amount</th><th class="th">Status</th><th class="th">By</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $p)
                        <tr @class(['opacity-60' => ! $p->isConfirmed() && $p->status !== \App\Enums\PaymentStatus::Refunded])>
                            <td class="td whitespace-nowrap">{{ $p->paid_at->format('h:i A') }}</td>
                            <td class="td whitespace-nowrap">{{ $p->code }}</td>
                            <td class="td whitespace-nowrap"><a href="{{ route('transactions.show', $p->transaction->code) }}" class="text-teal-700 hover:underline">{{ $p->transaction->code }}</a></td>
                            <td class="td">{{ $p->transaction->customer?->displayName() ?? 'Walk-in' }}</td>
                            <td class="td whitespace-nowrap">{{ $p->method?->name }}</td>
                            <td class="td whitespace-nowrap text-right font-semibold tabular-nums">{{ money($p->amount, $p->currency) }}</td>
                            <td class="td whitespace-nowrap"><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge></td>
                            <td class="td whitespace-nowrap text-slate-500">{{ $p->recorder?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-sm text-slate-500">No payments were received on this day.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card mt-5 overflow-hidden">
        <h3 class="px-5 pt-5 font-semibold text-slate-900">Expenses ({{ $expenses->count() }})</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">Time</th><th class="th">Expense</th><th class="th">Category</th><th class="th">Paid from</th><th class="th text-right">Amount</th><th class="th">By</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($expenses as $e)
                        <tr @class(['opacity-50' => $e->isVoided()])>
                            <td class="td whitespace-nowrap">{{ $e->expensed_at->format('h:i A') }}</td>
                            <td class="td"><span @class(['line-through' => $e->isVoided()])>{{ $e->description }}</span><span class="block text-xs text-slate-400">{{ $e->code }}@if ($e->isVoided()) · voided @endif</span></td>
                            <td class="td">{{ $e->category?->name }}</td>
                            <td class="td whitespace-nowrap">{{ $e->register?->name }}</td>
                            <td class="td whitespace-nowrap text-right font-semibold tabular-nums">{{ money($e->amount, $e->currency) }}</td>
                            <td class="td whitespace-nowrap text-slate-500">{{ $e->recorder?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">No expenses were recorded on this day.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
