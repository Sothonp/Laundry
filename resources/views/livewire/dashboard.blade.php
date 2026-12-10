@php use App\Support\Money; @endphp
<div wire:poll.10s>
    <x-page-header title="Dashboard" :subtitle="$now->format('l, j F Y')">
        <x-slot:actions>
            <span class="inline-flex items-center gap-2 text-xs text-slate-500"><span class="size-2 animate-pulse rounded-full bg-emerald-500"></span> Live · updated {{ $now->format('h:i:s A') }}</span>
            <a href="{{ route('transactions.create') }}" class="btn btn-primary"><x-icon name="circle-plus" class="size-4" /> New transaction</a>
        </x-slot:actions>
    </x-page-header>

    {{-- ============================= TODAY ============================= --}}
    <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">Today</h2>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="KHR cash income" :value="khr($today['methods']['khr_cash']['received'])" :sub="$today['methods']['khr_cash']['payments'].' payments'" icon="banknote" />
        <x-stat label="USD cash income" :value="usd($today['methods']['usd_cash']['received'])" :sub="$today['methods']['usd_cash']['payments'].' payments'" icon="circle-dollar-sign" tone="amber" />
        <x-stat label="ABA income (KHR)" :value="khr($today['methods']['aba_khqr']['received'])" :sub="$today['methods']['aba_khqr']['payments'].' payments'" icon="qr-code" tone="blue" />
        <x-stat label="Expenses" :value="khr($today['expenses']['KHR'])" :sub="Money::gt($today['expenses']['USD'], 0) ? '+ '.usd($today['expenses']['USD']).' USD · '.$today['expenses']['count'].' expenses' : $today['expenses']['count'].' expenses'" icon="wallet" tone="rose" />
        <x-stat label="Net income" :value="khr($today['net']['KHR'])" :sub="usd($today['net']['USD']).' USD · ≈ '.khr($today['net_khr_estimate']).' in total'" icon="trending-up" tone="emerald" />
        <x-stat label="Transactions" :value="number_format($today['transactions']['count'])" :sub="$today['transactions']['cancelled'] ? $today['transactions']['cancelled'].' cancelled' : 'orders created today'" icon="receipt" tone="slate" />
        <x-stat label="Customers" :value="number_format($today['transactions']['customers'])" sub="served today (walk-ins included)" icon="users" tone="slate" />
        <x-stat label="Outstanding unpaid" :value="khr($outstanding['amount_khr'])" :sub="$outstanding['count'].' open '.\Illuminate\Support\Str::plural('order', $outstanding['count']).' · all dates'" icon="hand-coins" tone="amber" />
    </div>
    @if (Money::gt($today['change_khr'], 0) || $today['refunds']['count'] > 0 || $today['voided']['count'] > 0)
        <p class="mt-3 text-xs text-slate-500">
            Net income already accounts for
            @if (Money::gt($today['change_khr'], 0)) riel change given back ({{ khr($today['change_khr']) }}) @endif
            @if ($today['refunds']['count'] > 0) · refunds paid today ({{ khr($today['refunds']['KHR']) }}@if (Money::gt($today['refunds']['USD'], 0)) + {{ usd($today['refunds']['USD']) }}@endif) @endif
            @if ($today['voided']['count'] > 0) · {{ $today['voided']['count'] }} voided {{ \Illuminate\Support\Str::plural('payment', $today['voided']['count']) }} are not counted @endif.
        </p>
    @endif

    {{-- ============================= THIS MONTH ============================= --}}
    <h2 class="mb-3 mt-10 text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $now->format('F Y') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="KHR cash income" :value="khr($month['methods']['khr_cash']['received'])" :sub="$month['methods']['khr_cash']['payments'].' payments'" icon="banknote" />
        <x-stat label="USD cash income" :value="usd($month['methods']['usd_cash']['received'])" :sub="$month['methods']['usd_cash']['payments'].' payments'" icon="circle-dollar-sign" tone="amber" />
        <x-stat label="ABA income (KHR)" :value="khr($month['methods']['aba_khqr']['received'])" :sub="$month['methods']['aba_khqr']['payments'].' payments'" icon="qr-code" tone="blue" />
        <x-stat label="Expenses" :value="khr($month['expenses']['KHR'])" :sub="Money::gt($month['expenses']['USD'], 0) ? '+ '.usd($month['expenses']['USD']).' USD' : $month['expenses']['count'].' expenses'" icon="wallet" tone="rose" />
        <x-stat label="Net income" :value="khr($month['net']['KHR'])" :sub="usd($month['net']['USD']).' USD · ≈ '.khr($month['net_khr_estimate']).' in total'" icon="trending-up" tone="emerald" />
        <x-stat label="Transactions" :value="number_format($month['transactions']['count'])" :sub="number_format($month['transactions']['customers']).' customers'" icon="receipt" tone="slate" />
        <x-stat label="Average daily income" :value="khr($stats['average_khr'])" :sub="'over '.$stats['active_days'].' trading '.\Illuminate\Support\Str::plural('day', $stats['active_days']).' so far'" icon="chart-line" tone="slate" />
        <x-stat label="Highest revenue day" :value="$stats['highest'] ? khr($stats['highest']['income']) : '—'" :sub="$stats['highest'] ? \Carbon\CarbonImmutable::parse($stats['highest']['date'])->format('l, j M') : 'no sales yet this month'" icon="trending-up" tone="emerald" />
    </div>

    {{-- ============================= CHARTS ============================= --}}
    <div class="mt-10 grid gap-5 lg:grid-cols-2">
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Daily income <span class="text-sm font-normal text-slate-500">· last 30 days</span></h3>
            <p class="mb-3 text-xs text-slate-500">By payment method, valued in KHR (USD at the rate used when it was received).</p>
            <x-chart path="charts.daily" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Monthly income <span class="text-sm font-normal text-slate-500">· {{ $now->year }}</span></h3>
            <p class="mb-3 text-xs text-slate-500">Money received each month, after refunds.</p>
            <x-chart path="charts.monthly" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Revenue by payment method <span class="text-sm font-normal text-slate-500">· this month</span></h3>
            <p class="mb-3 text-xs text-slate-500">Share of income collected with each method.</p>
            <x-chart path="charts.methods" />
        </section>
        <section class="card p-5">
            <h3 class="font-semibold text-slate-900">Income vs expenses <span class="text-sm font-normal text-slate-500">· last 30 days</span></h3>
            <p class="mb-3 text-xs text-slate-500">Expenses are shown beside income, never mixed into it.</p>
            <x-chart path="charts.incomeExpenses" />
        </section>
        <section class="card p-5 lg:col-span-2">
            <h3 class="font-semibold text-slate-900">Historical revenue trend <span class="text-sm font-normal text-slate-500">· last 12 months</span></h3>
            <p class="mb-3 text-xs text-slate-500">Monthly income and net result after expenses.</p>
            <x-chart path="charts.trend" height="h-72" />
        </section>
    </div>
</div>
