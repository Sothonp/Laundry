@php
    use App\Support\Money;
    $r = $data['report'];
    $stats = $data['stats'];
    $rows = $data['rows'];
    $colors = ['khr_cash' => '#0d9488', 'usd_cash' => '#f59e0b', 'aba_khqr' => '#2563eb'];
    $khrIncome = Money::add($r['methods']['khr_cash']['received'], $r['methods']['aba_khqr']['received']);

    $maxIncome = '0';
    foreach ($rows as $row) { $maxIncome = Money::max($maxIncome, Money::max($row['income'], $row['expenses'])); }
    $pct = fn ($v, $max) => Money::isZero($max) ? 0 : max(0, min(100, (float) Money::div(Money::mul($v, 100), $max, 2)));
    $methodTotal = Money::sum(array_column($r['methods'], 'credited_khr'));
    $periodLabel = fn ($key) => $data['type'] === 'year' ? \Carbon\CarbonImmutable::parse($key.'-01')->format('F') : \Carbon\CarbonImmutable::parse($key)->format('D j M');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $data['title'] }} - {{ $data['label'] }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 20px; margin: 0; color: #0f172a; }
        h2 { font-size: 12px; margin: 18px 0 6px; color: #0f172a; border-bottom: 2px solid #0d9488; padding-bottom: 3px; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f1f5f9; text-align: left; font-size: 8px; text-transform: uppercase; color: #475569; padding: 5px 6px; }
        td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
        .r { text-align: right; }
        .num { text-align: right; white-space: nowrap; }
        .strong td { font-weight: bold; background: #f8fafc; border-top: 1px solid #94a3b8; }
        .box { background: #f0fdfa; border: 1px solid #99f6e4; padding: 7px 9px; margin-top: 8px; font-size: 9px; }
        .bar { height: 9px; }
        .neg { color: #e11d48; }
        .head td { border: none; padding: 0; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td><h1>{{ $business['business_name'] }}</h1><div class="muted">{{ $business['business_address'] }} @if ($business['business_phone']) · Tel {{ $business['business_phone'] }} @endif</div></td>
            <td class="r"><strong style="font-size: 14px;">{{ $data['title'] }}</strong><br>{{ $data['label'] }}<br><span class="muted">Generated {{ $generatedAt->format('d M Y, h:i A') }} (Cambodia time)</span></td>
        </tr>
    </table>

    <h2>Income received by payment method</h2>
    <table>
        <thead><tr><th>Method</th><th>Currency</th><th class="r">Payments</th><th class="r">Received</th></tr></thead>
        <tbody>
            @foreach ($r['methods'] as $m)
                <tr><td>{{ $m['name'] }}</td><td>{{ $m['currency'] }}</td><td class="num">{{ $m['payments'] }}</td><td class="num">{{ money_pdf($m['received'], $m['currency']) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr class="strong"><td colspan="2">Total payments · {{ $r['transactions']['count'] }} transactions · {{ $r['transactions']['customers'] }} customers</td><td class="num">{{ $r['payments_count'] }}</td><td></td></tr></tfoot>
    </table>

    <h2>Financial summary by currency</h2>
    <table>
        <thead><tr><th></th><th class="r">KHR (cash + ABA)</th><th class="r">USD</th></tr></thead>
        <tbody>
            <tr><td>Income received</td><td class="num">{{ money_pdf($khrIncome) }}</td><td class="num">{{ money_pdf($r['received']['USD'], 'USD') }}</td></tr>
            <tr><td class="muted">Riel change given back</td><td class="num muted">{{ money_pdf($r['change_khr']) }}</td><td class="num muted">-</td></tr>
            <tr><td class="muted">Refunds paid ({{ $r['refunds']['count'] }})</td><td class="num muted">{{ money_pdf($r['refunds']['KHR']) }}</td><td class="num muted">{{ money_pdf($r['refunds']['USD'], 'USD') }}</td></tr>
            <tr><td class="muted">Expenses ({{ $r['expenses']['count'] }})</td><td class="num muted">{{ money_pdf($r['expenses']['KHR']) }}</td><td class="num muted">{{ money_pdf($r['expenses']['USD'], 'USD') }}</td></tr>
            <tr class="strong"><td>Net income</td><td class="num {{ Money::lt($r['net']['KHR'], 0) ? 'neg' : '' }}">{{ money_pdf($r['net']['KHR']) }}</td><td class="num {{ Money::lt($r['net']['USD'], 0) ? 'neg' : '' }}">{{ money_pdf($r['net']['USD'], 'USD') }}</td></tr>
        </tbody>
    </table>
    <div class="box">
        <strong>Estimated combined result: {{ money_pdf($r['net_khr_estimate']) }}</strong> (income {{ money_pdf($r['income_khr']) }} - expenses {{ money_pdf($r['expenses']['khr_equiv']) }}).
        USD amounts are converted at the exchange rate recorded when each payment or expense was entered, so later rate changes never alter this report.
        Unpaid on orders created in this period (as of now): {{ money_pdf($r['outstanding_khr']) }}.
        Voided payments (not counted): {{ $r['voided']['count'] }}. Cancelled orders: {{ $r['transactions']['cancelled'] }}.
    </div>

    @if ($data['type'] !== 'day')
        <table style="margin-top: 8px;">
            <tr>
                <td>Average daily income: <strong>{{ money_pdf($stats['average_khr']) }}</strong></td>
                <td>Highest day: <strong>{{ $stats['highest'] ? money_pdf($stats['highest']['income']).' ('.\Carbon\CarbonImmutable::parse($stats['highest']['date'])->format('j M').')' : '-' }}</strong></td>
                <td>Lowest day: <strong>{{ $stats['lowest'] ? money_pdf($stats['lowest']['income']).' ('.\Carbon\CarbonImmutable::parse($stats['lowest']['date'])->format('j M').')' : '-' }}</strong></td>
            </tr>
        </table>
    @endif

    <h2>Payment method breakdown <span class="muted" style="font-weight: normal;">(revenue valued in KHR)</span></h2>
    <table>
        @foreach ($r['methods'] as $code => $m)
            <tr>
                <td style="width: 22%;">{{ $m['name'] }}</td>
                <td style="width: 52%;"><div class="bar" style="background: {{ $colors[$code] ?? '#94a3b8' }}; width: {{ $pct($m['credited_khr'], $methodTotal) }}%;"></div></td>
                <td class="num" style="width: 26%;">{{ money_pdf($m['credited_khr']) }} ({{ round($pct($m['credited_khr'], $methodTotal)) }}%)</td>
            </tr>
        @endforeach
    </table>

    <h2>{{ $data['type'] === 'year' ? 'Income and expenses by month' : ($data['type'] === 'month' ? 'Income and expenses by day' : 'Daily income (14 days up to this date)') }}</h2>
    <table>
        <thead><tr><th style="width: 15%;">{{ $data['type'] === 'year' ? 'Month' : 'Day' }}</th><th style="width: 40%;">Income</th><th class="r">Income (KHR est.)</th><th class="r">Expenses</th><th class="r">Net</th></tr></thead>
        <tbody>
            @foreach ($rows as $key => $row)
                <tr>
                    <td>{{ $periodLabel($key) }}</td>
                    <td><div class="bar" style="background: #0d9488; width: {{ $pct($row['income'], $maxIncome) }}%;"></div><div class="bar" style="background: #fb7185; width: {{ $pct($row['expenses'], $maxIncome) }}%; margin-top: 1px;"></div></td>
                    <td class="num">{{ money_pdf($row['income']) }}</td>
                    <td class="num">{{ money_pdf($row['expenses']) }}</td>
                    <td class="num {{ Money::lt($row['net'], 0) ? 'neg' : '' }}">{{ money_pdf($row['net']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="muted" style="margin-top: 4px;">Teal bar = income, pink bar = expenses.</div>

    <h2>Expenses by category</h2>
    <table>
        <thead><tr><th>Category</th><th class="r">KHR</th><th class="r">USD</th><th class="r">Count</th></tr></thead>
        <tbody>
            @forelse ($r['expenses']['by_category'] as $c)
                <tr><td>{{ $c['name'] }}</td><td class="num">{{ money_pdf($c['KHR']) }}</td><td class="num">{{ money_pdf($c['USD'], 'USD') }}</td><td class="num">{{ $c['count'] }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">No expenses in this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
