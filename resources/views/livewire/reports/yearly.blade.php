@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Yearly Report" :subtitle="$data['label'].' · income counted on the day payment was received'">
        <x-slot:actions>
            <label class="text-sm text-slate-500" for="year">Year</label>
            <select id="year" wire:model.live="year" class="input w-28">@foreach ($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select>
            <label class="text-sm text-slate-500" for="compare">Compare with</label>
            <select id="compare" wire:model.live="compare" class="input w-32">
                <option value="0">None</option>
                @foreach ($years as $y)@if ($y !== $selectedYear)<option value="{{ $y }}">{{ $y }}</option>@endif @endforeach
            </select>
            <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Print</button>
            <a href="{{ route('reports.yearly.pdf', ['year' => $selectedYear]) }}" class="btn btn-primary"><x-icon name="file-down" class="size-4" /> PDF</a>
        </x-slot:actions>
    </x-page-header>

    @include('livewire.reports._summary', ['data' => $data])

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Monthly income vs expenses</h3>
            <p class="mb-3 text-xs text-slate-500">Revenue and expenses for each month of {{ $selectedYear }}.</p>
            <x-chart path="charts.incomeExpenses" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Performance through the year</h3>
            <p class="mb-3 text-xs text-slate-500">Income and net result after expenses.</p>
            <x-chart path="charts.trend" />
        </section>
        <section class="card p-5 lg:col-span-2">
            <h3 class="font-semibold text-slate-900">Month-by-month income {{ $compareData ? '· '.$selectedYear.' vs '.$compare : '' }}</h3>
            <p class="mb-3 text-xs text-slate-500">{{ $compareData ? 'Compare each month with the same month of '.$compare.'.' : 'Choose a year in “Compare with” to overlay it.' }}</p>
            <x-chart path="charts.compare" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Payment method breakdown</h3>
            @if ($data['report']['payments_count'] === 0)<p class="py-24 text-center text-sm text-slate-400">No payments this year.</p>@else<x-chart path="charts.methods" class="mt-3" />@endif
        </section>
        @include('livewire.reports._categories', ['data' => $data])
    </div>

    <section class="card mt-5 overflow-hidden">
        <h3 class="px-5 pt-5 font-semibold text-slate-900">Month by month</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 border-t border-slate-200">
                <thead class="bg-slate-50">
                    <tr><th class="th">Month</th><th class="th text-right">Payments</th><th class="th text-right">Income</th><th class="th text-right">Expenses</th><th class="th text-right">Net (est.)</th>@if ($compareData)<th class="th text-right">{{ $compare }} income</th><th class="th text-right">Change</th>@endif</tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($data['rows'] as $ym => $row)
                        @php $cmp = $compareData ? ($compareData['rows'][$compare.substr($ym, 4)]['income'] ?? '0') : null; @endphp
                        <tr>
                            <td class="td whitespace-nowrap font-medium">{{ \Carbon\CarbonImmutable::parse($ym.'-01')->format('F') }}</td>
                            <td class="td text-right tabular-nums">{{ $row['payments'] }}</td>
                            <td class="td text-right tabular-nums">{{ khr($row['income']) }}</td>
                            <td class="td text-right tabular-nums">{{ khr($row['expenses']) }}</td>
                            <td @class(['td text-right font-semibold tabular-nums', 'text-rose-600' => Money::lt($row['net'], 0)])>{{ khr($row['net']) }}</td>
                            @if ($compareData)
                                <td class="td text-right tabular-nums text-slate-500">{{ khr($cmp) }}</td>
                                @php $delta = Money::sub($row['income'], $cmp); @endphp
                                <td @class(['td text-right tabular-nums', 'text-emerald-700' => Money::gt($delta, 0), 'text-rose-600' => Money::lt($delta, 0), 'text-slate-400' => Money::isZero($delta)])>{{ Money::gt($delta, 0) ? '+' : '' }}{{ khr($delta) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50 font-semibold">
                    <tr>
                        <td class="td font-semibold">Year total</td>
                        <td class="td text-right tabular-nums">{{ $data['report']['payments_count'] }}</td>
                        <td class="td text-right tabular-nums">{{ khr($data['report']['income_khr']) }}</td>
                        <td class="td text-right tabular-nums">{{ khr($data['report']['expenses']['khr_equiv']) }}</td>
                        <td class="td text-right tabular-nums">{{ khr($data['report']['net_khr_estimate']) }}</td>
                        @if ($compareData)<td class="td text-right tabular-nums">{{ khr($compareData['report']['income_khr']) }}</td><td class="td text-right tabular-nums">{{ khr(Money::sub($data['report']['income_khr'], $compareData['report']['income_khr'])) }}</td>@endif
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="border-t border-slate-200 bg-slate-50/60 px-5 py-2 text-xs text-slate-500">Income and expenses are valued in KHR using the exchange rate recorded with each payment / expense.</p>
    </section>
</div>
