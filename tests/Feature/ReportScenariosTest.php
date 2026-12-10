<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CashRegisterReconciliation;
use App\Models\Expense;
use App\Services\CashRegisterService;
use App\Services\ReportService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/**
 * Spec scenarios 7-12: expenses, the daily / monthly / yearly reports, and the cash register.
 * Every expected figure below is worked out by hand in the comments.
 */
class ReportScenariosTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    private function reg(string $code): CashRegister
    {
        return CashRegister::where('code', $code)->firstOrFail();
    }

    // 7
    public function test_khr_expense_is_an_outflow_never_negative_revenue(): void
    {
        $this->pay($this->order([['wash', 5]]), 'khr_cash', '30000');
        $e = $this->expense('khr_cash', '8000', 'Electricity', 'December bill');

        $this->assertSame('EXP-20261210-0001', $e->code);
        $this->assertSame('KHR', $e->currency->value);
        $this->assertSame('1.0000', $e->exchange_rate);
        $this->assertSame('8000.00', $e->amount_khr);

        $r = $this->report('2026-12-10');
        $this->assertSame('30000.00', $r['methods']['khr_cash']['received'], 'income is untouched by expenses');
        $this->assertSame('8000.00', $r['expenses']['KHR']);
        $this->assertSame('0.00', $r['expenses']['USD']);
        $this->assertSame(1, $r['expenses']['count']);
        $this->assertSame('22000.00', $r['net']['KHR']); // 30,000 - 8,000
        $this->assertSame('30000.00', $r['income_khr']);
        $this->assertSame('22000.00', $r['net_khr_estimate']);
        $this->assertSame('Electricity', $r['expenses']['by_category'][0]['name']);
        $this->assertSame('8000.00', $r['expenses']['by_category'][0]['KHR']);
    }

    // 8
    public function test_usd_expense_stays_in_dollars_and_stores_the_rate_used(): void
    {
        $this->pay($this->order([['wash', 2]]), 'usd_cash', '3.00'); // $3.00 = 12,000
        $e = $this->expense('usd_cash', '1.50', 'Detergent and washing supplies');

        $this->assertSame('USD', $e->currency->value);
        $this->assertSame('4000.0000', $e->exchange_rate);
        $this->assertSame('6000.00', $e->amount_khr);

        $r = $this->report('2026-12-10');
        $this->assertSame('1.50', $r['expenses']['USD']);
        $this->assertSame('0.00', $r['expenses']['KHR'], 'a dollar expense never lands in the riel column');
        $this->assertSame('1.50', $r['net']['USD']); // 3.00 - 1.50
        $this->assertSame('0.00', $r['net']['KHR']);
        $this->assertSame('6000.00', $r['expenses']['khr_equiv']);
        $this->assertSame('6000.00', $r['net_khr_estimate']); // 12,000 - 6,000
    }

    public function test_an_expense_paid_from_the_aba_account_reduces_the_riel_net_and_the_aba_balance(): void
    {
        $this->pay($this->order([['wash_dry', 1]]), 'aba_khqr', '9000');
        $this->expense('aba_khr', '3000', 'Other expenses');

        $r = $this->report('2026-12-10');
        $this->assertSame('6000.00', $r['net']['KHR']);
        $this->assertSame('3000.00', $r['expenses']['by_source']['aba_khr']);
    }

    public function test_expense_input_is_validated(): void
    {
        foreach ([
            ['0', 'amount'], ['-5', 'amount'], ['abc', 'amount'], ['1500.5', 'amount'], ['', 'amount'],
        ] as [$amount, $field]) {
            try {
                $this->expense('khr_cash', $amount);
                $this->fail("Amount '{$amount}' should have been refused.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }

        try {
            $this->expense('usd_cash', '1.234');
            $this->fail('Three decimals of dollars should be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        try {
            $this->expense('khr_cash', '5000', 'Electricity', ' ');
            $this->fail('An expense needs a description.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('description', $e->errors());
        }

        $this->assertSame(0, Expense::count());
    }

    // 9
    public function test_daily_report_is_correct_for_a_busy_day(): void
    {
        $this->order([['wash', 2]], [['method' => 'khr_cash', 'amount' => '12000']]);              // A  12,000 paid in cash
        $this->order([['wash_dry', 1]], [['method' => 'aba_khqr', 'amount' => '9000']]);           // B   9,000 paid by ABA
        $this->order([['wash', 1]], [['method' => 'usd_cash', 'amount' => '1.50']]);               // C   6,000 paid $1.50
        $this->order([['wash_dry', 2]], [['method' => 'khr_cash', 'amount' => '10000']]);          // D  18,000, 10,000 paid
        $this->order([['dry', 1]]);                                                                  // E   4,000 unpaid
        $this->expense('khr_cash', '5000');
        $this->expense('usd_cash', '0.50'); // = 2,000 at 4,000

        $r = $this->report('2026-12-10');

        $this->assertSame('22000.00', $r['methods']['khr_cash']['received']); // 12,000 + 10,000
        $this->assertSame(2, $r['methods']['khr_cash']['payments']);
        $this->assertSame('9000.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame('1.50', $r['methods']['usd_cash']['received']);
        $this->assertSame(4, $r['payments_count']);

        $this->assertSame(5, $r['transactions']['count']);
        $this->assertSame(5, $r['transactions']['customers'], 'five walk-ins');
        $this->assertSame('49000.00', $r['transactions']['ordered_khr']); // 12+9+6+18+4 thousand
        $this->assertSame('12000.00', $r['outstanding_khr']); // D still owes 8,000 + E owes 4,000

        $this->assertSame('26000.00', $r['net']['KHR']); // 22,000 + 9,000 - 5,000
        $this->assertSame('1.00', $r['net']['USD']);     // 1.50 - 0.50
        $this->assertSame('37000.00', $r['income_khr']); // 22,000 + 9,000 + 6,000
        $this->assertSame('7000.00', $r['expenses']['khr_equiv']); // 5,000 + 2,000
        $this->assertSame('30000.00', $r['net_khr_estimate']);

        // The page / PDF data comes from the same numbers
        $page = app(ReportService::class)->periodReport('day', '2026-12-10');
        $this->assertSame('Daily Financial Report', $page['title']);
        $this->assertCount(14, $page['rows'], 'trend covers the 14 days ending on that date');
        $this->assertSame('37000.00', $page['rows']['2026-12-10']['income']);
        $this->assertSame('30000.00', $page['rows']['2026-12-10']['net']);
        $this->assertSame('0.00', $page['rows']['2026-12-09']['income']);
        $this->assertSame('37000.00', $page['stats']['highest']['income']);

        $quiet = $this->report('2026-12-11');
        $this->assertSame('0.00', $quiet['net']['KHR']);
        $this->assertSame(0, $quiet['payments_count']);
    }

    // 10
    public function test_monthly_report_counts_exactly_the_days_of_that_month(): void
    {
        $this->day('2026-11-30', '23:50:00');
        $this->order([['dry', 1]], [['method' => 'khr_cash', 'amount' => '4000']]); // November: excluded

        $this->day('2026-12-01', '08:00:00');
        $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]);

        $this->day('2026-12-15', '12:00:00');
        $this->order([['dry', 2]], [['method' => 'usd_cash', 'amount' => '2.00']]); // 8,000 = $2.00
        $this->expense('khr_cash', '3000');

        $this->day('2026-12-31', '23:55:00');
        $this->order([['wash_dry', 1]], [['method' => 'aba_khqr', 'amount' => '9000']]);

        $this->day('2027-01-01', '00:05:00');
        $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]); // January: excluded

        $this->day('2026-12-31', '23:59:00'); // "today" for the average-per-day calculation
        $page = app(ReportService::class)->periodReport('month', '2026-12-15');
        $r = $page['report'];

        $this->assertSame('December 2026', $page['label']);
        $this->assertSame('6000.00', $r['methods']['khr_cash']['received']);
        $this->assertSame('2.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('9000.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame(3, $r['payments_count']);
        $this->assertSame(3, $r['transactions']['count']);
        $this->assertSame('12000.00', $r['net']['KHR']); // 6,000 + 9,000 - 3,000
        $this->assertSame('2.00', $r['net']['USD']);
        $this->assertSame('23000.00', $r['income_khr']); // 6,000 + 8,000 + 9,000
        $this->assertSame('20000.00', $r['net_khr_estimate']);

        $this->assertCount(31, $page['rows'], 'one row per calendar day');
        $this->assertSame('23000.00', Money::sum(array_column($page['rows'], 'income')), 'the daily rows add up to the month');
        $this->assertSame('6000.00', $page['rows']['2026-12-01']['income']);
        $this->assertSame('0.00', $page['rows']['2026-12-02']['income']);
        $this->assertSame('9000.00', $page['rows']['2026-12-31']['income']);

        $this->assertSame('2026-12-31', $page['stats']['highest']['date']);
        $this->assertSame('2026-12-01', $page['stats']['lowest']['date']);
        $this->assertSame('741.94', $page['stats']['average_khr']); // 23,000 / 31 days

        $this->assertSame('4000.00', $this->report('2026-11-01', '2026-11-30')['methods']['khr_cash']['received']);
    }

    // 11
    public function test_yearly_report_is_correct_and_months_add_up_to_the_year(): void
    {
        $paid = function (string $date, array $items, string $method, string $amount) {
            $this->day($date, '11:00:00');

            return $this->order($items, [['method' => $method, 'amount' => $amount]]);
        };

        $paid('2025-12-31', [['wash', 1]], 'khr_cash', '6000');   // 2025: excluded
        $paid('2026-01-10', [['wash', 1]], 'khr_cash', '6000');
        $paid('2026-01-20', [['wash_dry', 1]], 'aba_khqr', '9000');
        $paid('2026-06-05', [['wash', 2]], 'usd_cash', '3.00');    // 12,000
        $this->expense('khr_cash', '2000');
        $paid('2026-12-10', [['dry', 1]], 'khr_cash', '4000');
        $paid('2027-01-01', [['wash', 1]], 'khr_cash', '6000');   // 2027: excluded

        $page = app(ReportService::class)->periodReport('year', '2026-06-01');
        $r = $page['report'];

        $this->assertSame('2026', $page['label']);
        $this->assertSame('10000.00', $r['methods']['khr_cash']['received']); // 6,000 + 4,000
        $this->assertSame('9000.00', $r['methods']['aba_khqr']['received']);
        $this->assertSame('3.00', $r['methods']['usd_cash']['received']);
        $this->assertSame('17000.00', $r['net']['KHR']); // 10,000 + 9,000 - 2,000
        $this->assertSame('3.00', $r['net']['USD']);
        $this->assertSame('31000.00', $r['income_khr']); // 6,000 + 9,000 + 12,000 + 4,000
        $this->assertSame('29000.00', $r['net_khr_estimate']);

        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_keys($page['rows']));
        $this->assertSame('15000.00', $page['rows']['2026-01']['income']);
        $this->assertSame('0.00', $page['rows']['2026-02']['income']);
        $this->assertSame('12000.00', $page['rows']['2026-06']['income']);
        $this->assertSame('2000.00', $page['rows']['2026-06']['expenses']);
        $this->assertSame('10000.00', $page['rows']['2026-06']['net']);
        $this->assertSame('4000.00', $page['rows']['2026-12']['income']);
        $this->assertSame('31000.00', Money::sum(array_column($page['rows'], 'income')));

        // year-on-year comparison uses the very same function
        $previous = app(ReportService::class)->periodReport('year', '2025-06-01')['report'];
        $this->assertSame('6000.00', $previous['methods']['khr_cash']['received']);
        $this->assertSame('6000.00', $previous['income_khr']);
    }

    // 12
    public function test_cash_register_closing_balance_per_account(): void
    {
        $service = app(CashRegisterService::class);
        $khr = $this->reg('khr_cash');
        $usd = $this->reg('usd_cash');
        $aba = $this->reg('aba_khr');

        $service->setStartingBalance($khr, '50000', '2026-12-10', $this->owner);

        $this->order([['wash', 3]], [['method' => 'khr_cash', 'amount' => '20000']], ['additional_charge' => '2000']); // total 20,000
        $this->order([['wash', 1]], [['method' => 'usd_cash', 'amount' => '5.00']]);  // $5 for 6,000: 14,000 riel change from the KHR drawer
        $this->order([['wash_dry', 1]], [['method' => 'aba_khqr', 'amount' => '9000']]);
        $this->expense('khr_cash', '8000');
        $this->expense('aba_khr', '3000', 'Other expenses');
        $this->expense('usd_cash', '1.00');
        $service->addMovement($khr, 'out', '10000', 'owner_withdrawal', 'owner took cash', $this->owner);

        $k = $service->summary($khr, '2026-12-10');
        $this->assertSame('50000.00', $k['opening']);
        $this->assertSame('20000.00', $k['flows']['received']);
        $this->assertSame('14000.00', $k['flows']['change_out']);
        $this->assertSame('8000.00', $k['flows']['expenses_out']);
        $this->assertSame('10000.00', $k['flows']['manual_out']);
        $this->assertSame('38000.00', $k['expected_closing'], '50,000 + 20,000 - 14,000 - 8,000 - 10,000');

        $u = $service->summary($usd, '2026-12-10');
        $this->assertSame('5.00', $u['flows']['received']);
        $this->assertSame('1.00', $u['flows']['expenses_out']);
        $this->assertSame('4.00', $u['expected_closing']);

        $a = $service->summary($aba, '2026-12-10');
        $this->assertSame('9000.00', $a['flows']['received']);
        $this->assertSame('6000.00', $a['expected_closing']);

        // The owner counts the cash drawer: 1,000 riel short
        $rec = $service->reconcile($khr, '2026-12-10', '37000', 'counted at closing', $this->owner);
        $this->assertSame('38000.00', $rec->expected_closing);
        $this->assertSame('37000.00', $rec->actual_balance);
        $this->assertSame('-1000.00', $rec->difference);
        $this->assertSame('0.00', $service->reconcile($usd, '2026-12-10', '4.00', null, $this->owner)->difference);
        $service->reconcile($aba, '2026-12-10', '6000', null, $this->owner);
        $this->assertSame('-1000.00', $service->summary($khr, '2026-12-10')['difference']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'cash_register.reconciled', 'user_id' => $this->owner->id]);

        // Tomorrow starts from what was COUNTED, not from what was expected
        $this->day('2026-12-11', '09:00:00');
        $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]);
        $next = $service->summary($khr, '2026-12-11');
        $this->assertSame('37000.00', $next['opening']);
        $this->assertSame('43000.00', $next['expected_closing']);
        $this->assertNull($next['difference'], 'not reconciled yet');
        $this->assertSame('4.00', $service->summary($usd, '2026-12-11')['opening']);
        $this->assertSame('6000.00', $service->summary($aba, '2026-12-11')['opening']);

        // A day nobody reconciled still carries forward correctly
        $this->assertSame('43000.00', $service->summary($khr, '2026-12-12')['opening']);
    }

    public function test_reconciling_again_updates_the_same_record_and_bad_input_is_refused(): void
    {
        $service = app(CashRegisterService::class);
        $khr = $this->reg('khr_cash');
        $this->pay($this->order([['wash', 1]]), 'khr_cash', '6000');

        $service->reconcile($khr, '2026-12-10', '5000', null, $this->owner);
        $second = $service->reconcile($khr, '2026-12-10', '6000', 'recounted', $this->owner);

        $this->assertSame(1, CashRegisterReconciliation::where('cash_register_id', $khr->id)->count());
        $this->assertSame('0.00', $second->difference);

        foreach (['-1', 'abc', '', '100.5'] as $bad) {
            try {
                $service->reconcile($khr, '2026-12-10', $bad, null, $this->owner);
                $this->fail("Counted amount '{$bad}' should be refused.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('actual', $e->errors());
            }
        }

        $this->expectException(ValidationException::class); // tomorrow has not happened yet
        $service->reconcile($khr, '2026-12-11', '6000', null, $this->owner);
    }

    public function test_the_starting_balance_is_where_the_money_count_begins(): void
    {
        $service = app(CashRegisterService::class);
        $khr = $this->reg('khr_cash');
        $service->setStartingBalance($khr, '100000', '2026-12-10', $this->owner);

        $this->assertSame('100000.00', $service->summary($khr, '2026-12-10')['opening']);
        $this->assertSame('100000.00', $service->summary($khr, '2026-12-11')['opening']);

        $this->pay($this->order([['wash', 1]]), 'khr_cash', '6000');
        $this->assertSame('106000.00', $service->summary($khr, '2026-12-11')['opening']);
    }

    public function test_only_an_admin_can_touch_the_cash_register(): void
    {
        $service = app(CashRegisterService::class);
        $khr = $this->reg('khr_cash');
        $staff = $this->employee(canRecordExpenses: true);

        foreach ([
            fn () => $service->reconcile($khr, '2026-12-10', '1000', null, $staff),
            fn () => $service->addMovement($khr, 'out', '1000', 'owner_withdrawal', null, $staff),
            fn () => $service->setStartingBalance($khr, '1000', '2026-12-10', $staff),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('An employee must not be able to do this.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0, CashRegisterReconciliation::count());
        $this->assertSame('0.00', $service->summary($khr, '2026-12-10')['opening']);
    }
}
