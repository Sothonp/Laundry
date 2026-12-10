<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * All financial figures come from here, so daily, monthly, yearly reports and the
 * dashboard can never disagree with each other.
 *
 * Rules (see docs/FINANCIAL_RULES.md):
 *  - Income counts on the day the payment was RECEIVED (payments.paid_date), never the order date.
 *  - Only money actually received counts: unpaid orders and voided payments are not income.
 *  - A refund is an outflow on the day it is paid back; the original payment stays on its own date.
 *  - KHR cash, USD cash and ABA (KHR) are always reported separately, in their own currency.
 *  - Expenses are kept apart from income; net = income - change - refunds - expenses, per currency.
 *  - "Estimated KHR" figures use the exchange rate frozen on each record, so changing today's rate
 *    never changes a past report.
 */
class ReportService
{
    /** Display order and labels come from the payment_methods table. */
    private function methods(): Collection
    {
        return PaymentMethod::with('register')->orderBy('sort_order')->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = $this->d($from);
        $to = $this->d($to);
        $methods = $this->methods();

        // 1. Money received, per payment method, by the date it was received.
        $received = Payment::received()->whereBetween('paid_date', [$from, $to])
            ->selectRaw('payment_method_id, COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(credited_khr),0) AS credited_khr, COALESCE(SUM(change_khr),0) AS change_khr')
            ->groupBy('payment_method_id')->get()->keyBy('payment_method_id');

        // 2. Money paid back to customers, by the date it was refunded.
        $refunded = Payment::where('status', PaymentStatus::Refunded->value)->whereBetween('refunded_date', [$from, $to])
            ->selectRaw('payment_method_id, COUNT(*) AS n, COALESCE(SUM(refunded_amount),0) AS amount, COALESCE(SUM(credited_khr),0) AS credited_khr')
            ->groupBy('payment_method_id')->get()->keyBy('payment_method_id');

        // 3. Payments entered by mistake (shown for transparency; never counted as income).
        $voided = Payment::where('status', PaymentStatus::Voided->value)->whereBetween('paid_date', [$from, $to])
            ->selectRaw('currency, COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount')
            ->groupBy('currency')->toBase()->get()->keyBy('currency'); // toBase(): plain rows, so 'currency' stays a string, not the Currency enum

        $byMethod = [];
        $totals = ['KHR' => '0.00', 'USD' => '0.00'];
        $refundTotals = ['KHR' => '0.00', 'USD' => '0.00'];
        $changeKhr = '0.00';
        $paymentsCount = 0;
        $creditedKhr = '0.00';
        $refundedKhr = '0.00';
        $refundCount = 0;

        foreach ($methods as $m) {
            $r = $received->get($m->id);
            $f = $refunded->get($m->id);
            $cur = $m->currency->value;

            $row = [
                'code' => $m->code,
                'name' => $m->name,
                'currency' => $cur,
                'received' => bcadd((string) ($r->amount ?? '0'), '0', 2),
                'payments' => (int) ($r->n ?? 0),
                'credited_khr' => bcadd((string) ($r->credited_khr ?? '0'), '0', 2),
                'refunds' => bcadd((string) ($f->amount ?? '0'), '0', 2),
                'refund_count' => (int) ($f->n ?? 0),
                'refunds_khr' => bcadd((string) ($f->credited_khr ?? '0'), '0', 2),
            ];
            $byMethod[$m->code] = $row;

            $paymentsCount += $row['payments'];
            $refundCount += $row['refund_count'];
            $changeKhr = Money::add($changeKhr, (string) ($r->change_khr ?? '0'));
            $creditedKhr = Money::add($creditedKhr, $row['credited_khr']);
            $refundedKhr = Money::add($refundedKhr, $row['refunds_khr']);
            $totals[$cur] = Money::add($totals[$cur], $row['received']);
            $refundTotals[$cur] = Money::add($refundTotals[$cur], $row['refunds']);
        }

        // 4. Expenses (never netted into revenue).
        $expenseRows = Expense::active()->whereBetween('expense_date', [$from, $to])
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->join('cash_registers', 'cash_registers.id', '=', 'expenses.cash_register_id')
            ->selectRaw('expense_categories.name AS category, cash_registers.code AS source, expenses.currency AS currency, COUNT(*) AS n, COALESCE(SUM(expenses.amount),0) AS amount, COALESCE(SUM(expenses.amount_khr),0) AS amount_khr')
            ->groupBy('expense_categories.name', 'cash_registers.code', 'expenses.currency')->toBase()->get();

        $expenseTotals = ['KHR' => '0.00', 'USD' => '0.00'];
        $expenseKhr = '0.00';
        $expenseCount = 0;
        $byCategory = [];
        $bySource = [];
        foreach ($expenseRows as $e) {
            $cur = $e->currency;
            $expenseTotals[$cur] = Money::add($expenseTotals[$cur], $e->amount);
            $expenseKhr = Money::add($expenseKhr, $e->amount_khr);
            $expenseCount += (int) $e->n;

            $byCategory[$e->category] ??= ['name' => $e->category, 'KHR' => '0.00', 'USD' => '0.00', 'khr_equiv' => '0.00', 'count' => 0];
            $byCategory[$e->category][$cur] = Money::add($byCategory[$e->category][$cur], $e->amount);
            $byCategory[$e->category]['khr_equiv'] = Money::add($byCategory[$e->category]['khr_equiv'], $e->amount_khr);
            $byCategory[$e->category]['count'] += (int) $e->n;

            $bySource[$e->source] = Money::add($bySource[$e->source] ?? '0', $e->amount);
        }
        usort($byCategory, fn ($a, $b) => Money::cmp($b['khr_equiv'], $a['khr_equiv']));

        // 5. Orders created in the period.
        $tx = Transaction::whereBetween('transaction_date', [$from, $to])->selectRaw("
            COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_count,
            COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count,
            COALESCE(SUM(CASE WHEN status = 'active' THEN total_khr ELSE 0 END), 0) AS ordered_khr,
            COUNT(DISTINCT CASE WHEN status = 'active' THEN customer_id END) AS identified,
            COALESCE(SUM(CASE WHEN status = 'active' AND customer_id IS NULL THEN 1 ELSE 0 END), 0) AS walkins,
            COALESCE(SUM(CASE WHEN status = 'active' AND total_khr > paid_khr THEN total_khr - paid_khr ELSE 0 END), 0) AS outstanding
        ")->first();

        // Net per currency: money in, minus riel change handed back, refunds and expenses.
        $netKhr = Money::sum([
            $byMethod[PaymentMethod::KHR_CASH]['received'] ?? '0',
            $byMethod[PaymentMethod::ABA_KHQR]['received'] ?? '0',
        ]);
        $netKhr = Money::sub(Money::sub(Money::sub($netKhr, $changeKhr), $refundTotals['KHR']), $expenseTotals['KHR']);
        $netUsd = Money::sub(Money::sub($totals['USD'], $refundTotals['USD']), $expenseTotals['USD']);

        $incomeKhr = Money::sub($creditedKhr, $refundedKhr);

        return [
            'from' => $from,
            'to' => $to,
            'methods' => $byMethod,
            'received' => $totals,                       // per currency, gross, as handed over
            'change_khr' => $changeKhr,                  // riel given back out of the KHR drawer
            'payments_count' => $paymentsCount,
            'refunds' => [
                'count' => $refundCount,
                'KHR' => $refundTotals['KHR'],
                'USD' => $refundTotals['USD'],
                'khr_equiv' => $refundedKhr,
            ],
            'voided' => [
                'count' => (int) $voided->sum('n'),
                'KHR' => bcadd((string) ($voided->get('KHR')->amount ?? '0'), '0', 2),
                'USD' => bcadd((string) ($voided->get('USD')->amount ?? '0'), '0', 2),
            ],
            'expenses' => [
                'count' => $expenseCount,
                'KHR' => $expenseTotals['KHR'],
                'USD' => $expenseTotals['USD'],
                'khr_equiv' => $expenseKhr,
                'by_category' => array_values($byCategory),
                'by_source' => $bySource,
            ],
            'net' => ['KHR' => $netKhr, 'USD' => $netUsd],
            // Revenue valued in KHR using each payment's own frozen rate (USD converted at the time).
            'income_khr' => $incomeKhr,
            'net_khr_estimate' => Money::sub($incomeKhr, $expenseKhr),
            'transactions' => [
                'count' => (int) $tx->active_count,
                'cancelled' => (int) $tx->cancelled_count,
                'ordered_khr' => bcadd((string) $tx->ordered_khr, '0', 2),
                'customers' => (int) $tx->identified + (int) $tx->walkins,
            ],
            'outstanding_khr' => bcadd((string) $tx->outstanding, '0', 2),
        ];
    }

    /**
     * Everything a daily / monthly / yearly report page (or PDF) needs, in one array.
     *
     * rows: day report => the 14 days ending on the date (for the trend chart);
     *       month report => every day of the month; year report => every month ('Y-m').
     *
     * @param  'day'|'month'|'year'  $type
     * @return array<string, mixed>
     */
    public function periodReport(string $type, CarbonInterface|string $anchor): array
    {
        $anchor = CarbonImmutable::parse($this->d($anchor));

        [$from, $to, $title] = match ($type) {
            'day' => [$anchor, $anchor, 'Daily Financial Report'],
            'month' => [$anchor->startOfMonth(), $anchor->endOfMonth(), 'Monthly Financial Report'],
            'year' => [$anchor->startOfYear(), $anchor->endOfYear(), 'Yearly Financial Report'],
            default => throw new \InvalidArgumentException("Unknown report type {$type}"),
        };

        $summary = $this->summary($from, $to);

        $rowsFrom = $type === 'day' ? $anchor->subDays(13) : $from;
        $daily = $this->dailySeries($rowsFrom, $to);

        $rows = $type === 'year' ? $this->monthlyFromDaily($daily) : $daily;
        $periodDaily = $type === 'day' ? array_filter($daily, fn ($_, $d) => $d === $anchor->toDateString(), ARRAY_FILTER_USE_BOTH) : $daily;

        return [
            'type' => $type,
            'title' => $title,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'label' => match ($type) {
                'day' => $anchor->format('l, j F Y'),
                'month' => $anchor->format('F Y'),
                'year' => $anchor->format('Y'),
            },
            'report' => $summary,
            'rows' => $rows,
            'stats' => $this->dayStats($periodDaily, $from, $to),
            'lowest_highest_days' => $type !== 'day',
        ];
    }

    /** Every unpaid / part-paid active order, as of now (dashboard card). */
    public function outstandingNow(): array
    {
        $row = Transaction::active()->whereColumn('total_khr', '>', 'paid_khr')
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(total_khr - paid_khr), 0) AS amount')->first();

        return ['count' => (int) $row->n, 'amount_khr' => bcadd((string) $row->amount, '0', 2)];
    }

    /**
     * One row per calendar day between $from and $to (days with no activity are zero).
     * Method columns are revenue valued in KHR (credited_khr); `income` also subtracts refunds paid that day.
     *
     * @return array<string, array<string, mixed>>
     */
    public function dailySeries(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = $this->d($from);
        $to = $this->d($to);
        $codes = PaymentMethod::pluck('code', 'id');

        $blank = ['income' => '0.00', 'gross' => '0.00', 'refunds' => '0.00', 'expenses' => '0.00', 'payments' => 0, 'net' => '0.00'];
        foreach ($codes as $code) {
            $blank[$code] = '0.00';
        }

        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $days[$day->toDateString()] = $blank;
        }

        $payments = Payment::received()->whereBetween('paid_date', [$from, $to])
            ->selectRaw('paid_date AS d, payment_method_id AS m, COUNT(*) AS n, COALESCE(SUM(credited_khr),0) AS c')
            ->groupBy('paid_date', 'payment_method_id')->get();
        foreach ($payments as $p) {
            $key = CarbonImmutable::parse($p->d)->toDateString();
            $code = $codes[$p->m];
            $days[$key][$code] = Money::add($days[$key][$code], $p->c);
            $days[$key]['gross'] = Money::add($days[$key]['gross'], $p->c);
            $days[$key]['payments'] += (int) $p->n;
        }

        $refunds = Payment::where('status', PaymentStatus::Refunded->value)->whereBetween('refunded_date', [$from, $to])
            ->selectRaw('refunded_date AS d, COALESCE(SUM(credited_khr),0) AS c')->groupBy('refunded_date')->get();
        foreach ($refunds as $r) {
            $key = CarbonImmutable::parse($r->d)->toDateString();
            $days[$key]['refunds'] = Money::add($days[$key]['refunds'], $r->c);
        }

        $expenses = Expense::active()->whereBetween('expense_date', [$from, $to])
            ->selectRaw('expense_date AS d, COALESCE(SUM(amount_khr),0) AS e')->groupBy('expense_date')->get();
        foreach ($expenses as $e) {
            $key = CarbonImmutable::parse($e->d)->toDateString();
            $days[$key]['expenses'] = Money::add($days[$key]['expenses'], $e->e);
        }

        foreach ($days as $key => $row) {
            $days[$key]['income'] = Money::sub($row['gross'], $row['refunds']);
            $days[$key]['net'] = Money::sub($days[$key]['income'], $row['expenses']);
        }

        return $days;
    }

    /**
     * Roll a daily series up into months ('Y-m' keys).
     *
     * @param  array<string, array<string, mixed>>  $daily
     * @return array<string, array<string, mixed>>
     */
    public function monthlyFromDaily(array $daily): array
    {
        $months = [];
        foreach ($daily as $date => $row) {
            $key = substr($date, 0, 7);
            if (! isset($months[$key])) {
                $months[$key] = array_map(fn ($v) => is_int($v) ? 0 : '0.00', $row);
            }
            foreach ($row as $col => $value) {
                $months[$key][$col] = is_int($value) ? $months[$key][$col] + $value : Money::add($months[$key][$col], $value);
            }
        }

        return $months;
    }

    /**
     * Highest / lowest revenue day among days that actually had sales, plus average per calendar day elapsed.
     *
     * @param  array<string, array<string, mixed>>  $daily
     * @return array{highest: ?array, lowest: ?array, average_khr: string, active_days: int}
     */
    public function dayStats(array $daily, CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $active = array_filter($daily, fn ($r) => $r['payments'] > 0);

        $highest = $lowest = null;
        foreach ($active as $date => $row) {
            if ($highest === null || Money::gt($row['income'], $highest['income'])) {
                $highest = ['date' => $date, 'income' => $row['income']];
            }
            if ($lowest === null || Money::lt($row['income'], $lowest['income'])) {
                $lowest = ['date' => $date, 'income' => $row['income']];
            }
        }

        $from = CarbonImmutable::parse($this->d($from));
        $to = CarbonImmutable::parse($this->d($to));
        $until = $to->min(CarbonImmutable::today());
        $elapsed = $until->lt($from) ? 1 : (int) $from->diffInDays($until) + 1;
        $total = Money::sum(array_column($daily, 'income'));

        return [
            'highest' => $highest,
            'lowest' => $lowest,
            'average_khr' => Money::div($total, (string) max(1, $elapsed), 2),
            'active_days' => count($active),
        ];
    }

    private function d(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : CarbonImmutable::parse($date)->toDateString();
    }
}
