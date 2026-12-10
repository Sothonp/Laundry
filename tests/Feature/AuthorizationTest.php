<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Livewire\Employees\Index;
use App\Livewire\Expenses\Index as ExpensesIndex;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Livewire\Transactions\Show;
use App\Models\AuditLog;
use App\Models\CashRegister;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CashRegisterService;
use App\Services\ExchangeRateService;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Services\TransactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/**
 * Spec scenario 14: employees cannot modify restricted records.
 * Checked at every layer: services, policies, routes and Livewire actions.
 */
class AuthorizationTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
        $this->staff = $this->employee();
    }

    /**
     * Run something an employee must not be able to do. However the refusal is surfaced (an exception,
     * a 403 response, or an error toast) is not the point: the assertions after each call prove nothing changed.
     */
    private function attempt(callable $fn): void
    {
        try {
            $fn();
        } catch (AuthorizationException|HttpException) {
            // refused, as expected
        }
    }

    private function assertRefused(callable $fn, string $what): void
    {
        try {
            $fn();
        } catch (AuthorizationException) {
            $this->assertTrue(true);

            return;
        }
        $this->fail("An employee was able to {$what}.");
    }

    public function test_an_employee_can_create_orders_and_record_payments(): void
    {
        $this->actingAs($this->staff);
        $t = $this->order([['wash', 1]], by: $this->staff);
        $p = $this->pay($t, 'khr_cash', '6000', by: $this->staff);

        $this->assertSame($this->staff->id, $t->created_by);
        $this->assertSame($this->staff->id, $p->recorded_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment.recorded', 'user_id' => $this->staff->id]);
    }

    public function test_an_employee_cannot_void_refund_cancel_or_edit_financial_records(): void
    {
        $t = $this->order([['wash', 1]], by: $this->staff);
        $p = $this->pay($t, 'khr_cash', '6000', by: $this->staff);
        $this->actingAs($this->staff);

        $this->assertRefused(fn () => app(PaymentService::class)->void($p, 'trying it', $this->staff), 'void a payment');
        $this->assertRefused(fn () => app(PaymentService::class)->refund($p, 'trying it', $this->staff), 'refund a payment');
        $this->assertRefused(fn () => app(TransactionService::class)->cancel($t, 'trying it', $this->staff, true), 'cancel an order');
        $this->assertRefused(fn () => app(TransactionService::class)->update($t, ['items' => [['service_id' => $this->serviceId('dry'), 'quantity' => '1']]], $this->staff), 'edit an order');

        $this->assertSame(PaymentStatus::Confirmed, $p->refresh()->status);
        $this->assertSame('active', $t->refresh()->status);
        $this->assertSame('6000.00', $t->total_khr);
        $this->assertSame(0, AuditLog::whereIn('event', ['payment.voided', 'payment.refunded', 'transaction.cancelled', 'transaction.updated'])->count());
    }

    public function test_an_employee_cannot_change_the_rate_the_cash_register_or_other_expenses(): void
    {
        $expense = $this->expense('khr_cash', '5000');
        $khr = CashRegister::where('code', 'khr_cash')->first();
        $rates = ExchangeRate::count();

        $this->assertRefused(fn () => app(ExchangeRateService::class)->set('4500', $this->staff), 'change the exchange rate');
        $this->assertRefused(fn () => app(CashRegisterService::class)->reconcile($khr, '2026-12-10', '1', null, $this->staff), 'reconcile the register');
        $this->assertRefused(fn () => app(ExpenseService::class)->update($expense, ['description' => 'x', 'category_id' => 1, 'register_id' => $khr->id, 'amount' => '1'], $this->employee(true)), 'edit an expense');
        $this->assertRefused(fn () => app(ExpenseService::class)->void($expense, 'trying it', $this->employee(true)), 'void an expense');

        $this->assertSame($rates, ExchangeRate::count());
        $this->assertSame('5000.00', $expense->refresh()->amount);
        $this->assertFalse($expense->isVoided());
    }

    public function test_recording_expenses_needs_the_permission_an_admin_grants(): void
    {
        $this->assertRefused(fn () => $this->expense('khr_cash', '1000', by: $this->staff), 'record an expense without permission');
        $this->assertSame(0, Expense::count());

        $allowed = $this->employee(canRecordExpenses: true);
        $e = $this->expense('khr_cash', '1000', by: $allowed);
        $this->assertSame($allowed->id, $e->recorded_by);
    }

    public function test_policies_agree_with_the_services(): void
    {
        $t = $this->order([['wash', 1]]);
        $p = $this->pay($t, 'khr_cash', '6000');
        $e = $this->expense('khr_cash', '1000');
        $admin = $this->owner;

        foreach (['update' => $t, 'cancel' => $t] as $ability => $model) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $model), "admin may {$ability}");
            $this->assertTrue(Gate::forUser($this->staff)->denies($ability, $model), "employee may not {$ability}");
        }
        foreach (['void', 'refund'] as $ability) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $p));
            $this->assertTrue(Gate::forUser($this->staff)->denies($ability, $p));
        }
        foreach (['update', 'void'] as $ability) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $e));
            $this->assertTrue(Gate::forUser($this->staff)->denies($ability, $e));
        }
        $this->assertTrue(Gate::forUser($this->staff)->allows('create', Transaction::class));
        $this->assertTrue(Gate::forUser($this->staff)->allows('create', Payment::class));
        $this->assertTrue(Gate::forUser($this->staff)->denies('viewAny', Expense::class));
        $this->assertTrue(Gate::forUser($this->employee(true))->allows('create', Expense::class));
    }

    public function test_admin_only_pages_return_403_for_employees_and_redirect_guests(): void
    {
        $t = $this->order([['wash', 1]]);
        $adminOnly = [
            route('dashboard'), route('payments.index'), route('cash-register'),
            route('reports.daily'), route('reports.monthly'), route('reports.yearly'),
            route('reports.daily.pdf'), route('reports.monthly.pdf'), route('reports.yearly.pdf'),
            route('services.index'), route('employees.index'), route('settings'), route('audit-log'),
            route('transactions.edit', $t->code),
        ];

        foreach ($adminOnly as $url) {
            auth()->logout();
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($this->staff)->get($url)->assertForbidden();
        }

        $this->actingAs($this->staff);
        foreach ([route('transactions.create'), route('transactions.index'), route('transactions.show', $t->code), route('receipts.show', $t->code)] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('expenses.index'))->assertForbidden();
        $this->actingAs($this->employee(true))->get(route('expenses.index'))->assertOk();
    }

    public function test_a_deactivated_account_is_signed_out_on_its_next_request(): void
    {
        $this->actingAs($this->staff);
        $this->get(route('transactions.create'))->assertOk();

        $this->staff->forceFill(['is_active' => false])->save();

        $this->get(route('transactions.create'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_livewire_actions_enforce_permissions_even_if_the_buttons_are_hidden(): void
    {
        $t = $this->order([['wash', 1]], by: $this->staff);
        $p = $this->pay($t, 'khr_cash', '6000', by: $this->staff);

        // Void / refund / cancel through the order page
        foreach ([['void', $p->id], ['refund', $p->id], ['cancel', null]] as [$type, $paymentId]) {
            $component = Livewire::actingAs($this->staff)->test(Show::class, ['transaction' => $t])
                ->call('openModal', $type, $paymentId)
                ->set('reason', 'trying it')
                ->set('refundPayments', true);
            $this->attempt(fn () => $component->call('confirmModal'));
        }
        $this->assertSame(PaymentStatus::Confirmed, $p->refresh()->status);
        $this->assertSame('active', $t->refresh()->status);

        // Editing or voiding an expense
        $expense = $this->expense('khr_cash', '5000');
        $allowed = $this->employee(canRecordExpenses: true);
        $this->attempt(fn () => Livewire::actingAs($allowed)->test(ExpensesIndex::class)->call('edit', $expense->id));
        $this->attempt(fn () => Livewire::actingAs($allowed)->test(ExpensesIndex::class)->set('voidingId', $expense->id)->set('reason', 'trying it')->call('confirmVoid'));
        $this->assertFalse($expense->refresh()->isVoided());

        // The settings page: even with the page already open, an employee's request is refused
        $rates = ExchangeRate::count();
        $page = Livewire::actingAs($this->owner)->test(SettingsIndex::class);
        $this->actingAs($this->staff);
        $this->attempt(fn () => $page->set('newRate', '4999')->call('saveRate'));
        $this->assertSame($rates, ExchangeRate::count());
        $this->assertSame('4000', rtrim(rtrim(app(ExchangeRateService::class)->current(), '0'), '.'));
    }

    public function test_admin_screens_cannot_create_accounts_or_services_for_an_employee(): void
    {
        $count = User::count();

        $employees = Livewire::actingAs($this->owner)->test(Index::class);
        $services = Livewire::actingAs($this->owner)->test(\App\Livewire\Services\Index::class);
        $this->actingAs($this->staff); // the session now belongs to an employee

        $this->attempt(fn () => $employees->set('name', 'Sneaky')->set('email', 'sneaky@example.test')->set('role', 'admin')->set('password', 'password123')->call('save'));
        $this->attempt(fn () => $services->set('name', 'Free wash')->set('price', '1')->call('save'));

        $this->assertSame($count, User::count());
        $this->assertSame(3, Service::count());
    }
}
