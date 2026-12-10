{{-- Shared by the daily, monthly and yearly report pages. $data = ReportService::periodReport() --}}
@php
    use App\Support\Money;
    $r = $data['report'];
    $stats = $data['stats'];
    $khrIncome = Money::add($r['methods']['khr_cash']['received'], $r['methods']['aba_khqr']['received']);
    $khrOut = $r['expenses']['KHR'];
@endphp

{{-- Income by payment method (always separate) --}}
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="KHR cash received" :value="khr($r['methods']['khr_cash']['received'])" :sub="$r['methods']['khr_cash']['payments'].' payments'" icon="banknote" />
    <x-stat label="USD cash received" :value="usd($r['methods']['usd_cash']['received'])" :sub="$r['methods']['usd_cash']['payments'].' payments'" icon="circle-dollar-sign" tone="amber" />
    <x-stat label="ABA received (KHR)" :value="khr($r['methods']['aba_khqr']['received'])" :sub="$r['methods']['aba_khqr']['payments'].' payments'" icon="qr-code" tone="blue" />
    <x-stat label="Total payments" :value="number_format($r['payments_count'])" :sub="$r['transactions']['count'].' transactions · '.$r['transactions']['customers'].' customers'" icon="receipt" tone="slate" />
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    {{-- Financial summary by currency --}}
    <section class="card overflow-hidden lg:col-span-2">
        <div class="px-5 pt-5">
            <h3 class="font-semibold text-slate-900">Financial summary by currency</h3>
            <p class="text-xs text-slate-500">KHR (cash + ABA) and USD are never added together.</p>
        </div>
        <table class="mt-3 min-w-full divide-y divide-slate-200 border-t border-slate-200">
            <thead class="bg-slate-50"><tr><th class="th"></th><th class="th text-right">KHR (៛)</th><th class="th text-right">USD ($)</th></tr></thead>
            <tbody class="divide-y divide-slate-100 text-sm">
                <tr><td class="td">Income received</td><td class="td text-right tabular-nums">{{ khr($khrIncome) }}</td><td class="td text-right tabular-nums">{{ usd($r['received']['USD']) }}</td></tr>
                <tr><td class="td text-slate-500">− Riel change given back</td><td class="td text-right tabular-nums text-slate-500">{{ khr($r['change_khr']) }}</td><td class="td text-right text-slate-400">—</td></tr>
                <tr><td class="td text-slate-500">− Refunds paid ({{ $r['refunds']['count'] }})</td><td class="td text-right tabular-nums text-slate-500">{{ khr($r['refunds']['KHR']) }}</td><td class="td text-right tabular-nums text-slate-500">{{ usd($r['refunds']['USD']) }}</td></tr>
                <tr><td class="td text-slate-500">− Expenses ({{ $r['expenses']['count'] }})</td><td class="td text-right tabular-nums text-slate-500">{{ khr($khrOut) }}</td><td class="td text-right tabular-nums text-slate-500">{{ usd($r['expenses']['USD']) }}</td></tr>
                <tr class="bg-slate-50 font-semibold">
                    <td class="td font-semibold text-slate-900">Net income</td>
                    <td @class(['td text-right text-base font-bold tabular-nums', 'text-emerald-700' => ! Money::lt($r['net']['KHR'], 0), 'text-rose-600' => Money::lt($r['net']['KHR'], 0)])>{{ khr($r['net']['KHR']) }}</td>
                    <td @class(['td text-right text-base font-bold tabular-nums', 'text-emerald-700' => ! Money::lt($r['net']['USD'], 0), 'text-rose-600' => Money::lt($r['net']['USD'], 0)])>{{ usd($r['net']['USD']) }}</td>
                </tr>
            </tbody>
        </table>
        <p class="border-t border-slate-200 bg-slate-50/60 px-5 py-3 text-xs text-slate-600">
            <strong>Estimated combined result: {{ khr($r['net_khr_estimate']) }}</strong>
            · income {{ khr($r['income_khr']) }} − expenses {{ khr($r['expenses']['khr_equiv']) }}, with each USD amount converted at the exchange rate that was set <em>when it was recorded</em>. Changing today's rate never alters this figure.
        </p>
    </section>

    <section class="card p-5">
        <h3 class="mb-3 font-semibold text-slate-900">At a glance</h3>
        <dl class="space-y-2.5 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Transactions</dt><dd class="font-semibold tabular-nums">{{ number_format($r['transactions']['count']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Customers</dt><dd class="font-semibold tabular-nums">{{ number_format($r['transactions']['customers']) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Cancelled orders</dt><dd class="tabular-nums">{{ $r['transactions']['cancelled'] }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Voided payments</dt><dd class="tabular-nums">{{ $r['voided']['count'] }}</dd></div>
            <div class="flex justify-between border-t border-slate-100 pt-2.5"><dt class="text-slate-500">Unpaid on these orders <span class="text-xs text-slate-400">(as of now)</span></dt><dd class="font-semibold tabular-nums text-amber-700">{{ khr($r['outstanding_khr']) }}</dd></div>
            @if ($data['type'] !== 'day')
                <div class="flex justify-between border-t border-slate-100 pt-2.5"><dt class="text-slate-500">Average daily income</dt><dd class="font-semibold tabular-nums">{{ khr($stats['average_khr']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Highest revenue day</dt><dd class="text-right font-semibold tabular-nums">{{ $stats['highest'] ? khr($stats['highest']['income']) : '—' }}@if ($stats['highest'])<span class="block text-xs font-normal text-slate-400">{{ \Carbon\CarbonImmutable::parse($stats['highest']['date'])->format('D, j M Y') }}</span>@endif</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Lowest revenue day</dt><dd class="text-right font-semibold tabular-nums">{{ $stats['lowest'] ? khr($stats['lowest']['income']) : '—' }}@if ($stats['lowest'])<span class="block text-xs font-normal text-slate-400">{{ \Carbon\CarbonImmutable::parse($stats['lowest']['date'])->format('D, j M Y') }}</span>@endif</dd></div>
            @endif
        </dl>
    </section>
</div>
