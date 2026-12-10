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

    public function test_confirming_the_payment_saves_the_transaction(): void
    {
        $staff = $this->employee();
        $wash = $this->serviceId('wash');

        Livewire::actingAs($staff)->test(Create::class)
            ->call('addService', $wash)
            ->call('addService', $wash)                       // tapping again adds a second load
            ->set('customerName', 'Sok Dara')
            ->set('customerPhone', '012 345 678')
            ->call('selectMethod', 'khr_cash')
            ->set('payAmount', '15000')                       // 12,000 owed, so 3,000 change
            ->call('addPayment')                              // no separate Save
            ->assertHasNoErrors()
            ->assertSet('saved', true)
            ->assertRedirect();

        $t = Transaction::with('payments')->firstOrFail();
        $this->assertSame('12000.00', $t->total_khr);
        $this->assertSame(SettlementStatus::Paid, $t->payment_status);
        $this->assertSame($staff->id, $t->created_by);
        $this->assertSame('Sok Dara', Customer::firstOrFail()->name);
        $this->assertCount(1, $t->payments);
        $this->assertSame('3000.00', $t->payments->first()->change_khr);
    }

    public function test_a_part_payment_saves_the_order_with_the_rest_still_owed(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))     // 6,000
            ->call('selectMethod', 'aba_khqr')
            ->set('payAmount', '5000')->set('payReference', 'ABA-77')
            ->call('addPayment')
            ->assertHasNoErrors()
            ->assertRedirect();

        $t = Transaction::with('payments')->firstOrFail();
        $this->assertNotSame(SettlementStatus::Paid, $t->payment_status);
        $this->assertSame('1000.00', $t->balanceKhr());
        $this->assertSame('ABA-77', $t->payments->first()->reference);
    }

    public function test_a_fully_discounted_order_is_saved_by_confirming(): void
    {
        Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))
            ->set('discountPercent', '100')
            ->call('addPayment')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame(SettlementStatus::Paid, Transaction::firstOrFail()->payment_status);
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

        $this->order([['wash', 1]], [['method' => 'aba_khqr', 'amount' => '6000', 'reference' => 'DUP-1']]);
        $component->call('selectMethod', 'aba_khqr')->set('payAmount', '1000')->set('payReference', 'DUP-1')->call('addPayment')->assertHasErrors('payReference');
        $component->assertCount('payments', 0)->assertSet('saved', false);
        $this->assertSame(1, Transaction::count());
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

    public function test_service_picker_goes_wash_then_size_then_water_temperature(): void
    {
        $this->seed(\Database\Seeders\ServiceSeeder::class); // the shop's real price list
        $id = fn (string $code) => $this->serviceId($code);

        $component = Livewire::actingAs($this->employee())->test(Create::class)
            ->call('chooseType', 'wash')
            ->assertSee('15 kg')->assertSee('20 kg')
            ->call('chooseSize', '15')
            ->assertSee('Cold water')->assertSee('Warm water')->assertSee('Hot water')
            ->call('chooseWash', $id('wash_15_warm'))
            ->assertSet('serviceType', '')->assertSet('washSize', '')   // back to Wash | Dry | Wash + Dry
            ->call('chooseType', 'wash')
            ->call('chooseSize', '20')
            ->call('chooseWash', $id('wash_20_hot'))
            ->call('chooseWash', $id('wash_15_cold'));            // no size chosen any more, ignored

        $this->assertSame([
            ['service_id' => $id('wash_15_warm'), 'quantity' => '1'],
            ['service_id' => $id('wash_20_hot'), 'quantity' => '1'],
        ], $component->get('lines'));
        $this->assertEquals(17000, (float) $component->get('total'));
    }

    public function test_dry_is_entered_in_minutes_and_charged_1000_per_5_minutes(): void
    {
        $this->seed(\Database\Seeders\ServiceSeeder::class);
        $dryer = $this->serviceId('dry_5min');

        $component = Livewire::actingAs($this->employee())->test(Create::class)
            ->call('chooseType', 'dry')
            ->set('dryMinutes', '30')
            ->assertSet('lines', [])                               // nothing added until Confirm
            ->call('confirmDry')                                   // 6 x 1,000
            ->assertHasNoErrors()
            ->assertSet('serviceType', '');                        // back to Wash | Dry | Wash + Dry
        $this->assertSame([['service_id' => $dryer, 'quantity' => '6']], $component->get('lines'));
        $this->assertEquals(6000, (float) $component->get('total'));

        $component->call('chooseType', 'dry')->assertSet('dryMinutes', '30')
            ->set('dryMinutes', '7')->call('confirmDry');          // a started cycle counts: 10 min
        $this->assertSame('2', $component->get('lines')[0]['quantity']);
        $this->assertEquals(2000, (float) $component->get('total'));

        $component->call('increment', 0)->assertSet('dryMinutes', '15'); // + 5 minutes

        $component->call('chooseType', 'dry')->set('dryMinutes', 'abc')->call('confirmDry')
            ->assertHasErrors('dryMinutes')->assertSet('serviceType', 'dry');
        $component->set('dryMinutes', '')->call('confirmDry')->assertHasErrors('dryMinutes');
        $this->assertSame('3', $component->get('lines')[0]['quantity'], 'bad input changes nothing');
    }

    public function test_wash_and_dry_needs_minutes_then_adds_the_load_and_the_dryer(): void
    {
        $this->seed(\Database\Seeders\ServiceSeeder::class);
        $id = fn (string $code) => $this->serviceId($code);

        $component = Livewire::actingAs($this->employee())->test(Create::class)
            ->call('chooseType', 'wash_dry')
            ->call('chooseSize', '20')
            ->call('chooseWash', $id('wash_20_cold'))
            ->assertHasErrors('dryMinutes')                        // minutes first
            ->assertSet('lines', [])
            ->set('dryMinutes', '20')                              // 4 x 1,000
            ->call('chooseWash', $id('wash_20_cold'))              // 8,000
            ->assertHasNoErrors()
            ->assertSet('serviceType', '');

        $this->assertEqualsCanonicalizing([
            ['service_id' => $id('dry_5min'), 'quantity' => '4'],
            ['service_id' => $id('wash_20_cold'), 'quantity' => '1'],
        ], $component->get('lines'));
        $this->assertEquals(12000, (float) $component->get('total'));
    }

    public function test_discount_is_a_percentage_of_the_order(): void
    {
        $component = Livewire::actingAs($this->employee())->test(Create::class)
            ->call('addService', $this->serviceId('wash'))         // 6,000
            ->call('addService', $this->serviceId('dry'))          // 4,000
            ->set('discountPercent', '10')
            ->assertHasNoErrors();
        $this->assertEquals(1000, (float) $component->get('totals')['discount']);
        $this->assertEquals(9000, (float) $component->get('total'));

        $component->set('discountPercent', '12.5');                // 1,250
        $this->assertEquals(8750, (float) $component->get('total'));

        $component->set('discountPercent', '120')->assertHasErrors('discountPercent');
        $component->call('save')->assertHasErrors('discountPercent')->assertNoRedirect();

        $component->set('discountPercent', '10')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('1000.00', Transaction::firstOrFail()->discount_khr);
    }

    public function test_new_transaction_page_switches_to_khmer_without_changing_the_app_language(): void
    {
        $this->seed(\Database\Seeders\ServiceSeeder::class);

        Livewire::actingAs($this->employee())->test(Create::class)
            ->assertSee('Choose the service')
            ->call('setLang', 'km')
            ->assertSet('lang', 'km')
            ->assertSee('ជ្រើសរើសសេវាកម្ម')                         // Choose the service
            ->call('chooseType', 'wash')->call('chooseSize', '15')
            ->assertSee('ទឹកត្រជាក់')                               // Cold water
            ->call('chooseWash', $this->serviceId('wash_15_cold'))
            ->assertSee('បោក 15 គីឡូ - ទឹកត្រជាក់');                 // service name in the Quantity list

        $this->assertSame('km', session(Create::LANG_SESSION_KEY));
        $this->assertSame('en', app()->getLocale(), 'only this page is in Khmer');

        Livewire::actingAs($this->employee())->test(Create::class)->assertSet('lang', 'km'); // remembered
    }
}
