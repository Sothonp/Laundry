@php
    use App\Enums\PaymentStatus;
    use App\Support\Money;
    $m = fn ($amount, $cur = 'KHR') => $pdf ? money_pdf($amount, $cur) : money($amount, $cur);
    $t = $transaction;
    $paid = $t->payments->whereIn('status', [PaymentStatus::Confirmed, PaymentStatus::Refunded]);
@endphp
{{-- Receipt body, used by the printable page and the PDF. Table layout so the PDF engine renders it identically. --}}
<div class="receipt">
    <div class="center">
        <div class="biz">{{ $business['business_name'] }}</div>
        @if ($business['business_address'])<div class="muted">{{ $business['business_address'] }}</div>@endif
        @if ($business['business_phone'])<div class="muted">Tel: {{ $business['business_phone'] }}</div>@endif
        @if ($business['business_email'])<div class="muted">{{ $business['business_email'] }}</div>@endif
    </div>

    <div class="rule"></div>
    <table class="kv">
        <tr><td>Receipt</td><td class="r"><strong>{{ $t->code }}</strong></td></tr>
        <tr><td>Date</td><td class="r">{{ $t->transacted_at->format('d M Y') }}</td></tr>
        <tr><td>Time</td><td class="r">{{ $t->transacted_at->format('h:i A') }}</td></tr>
        @if ($t->customer)<tr><td>Customer</td><td class="r">{{ $t->customer->displayName() }}</td></tr>@endif
        <tr><td>Served by</td><td class="r">{{ $t->creator?->name }}</td></tr>
    </table>

    @if ($t->isCancelled())<div class="stamp">CANCELLED</div>@endif

    <div class="rule"></div>
    <table class="items">
        <thead><tr><th class="l">Service</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Total</th></tr></thead>
        <tbody>
            @foreach ($t->items as $item)
                <tr>
                    <td class="l">{{ $item->service_name }}</td>
                    <td class="r">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
                    <td class="r">{{ $m($item->unit_price_khr) }}</td>
                    <td class="r">{{ $m($item->subtotal_khr) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="rule"></div>
    <table class="kv">
        <tr><td>Subtotal</td><td class="r">{{ $m($t->subtotal_khr) }}</td></tr>
        @if (Money::gt($t->additional_charge_khr, 0))<tr><td>Additional charges</td><td class="r">{{ $m($t->additional_charge_khr) }}</td></tr>@endif
        @if (Money::gt($t->discount_khr, 0))<tr><td>Discount</td><td class="r">- {{ $m($t->discount_khr) }}</td></tr>@endif
        <tr class="total"><td>TOTAL</td><td class="r">{{ $m($t->total_khr) }}</td></tr>
    </table>

    <div class="rule"></div>
    <div class="section">Payments</div>
    @forelse ($paid as $p)
        <table class="kv">
            <tr>
                <td>{{ $p->method?->name }} <span class="muted">{{ $p->paid_at->format('d/m h:i A') }}</span></td>
                <td class="r">{{ $m($p->amount, $p->currency) }}</td>
            </tr>
            @if ($p->currency->value === 'USD')<tr><td class="muted">&nbsp;= {{ $m($p->amount_khr) }} @ {{ number_format((float) $p->exchange_rate) }}/$1</td><td></td></tr>@endif
            @if (Money::gt($p->change_khr, 0))<tr><td class="muted">&nbsp;Change given</td><td class="r muted">{{ $m($p->change_khr) }}</td></tr>@endif
            @if ($p->status === PaymentStatus::Refunded)<tr><td class="muted">&nbsp;REFUNDED {{ $p->refunded_at->format('d/m') }}</td><td class="r muted">- {{ $m($p->refunded_amount, $p->currency) }}</td></tr>@endif
        </table>
    @empty
        <div class="muted">No payment received yet.</div>
    @endforelse

    <div class="rule"></div>
    <table class="kv">
        <tr><td>Amount paid</td><td class="r"><strong>{{ $m($t->paid_khr) }}</strong></td></tr>
        <tr class="total"><td>BALANCE DUE</td><td class="r">{{ $m($t->balanceKhr()) }}</td></tr>
    </table>

    @if ($business['receipt_footer'])
        <div class="rule"></div>
        <div class="center muted">{{ $business['receipt_footer'] }}</div>
    @endif
</div>
