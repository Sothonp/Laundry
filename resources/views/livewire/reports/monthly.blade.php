@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Monthly Report" :subtitle="$data['label'].' · income counted on the day payment was received'">
        <x-slot:actions>
            <button type="button" wire:click="shift(-1)" class="btn btn-secondary" aria-label="Previous month"><x-icon name="chevron-left" class="size-4" /></button>
            <select wire:model.live="month" class="input w-36" aria-label="Month">
                @foreach (range(1, 12) as $m)<option value="{{ $m }}">{{ \Carbon\CarbonImmutable::create(2000, $m, 1)->format('F') }}</option>@endforeach
            </select>
            <select wire:model.live="year" class="input w-28" aria-label="Year">
                @foreach ($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach
            </select>
            <button type="button" wire:click="shift(1)" class="btn btn-secondary" aria-label="Next month"><x-icon name="chevron-right" class="size-4" /></button>
            <button type="button" wire:click="thisMonth" class="btn btn-secondary">This month</button>
            <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Print</button>
            <a href="{{ route('reports.monthly.pdf', ['year' => $selectedYear, 'month' => $selectedMonth]) }}" class="btn btn-primary"><x-icon name="file-down" class="size-4" /> PDF</a>
        </x-slot:actions>
    </x-page-header>

    @include('livewire.reports._summary', ['data' => $data])

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Daily revenue</h3>
            <p class="mb-3 text-xs text-slate-500">By payment method, valued in KHR.</p>
            <x-chart path="charts.daily" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Payment method breakdown</h3>
            <p class="mb-3 text-xs text-slate-500">Share of the month's revenue.</p>
            @if ($data['report']['payments_count'] === 0)<p class="py-24 text-center text-sm text-slate-400">No payments this month.</p>@else<x-chart path="charts.methods" />@endif
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Income vs expenses</h3>
            <p class="mb-3 text-xs text-slate-500">Day by day. Expenses are never subtracted from revenue figures.</p>
            <x-chart path="charts.incomeExpenses" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Monthly expenses by category</h3>
            <p class="mb-3 text-xs text-slate-500">Valued in KHR at each expense's own rate.</p>
            @if ($data['report']['expenses']['count'])<x-chart path="charts.categories" />@else<p class="py-24 text-center text-sm text-slate-400">No expenses this month.</p>@endif
        </section>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @include('livewire.reports._categories', ['data' => $data])

        <section class="card overflow-hidden">
            <h3 class="px-5 pt-5 font-semibold text-slate-900">Day by day</h3>
            <div class="mt-3 max-h-[28rem] overflow-y-auto border-t border-slate-200">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="sticky top-0 bg-slate-50"><tr><th class="th">Day</th><th class="th text-right">Payments</th><th class="th text-right">Income</th><th class="th text-right">Expenses</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($data['rows'] as $date => $row)
                            <tr @class(['text-slate-400' => $row['payments'] === 0 && Money::isZero($row['expenses'])])>
                                <td class="td whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($date)->format('D j M') }}</td>
                                <td class="td text-right tabular-nums">{{ $row['payments'] }}</td>
                                <td class="td text-right tabular-nums">{{ khr($row['income']) }}</td>
                                <td class="td text-right tabular-nums">{{ khr($row['expenses']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-slate-200 bg-slate-50/60 px-5 py-2 text-xs text-slate-500">Income is valued in KHR (USD at the rate used when received).</p>
        </section>
    </div>
</div>
