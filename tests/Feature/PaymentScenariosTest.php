<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/**
 * Spec scenarios 1-6: how payments are recorded and dated.
 */
class PaymentScenariosTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_transaction_gets_system_generated_id_date_time_and_employee(): void
    {
        $this->assertSame('Asia/Phnom_Penh', config('app.timezone'));

        $staff = $this->employee();
        $t = $this->order([['wash', 1]], by: $staff);

        $this->assertSame('LND-20261210-0001', $t->code);
        $this->assertSame('2026-12-10', $t->transaction_date->toDateString());
        $this->assertSame('18:35', $t->transacted_at->format('H:i'));
        $this->assertSame(10, $t->day);
        $this->assertSame(12, $t->month);
        $this->assertSame(2026, $t->year);
        $this->assertSame($staff->id, $t->created_by);
    }

    public function test_business_day_follows_cambodia_time_not_utc(): void
    {
        // 23:30 in Phnom Penh is 16:30 UTC the same day; 00:30 is 17:30 UTC the previous day.
        $this->day('2026-12-10', '23:30:00');
        $late = $this->order();
        $this->day('2026-12-11', '00:30:00');
        $early = $this->order();

        $this->assertSame('2026-12-10', $late->transaction_date->toDateString());
        $this->assertSame('LND-20261210-0001', $late->code);
        $this->assertSame('2026-12-11', $early->transaction_date->toDateString());
        $this->assertSame('LND-20261211-0001', $early->code, 'the sequence restarts at 0001 each Cambodian day');
    }

    // 1
    public function test_customer_pays_with_khr_cash(): void
    {
        $t = $this->order([['wash', 2]]); // 12,000
        $p = $this->pay($t, 'khr_cash', '12000');

        $this->assertSame('KHR', $p->currency->value);
        $this->assertSame('12000.00', $p->amount);
        $this->assertSame('12000.00', $p->credited_khr);
        $this->assertSame(PaymentStatus::Confirmed, $p->status);
        $this->assertSame('2026-12-10', $p->paid_date->toDateString());
        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);

        $r = $this->report('2026-12-10');
        $this->assertSame('12000.00', $r['methods']['khr_cash']['received']);
        $this->assertSame('0.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('0.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame('12000.00', $r['net']['KHR']);
        $this->assertSame('0.00', $r['net']['USD']);
    }

    // 2
    public function test_customer_pays_with_usd_cash_and_the_original_currency_is_kept(): void
    {
        $t = $this->order([['wash', 2]]); // 12,000 = $3.00 at 4,000
        $p = $this->pay($t, 'usd_cash', '3.00');

        $this->assertSame('USD', $p->currency->value);
        $this->assertSame('3.00', $p->amount, 'original USD amount is preserved');
        $this->assertSame('4000.0000', $p->exchange_rate);
        $this->assertSame('12000.00', $p->amount_khr);
        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);

        $r = $this->report('2026-12-10');
        $this->assertSame('3.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('3.00', $r['net']['USD']);
        $this->assertSame('0.00', $r['net']['KHR'], 'USD income is never mixed into KHR');
        $this->assertSame('12000.00', $r['net_khr_estimate']);
    }

    // 3
    public function test_customer_pays_with_aba_khqr_and_nothing_is_assumed_until_it_is_entered(): void
    {
        $unpaid = $this->order([['wash_dry', 1]]); // 9,000, nobody has confirmed anything
        $this->assertSame(SettlementStatus::Unpaid, $unpaid->payment_status);
        $this->assertSame('0.00', $unpaid->paid_khr);
        $this->assertSame(0, Payment::count());
        $this->assertSame('0.00', $this->report('2026-12-10')['methods']['aba_khqr']['received']);

        $p = $this->pay($unpaid, 'aba_khqr', '9000', reference: 'ABA-TRX-001');

        $this->assertSame('manual', $p->provider);
        $this->assertSame(PaymentStatus::Confirmed, $p->status);
        $this->assertSame(SettlementStatus::Paid, $unpaid->refresh()->payment_status);
        $this->assertSame('9000.00', $this->report('2026-12-10')['methods']['aba_khqr']['received']);
    }

    public function test_the_same_aba_reference_cannot_be_recorded_twice(): void
    {
        $this->pay($this->order([['wash', 1]]), 'aba_khqr', '6000', reference: 'ABA-DUP');

        try {
            $this->pay($this->order([['wash', 1]]), 'aba_khqr', '6000', reference: 'ABA-DUP');
            $this->fail('A duplicate reference should be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reference', $e->errors());
        }
        $this->assertSame(1, Payment::count());
    }

    // 4
    public function test_partial_payment_with_two_methods_and_remaining_balance(): void
    {
        $t = $this->order([['wash_dry', 2]], extra: ['additional_charge' => '2000']); // 18,000 + 2,000
        $this->assertSame('20000.00', $t->total_khr);

        $this->pay($t, 'aba_khqr', '10000');
        $t->refresh();
        $this->assertSame(SettlementStatus::Partial, $t->payment_status);
        $this->assertSame('10000.00', $t->balanceKhr());

        $this->pay($t, 'khr_cash', '10000');
        $t->refresh();
        $this->assertSame(SettlementStatus::Paid, $t->payment_status);
        $this->assertSame('0.00', $t->balanceKhr());
        $this->assertSame(2, $t->payments()->count(), 'each payment is its own record');

        $r = $this->report('2026-12-10');
        $this->assertSame('10000.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame('10000.00', $r['methods']['khr_cash']['received']);
    }

    public function test_an_order_created_with_payments_saves_everything_or_nothing(): void
    {
        $t = $this->order([['wash', 1]], payments: [
            ['method' => 'aba_khqr', 'amount' => '2000'],
            ['method' => 'khr_cash', 'amount' => '4000'],
        ]);
        $this->assertSame(SettlementStatus::Paid, $t->payment_status);
        $this->assertSame(2, $t->payments->count());

        $before = [Transaction::count(), Payment::count()];
        try {
            $this->order([['wash', 1]], payments: [
                ['method' => 'khr_cash', 'amount' => '4000'],
                ['method' => 'aba_khqr', 'amount' => '999999'], // an ABA payment can never exceed the balance -> fails
            ]);
            $this->fail('Overpaying by ABA must fail.');
        } catch (ValidationException) {
        }
        $this->assertSame($before, [Transaction::count(), Payment::count()], 'a failed save leaves nothing behind');
    }

    // 5
    public function test_remaining_balance_paid_on_another_day_counts_on_that_day(): void
    {
        $this->day('2026-12-10', '09:00:00');
        $t = $this->order([['wash_dry', 2]], extra: ['additional_charge' => '2000']); // 20,000
        $this->pay($t, 'khr_cash', '10000');

        $this->day('2026-12-11', '16:20:00');
        $this->pay($t->refresh(), 'aba_khqr', '10000');

        $d10 = $this->report('2026-12-10');
        $d11 = $this->report('2026-12-11');

        $this->assertSame('10000.00', $d10['methods']['khr_cash']['received']);
        $this->assertSame('0.00', $d10['methods']['aba_khqr']['received']);
        $this->assertSame(1, $d10['transactions']['count']);

        $this->assertSame('0.00', $d11['methods']['khr_cash']['received']);
        $this->assertSame('10000.00', $d11['methods']['aba_khqr']['received'], 'the payment belongs to the day it was received');
        $this->assertSame(0, $d11['transactions']['count'], 'no order was created on the 11th');

        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);
    }

    // 6
    public function test_several_customers_on_the_same_day(): void
    {
        $this->order([['wash', 1]], extra: ['customer_name' => 'Sok', 'customer_phone' => '012 345 678'], payments: [['method' => 'khr_cash', 'amount' => '6000']]);
        $this->order([['dry', 1]], extra: ['customer_name' => 'Sok', 'customer_phone' => '012345678'], payments: [['method' => 'usd_cash', 'amount' => '1.00']]);
        $this->order([['wash_dry', 1]], extra: ['customer_name' => 'Dara', 'customer_phone' => '099111222'], payments: [['method' => 'aba_khqr', 'amount' => '9000']]);
        $walkIn = $this->order([['wash', 3]]);

        $this->assertSame(['LND-20261210-0001', 'LND-20261210-0002', 'LND-20261210-0003', 'LND-20261210-0004'], Transaction::orderBy('id')->pluck('code')->all());
        $this->assertNull($walkIn->customer_id, 'walk-ins need no registration');
        $this->assertSame(2, Customer::count(), 'the same phone number is the same customer');

        $r = $this->report('2026-12-10');
        $this->assertSame(4, $r['transactions']['count']);
        $this->assertSame(3, $r['transactions']['customers'], 'two identified customers + one walk-in');
        $this->assertSame(3, $r['payments_count']);
        $this->assertSame('6000.00', $r['methods']['khr_cash']['received']);
        $this->assertSame('1.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('9000.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame('18000.00', $r['outstanding_khr'], 'only the unpaid walk-in order is outstanding (3 x 6,000)');
    }

    public function test_riel_change_is_tracked_when_a_customer_pays_dollars_for_a_riel_price(): void
    {
        $t = $this->order([['wash', 1]]); // 6,000
        $p = $this->pay($t, 'usd_cash', '5.00'); // $5 = 20,000 -> change 14,000

        $this->assertSame('20000.00', $p->amount_khr);
        $this->assertSame('14000.00', $p->change_khr);
        $this->assertSame('6000.00', $p->credited_khr);
        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);

        $r = $this->report('2026-12-10');
        $this->assertSame('5.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('14000.00', $r['change_khr']);
        $this->assertSame('5.00', $r['net']['USD']);
        $this->assertSame('-14000.00', $r['net']['KHR'], 'the riel change left the KHR drawer');
        $this->assertSame('6000.00', $r['income_khr'], 'combined, the shop earned exactly the order price');
    }

    public function test_overpaying_by_riel_cash_needs_change_and_aba_can_never_overpay(): void
    {
        $t = $this->order([['wash', 1]]); // 6,000
        $p = $this->pay($t, 'khr_cash', '10000');
        $this->assertSame('4000.00', $p->change_khr);
        $this->assertSame('6000.00', $p->credited_khr);

        $t2 = $this->order([['wash', 1]]);
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'aba_khqr', '10000'));
        $this->assertValidationFails('change', fn () => $this->pay($t2, 'khr_cash', '10000', change: '1000'));
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'khr_cash', '0'));
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'khr_cash', '-5'));
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'khr_cash', '1500.5'), 'riel has no decimals');
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'usd_cash', '1.005'), 'dollars have two decimals at most');
        $this->assertValidationFails('amount', fn () => $this->pay($t2, 'khr_cash', 'abc'));
        $this->assertSame(0, $t2->payments()->count());
    }

    public function test_a_fully_paid_or_cancelled_order_accepts_no_more_payments(): void
    {
        $t = $this->order([['wash', 1]], payments: [['method' => 'khr_cash', 'amount' => '6000']]);
        $this->assertValidationFails('amount', fn () => $this->pay($t, 'khr_cash', '1000'));
    }

    public function test_every_payment_is_audited(): void
    {
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'khr_cash', '6000');

        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.created', 'auditable_id' => $t->id, 'user_id' => $this->owner->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment.recorded', 'auditable_type' => 'Payment', 'auditable_id' => $p->id, 'user_id' => $this->owner->id]);

        $this->expectException(\LogicException::class);
        AuditLog::first()->update(['description' => 'tampered']);
    }

    private function assertValidationFails(string $field, callable $fn, string $why = ''): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), $why ?: "expected an error on {$field}");

            return;
        }
        $this->fail("Expected a validation error on '{$field}'. {$why}");
    }
}
