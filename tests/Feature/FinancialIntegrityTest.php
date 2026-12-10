<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use App\Models\AuditLog;
use App\Models\CashRegister;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Transaction;
use App\Services\CashRegisterService;
use App\Services\ExchangeRateService;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Services\TransactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/**
 * Spec scenarios 13 and 15: history is frozen when the exchange rate changes,
 * and cancelled / voided / refunded money is always visible, never silently dropped.
 */
class FinancialIntegrityTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    private function usdRegisterDay(string $date): array
    {
        $register = CashRegister::where('code', 'usd_cash')->firstOrFail();

        return Arr::except(app(CashRegisterService::class)->summary($register, $date), ['register', 'reconciliation']);
    }

    // 13
    public function test_changing_the_exchange_rate_never_alters_past_figures(): void
    {
        $this->day('2026-12-10', '10:00:00');
        $paid = $this->order([['wash', 2]], [['method' => 'usd_cash', 'amount' => '3.00']]); // 12,000 at 4,000
        $this->expense('usd_cash', '1.00');                                                    // 4,000 at 4,000
        $unpaid = $this->order([['wash_dry', 1]]);                                              // 9,000

        $reports = app(ReportService::class);
        $before = [
            'day' => $this->report('2026-12-10'),
            'month' => $this->report('2026-12-01', '2026-12-31'),
            'year' => $this->report('2026-01-01', '2026-12-31'),
            'page' => $reports->periodReport('month', '2026-12-10'),
            'register' => $this->usdRegisterDay('2026-12-10'),
        ];

        // The admin changes the rate later the same day; nothing already recorded may move.
        $this->day('2026-12-10', '19:00:00'); // after the opening rate was seeded at 18:35
        $this->setRate('4200');

        $this->assertSame($before['day'], $this->report('2026-12-10'));
        $this->assertSame($before['month'], $this->report('2026-12-01', '2026-12-31'));
        $this->assertSame($before['year'], $this->report('2026-01-01', '2026-12-31'));
        $this->assertSame($before['page'], $reports->periodReport('month', '2026-12-10'));
        $this->assertSame($before['register'], $this->usdRegisterDay('2026-12-10'));

        // ...and the next morning too (only the "average so far" of a running month moves with the calendar).
        $this->day('2026-12-11', '09:00:00');
        $this->assertSame($before['day'], $this->report('2026-12-10'));
        $this->assertSame($before['register'], $this->usdRegisterDay('2026-12-10'));

        $old = $paid->payments->first()->refresh();
        $this->assertSame('4000.0000', $old->exchange_rate);
        $this->assertSame('12000.00', $old->amount_khr);
        $this->assertSame('9000.00', $unpaid->refresh()->balanceKhr(), 'prices are in riel, so balances do not move with the rate');

        // New money uses the new rate, and only new money.
        $new = $this->pay($unpaid, 'usd_cash', '2.00');
        $this->assertSame('4200.0000', $new->exchange_rate);
        $this->assertSame('8400.00', $new->amount_khr);
        $this->assertSame('8400.00', $new->credited_khr);
        $this->assertSame(SettlementStatus::Partial, $unpaid->refresh()->payment_status);

        // Everything about the 10th is unchanged, except "still owed on that day's orders", which is "as of now" by definition
        // and correctly falls when the customer pays the next day.
        $this->assertSame(Arr::except($before['day'], 'outstanding_khr'), Arr::except($this->report('2026-12-10'), 'outstanding_khr'), 'the 10th is still exactly as it was');
        $this->assertSame('8400.00', $this->report('2026-12-11')['income_khr']);
        $month = $this->report('2026-12-01', '2026-12-31');
        $this->assertSame('20400.00', $month['income_khr']); // 12,000 at the old rate + 8,400 at the new
        $this->assertSame('16400.00', $month['net_khr_estimate']); // minus the 4,000 expense recorded at the old rate

        $log = AuditLog::where('event', 'exchange_rate.changed')->latest('id')->firstOrFail();
        $this->assertSame('4200.0000', $log->new_values['usd_to_khr']);
        $this->assertSame($this->owner->id, $log->user_id);
    }

    public function test_a_refund_returns_dollars_at_the_rate_the_customer_paid_with(): void
    {
        $this->day('2026-12-10');
        $p = $this->pay($this->order([['wash', 2]]), 'usd_cash', '3.00'); // 12,000 at 4,000

        $this->day('2026-12-11');
        $this->setRate('4400');
        $refunded = app(PaymentService::class)->refund($p, 'customer changed their mind', $this->owner);

        $this->assertSame('3.00', $refunded->refunded_amount, 'not 12,000 / 4,400 = $2.73');
    }

    public function test_editing_a_dollar_expense_keeps_the_rate_it_was_recorded_with(): void
    {
        $e = $this->expense('usd_cash', '1.00');
        $this->setRate('4500');

        $edited = app(ExpenseService::class)->update($e, [
            'description' => 'corrected', 'category_id' => $e->expense_category_id, 'register_id' => $e->cash_register_id, 'amount' => '2.00',
        ], $this->owner);

        $this->assertSame('4000.0000', $edited->exchange_rate);
        $this->assertSame('8000.00', $edited->amount_khr);
        $this->assertDatabaseHas('audit_logs', ['event' => 'expense.updated', 'auditable_id' => $e->id]);
    }

    public function test_the_exchange_rate_is_range_checked_and_admin_only(): void
    {
        foreach (['999', '10001', 'abc', '-4000', ''] as $bad) {
            try {
                $this->setRate($bad);
                $this->fail("Rate '{$bad}' should be refused.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('rate', $e->errors());
            }
        }

        $this->expectException(AuthorizationException::class);
        app(ExchangeRateService::class)->set('4100', $this->employee(), null);
    }

    // 15
    public function test_a_voided_payment_is_never_income_but_stays_on_record(): void
    {
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'khr_cash', '6000');
        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);

        app(PaymentService::class)->void($p, 'typed the wrong order', $this->owner);

        $this->assertSame(PaymentStatus::Voided, $p->refresh()->status);
        $this->assertSame(SettlementStatus::Unpaid, $t->refresh()->payment_status);
        $this->assertSame('0.00', $t->paid_khr);
        $this->assertSame(1, Payment::count(), 'the row is kept');

        $r = $this->report('2026-12-10');
        $this->assertSame('0.00', $r['methods']['khr_cash']['received']);
        $this->assertSame('0.00', $r['net']['KHR']);
        $this->assertSame(1, $r['voided']['count'], 'but it is shown as voided');
        $this->assertSame('6000.00', $r['voided']['KHR']);

        $register = CashRegister::where('code', 'khr_cash')->first();
        $this->assertSame('0.00', app(CashRegisterService::class)->flows($register, '2026-12-10', '2026-12-10')['received']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment.voided', 'auditable_id' => $p->id]);

        try {
            app(PaymentService::class)->void($p->refresh(), 'again', $this->owner);
            $this->fail('A voided payment cannot be voided twice.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }
    }

    public function test_a_reason_is_required_to_void_refund_or_cancel(): void
    {
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'khr_cash', '6000');

        foreach ([
            fn () => app(PaymentService::class)->void($p, '', $this->owner),
            fn () => app(PaymentService::class)->refund($p, 'x', $this->owner),
            fn () => app(TransactionService::class)->cancel($t, '  ', $this->owner, true),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A reason of at least 3 characters is required.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('reason', $e->errors());
            }
        }

        $this->assertSame(PaymentStatus::Confirmed, $p->refresh()->status);
        $this->assertSame('active', $t->refresh()->status);
    }

    public function test_a_reference_can_be_reused_after_its_payment_was_voided(): void
    {
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'aba_khqr', '6000', reference: 'ABA-R1');
        app(PaymentService::class)->void($p, 'wrong customer', $this->owner);

        $again = $this->pay($t->refresh(), 'aba_khqr', '6000', reference: 'ABA-R1');
        $this->assertSame(PaymentStatus::Confirmed, $again->status);
    }

    public function test_a_refund_is_an_outflow_on_the_day_it_is_paid_and_the_original_day_is_untouched(): void
    {
        $this->day('2026-12-10', '10:00:00');
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'khr_cash', '6000');

        $this->day('2026-12-11', '10:00:00');
        $refunded = app(PaymentService::class)->refund($p, 'damaged clothes, money returned', $this->owner);

        $this->assertSame(PaymentStatus::Refunded, $refunded->status);
        $this->assertSame('2026-12-10', $refunded->paid_date->toDateString());
        $this->assertSame('2026-12-11', $refunded->refunded_date->toDateString());
        $this->assertSame('6000.00', $refunded->refunded_amount);
        $this->assertSame(SettlementStatus::Unpaid, $t->refresh()->payment_status, 'the order is owed again');

        $d10 = $this->report('2026-12-10');
        $this->assertSame('6000.00', $d10['methods']['khr_cash']['received']);
        $this->assertSame('0.00', $d10['refunds']['KHR']);
        $this->assertSame('6000.00', $d10['net']['KHR']);

        $d11 = $this->report('2026-12-11');
        $this->assertSame('0.00', $d11['methods']['khr_cash']['received']);
        $this->assertSame('6000.00', $d11['refunds']['KHR']);
        $this->assertSame(1, $d11['refunds']['count']);
        $this->assertSame('-6000.00', $d11['net']['KHR']);

        $month = $this->report('2026-12-01', '2026-12-31');
        $this->assertSame('0.00', $month['net']['KHR']);
        $this->assertSame('0.00', $month['income_khr']);

        $page = app(ReportService::class)->periodReport('month', '2026-12-11');
        $this->assertSame('-6000.00', $page['rows']['2026-12-11']['income']);

        $register = CashRegister::where('code', 'khr_cash')->first();
        $summary = app(CashRegisterService::class)->summary($register, '2026-12-11');
        $this->assertSame('6000.00', $summary['opening']);
        $this->assertSame('6000.00', $summary['flows']['refunds_out']);
        $this->assertSame('0.00', $summary['expected_closing']);

        try {
            app(PaymentService::class)->refund($refunded, 'again', $this->owner);
            $this->fail('A refunded payment cannot be refunded twice.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }
        $this->pay($t->refresh(), 'aba_khqr', '6000'); // and the customer can pay again
        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);
    }

    public function test_refunding_a_dollar_payment_that_had_riel_change(): void
    {
        $this->day('2026-12-10');
        $p = $this->pay($this->order([['wash', 1]]), 'usd_cash', '5.00'); // $5 for 6,000; 14,000 riel change

        $this->day('2026-12-11');
        $refunded = app(PaymentService::class)->refund($p, 'order refunded', $this->owner);

        $this->assertSame('1.50', $refunded->refunded_amount, 'only the 6,000 the order kept goes back: $1.50');

        $month = $this->report('2026-12-01', '2026-12-31');
        $this->assertSame('3.50', $month['net']['USD']);    // 5.00 in, 1.50 out
        $this->assertSame('-14000.00', $month['net']['KHR']); // the change given
        $this->assertSame('0.00', $month['income_khr'], 'the shop earned nothing in the end');
    }

    public function test_cancelling_an_order_with_payments_needs_an_explicit_refund_and_keeps_every_record(): void
    {
        $this->day('2026-12-10', '10:00:00');
        $t = $this->order([['wash_dry', 2]], [
            ['method' => 'aba_khqr', 'amount' => '10000', 'reference' => 'ABA-C1'],
            ['method' => 'khr_cash', 'amount' => '10000'],
        ], ['additional_charge' => '2000']);

        $this->day('2026-12-11', '10:00:00');
        $service = app(TransactionService::class);

        try {
            $service->cancel($t, 'customer left', $this->owner, false);
            $this->fail('Money was received, so cancelling must demand an explicit refund.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('refund', $e->errors());
        }
        $this->assertSame('active', $t->refresh()->status);
        $this->assertSame(2, $t->payments()->where('status', 'confirmed')->count());

        $cancelled = $service->cancel($t, 'customer left', $this->owner, true);

        $this->assertTrue($cancelled->isCancelled());
        $this->assertSame('customer left', $cancelled->cancel_reason);
        $this->assertSame($this->owner->id, $cancelled->cancelled_by);
        $this->assertSame(2, $cancelled->payments()->where('status', 'refunded')->count());
        $this->assertSame(1, Transaction::count(), 'the order is kept');
        $this->assertSame(1, $cancelled->items()->count());

        $d10 = $this->report('2026-12-10');
        $this->assertSame('10000.00', $d10['methods']['aba_khqr']['received'], 'what was received on the 10th stays received');
        $this->assertSame('10000.00', $d10['methods']['khr_cash']['received']);
        $this->assertSame(0, $d10['transactions']['count'], 'a cancelled order is not counted as a sale');
        $this->assertSame(1, $d10['transactions']['cancelled']);
        $this->assertSame('0.00', $d10['outstanding_khr']);

        $d11 = $this->report('2026-12-11');
        $this->assertSame(2, $d11['refunds']['count']);
        $this->assertSame('20000.00', $d11['refunds']['KHR']);
        $this->assertSame('-20000.00', $d11['net']['KHR']);

        $log = AuditLog::where('event', 'transaction.cancelled')->firstOrFail();
        $this->assertSame(2, $log->new_values['payments_refunded']);

        // dead orders accept nothing further
        foreach ([
            fn () => $this->pay($t->refresh(), 'khr_cash', '1000'),
            fn () => $service->cancel($t->refresh(), 'again', $this->owner, true),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A cancelled order must refuse this.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('transaction', $e->errors());
            }
        }
        $this->assertTrue(Gate::forUser($this->owner)->denies('update', $t));
    }

    public function test_cancelling_an_unpaid_order_needs_no_refund(): void
    {
        $t = $this->order([['wash', 1]]);
        $cancelled = app(TransactionService::class)->cancel($t, 'duplicate order', $this->owner);

        $this->assertTrue($cancelled->isCancelled());
        $r = $this->report('2026-12-10');
        $this->assertSame(0, $r['transactions']['count']);
        $this->assertSame(1, $r['transactions']['cancelled']);
        $this->assertSame('0.00', $r['outstanding_khr'], 'a cancelled order is not owed');
    }

    public function test_editing_an_order_can_never_drop_the_total_below_what_was_paid(): void
    {
        $t = $this->order([['wash_dry', 2]], [['method' => 'khr_cash', 'amount' => '18000']]); // paid in full

        try {
            app(TransactionService::class)->update($t, ['items' => [['service_id' => $this->serviceId('wash'), 'quantity' => '1']]], $this->owner);
            $this->fail('6,000 is less than the 18,000 already collected.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $this->assertSame('18000.00', $t->refresh()->total_khr);
    }

    public function test_a_price_change_does_not_rewrite_old_orders(): void
    {
        $t = $this->order([['wash', 1]]);
        Service::where('code', 'wash')->update(['price_khr' => 7000]);

        $this->assertSame('6000.00', $t->refresh()->total_khr);
        $this->assertSame('6000.00', $t->items->first()->unit_price_khr);
        $this->assertSame('7000.00', $this->order([['wash', 1]])->total_khr, 'only new orders use the new price');
    }
}
