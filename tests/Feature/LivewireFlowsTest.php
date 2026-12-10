<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SettlementStatus;
use App\Livewire\Dashboard;
use App\Livewire\Transactions\Create;
use App\Livewire\Transactions\Show;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/** The cashier's screens, driven the way the buttons drive them. */
class LivewireFlowsTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_cashier_builds_an_order_and_takes_two_payments_on_the_new_transaction_screen(): void
    {
        $staff = $this->employee();
        $wash = $this->serviceId('wash');

        Livewire::actingAs($staff)->test(Create::class)
            ->call('addService', $wash)
            ->call('addService', $wash)                       // tapping again adds a second load
            ->set('customerName', 'Sok Dara')
            ->set('customerPhone', '012 345 678')
            ->call('selectMethod', 'aba_khqr')
            ->set('payAmount', '5000')->set('payReference', 'ABA-77')
            ->call('addPayment')
            ->assertHasNoErrors()
            ->assertSet('payAmount', '')
            ->call('selectMethod', 'khr_cash')
            ->set('payAmount', '10000')                       // 7,000 still owed, so 3,000 change
            ->call('addPayment')
            ->assertHasNoErrors()
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $t = Transaction::with('payments')->firstOrFail();
        $this->assertSame('12000.00', $t->total_khr);
        $this->assertSame(SettlementStatus::Paid, $t->payment_status);
        $this->assertSame($staff->id, $t->created_by);
        $this->assertSame('Sok Dara', Customer::firstOrFail()->name);
        $this->assertCount(2, $t->payments);
        $this->assertSame('3000.00', $t->payments->firstWhere('payment_method_id', PaymentMethod::where('code', 'khr_cash')->value('id'))->change_khr);
        $this->assertSame('ABA-77', $t->payments->firstWhere('reference', 'ABA-77')->reference);
    }

    public function test_selecting_aba_never_marks_an_order_paid_on_its_own(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))
            ->call('selectMethod', 'aba_khqr')
            ->call('save')
            ->assertRedirect();

        $t = Transaction::firstOrFail();
        $this->assertSame(SettlementStatus::Unpaid, $t->payment_status);
        $this->assertSame(0, $t->payments()->count());
    }

    public function test_an_amount_typed_but_not_confirmed_blocks_saving(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))
            ->call('selectMethod', 'khr_cash')
            ->set('payAmount', '6000')
            ->call('save')
            ->assertHasErrors('payAmount');

        $this->assertSame(0, Transaction::count());
    }

    public function test_an_empty_cart_cannot_be_saved(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)->call('save')->assertHasErrors('items');
        $this->assertSame(0, Transaction::count());
    }

    public function test_double_clicking_save_creates_one_order(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))
            ->call('save')->call('save');

        $this->assertSame(1, Transaction::count());
    }

    public function test_bad_payments_are_refused_on_screen(): void
    {
        $component = Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'));

        $component->call('selectMethod', 'aba_khqr')->set('payAmount', '99999')->call('addPayment')->assertHasErrors('payAmount');
        $component->set('payAmount', '')->call('selectMethod', 'khr_cash')->set('payAmount', 'abc')->call('addPayment')->assertHasErrors('payAmount');

        $component->call('selectMethod', 'aba_khqr')->set('payAmount', '2000')->set('payReference', 'DUP-1')->call('addPayment')->assertHasNoErrors();
        $component->set('payAmount', '1000')->set('payReference', 'DUP-1')->call('addPayment')->assertHasErrors('payReference');
        $component->assertCount('payments', 1);
    }

    public function test_cashier_records_the_rest_of_the_payment_from_the_order_page(): void
    {
        $staff = $this->employee();
        $t = $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '4500']], by: $staff); // 1,500 owed

        Livewire::actingAs($staff)->test(Show::class, ['transaction' => $t])
            ->set('payMethod', 'usd_cash')->set('payAmount', '0.50')   // $0.50 = 2,000; 500 riel change
            ->call('recordPayment')
            ->assertHasNoErrors();

        $this->assertSame(SettlementStatus::Paid, $t->refresh()->payment_status);
        $this->assertSame('500.00', $t->payments()->latest('id')->first()->change_khr);
    }

    public function test_admin_can_void_refund_and_cancel_from_the_order_page(): void
    {
        $t = $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]);
        $p = $t->payments->first();
        $page = fn () => Livewire::actingAs($this->owner)->test(Show::class, ['transaction' => $t->refresh()]);

        $page()->call('openModal', 'void', $p->id)->set('reason', '')->call('confirmModal');
        $this->assertSame(PaymentStatus::Confirmed, $p->refresh()->status, 'a reason is required');

        $page()->call('openModal', 'void', $p->id)->set('reason', 'entered twice')->call('confirmModal')->assertSet('modal', null);
        $this->assertSame(PaymentStatus::Voided, $p->refresh()->status);

        $p2 = $this->pay($t->refresh(), 'khr_cash', '6000');
        $page()->call('openModal', 'cancel')->set('reason', 'customer left')->call('confirmModal');
        $this->assertSame('active', $t->refresh()->status, 'cancelling after a payment needs the explicit refund tick');

        $page()->call('openModal', 'cancel')->set('reason', 'customer left')->set('refundPayments', true)->call('confirmModal');
        $this->assertTrue($t->refresh()->isCancelled());
        $this->assertSame(PaymentStatus::Refunded, $p2->refresh()->status);
    }

    public function test_admin_can_correct_an_order_and_the_change_is_audited(): void
    {
        $t = $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]);

        Livewire::actingAs($this->owner)->test(Create::class, ['transaction' => $t])
            ->call('addService', $this->serviceId('dry'))
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame('10000.00', $t->refresh()->total_khr);
        $this->assertSame(SettlementStatus::Partial, $t->payment_status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.updated', 'auditable_id' => $t->id, 'user_id' => $this->owner->id]);
    }

    public function test_the_dashboard_shows_todays_money_and_feeds_its_charts(): void
    {
        $this->order([['wash', 1]], [['method' => 'khr_cash', 'amount' => '6000']]);

        $component = Livewire::actingAs($this->owner)->test(Dashboard::class)->assertOk()->assertSee('6,000');
        $this->assertNotEmpty($component->get('charts'));
    }
}
