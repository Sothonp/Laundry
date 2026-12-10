<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Employees\Index as Employees;
use App\Livewire\Services\Index as Services;
use App\Livewire\Settings\Index as Settings;
use App\Models\ExchangeRate;
use App\Models\ExpenseCategory;
use App\Models\Service;
use App\Models\User;
use App\Services\BusinessSettings;
use App\Services\ExchangeRateService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/** Services & Pricing, Employees and Settings. */
class AdminScreensTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    // ------------------------------------------------------------------ services

    public function test_admin_adds_edits_and_deactivates_services(): void
    {
        Livewire::actingAs($this->owner)->test(Services::class)
            ->set('name', 'Ironing')->set('price', '5000')->call('save')->assertHasNoErrors();

        $iron = Service::where('name', 'Ironing')->firstOrFail();
        $this->assertSame('5000.00', $iron->price_khr);
        $this->assertTrue($iron->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.created', 'auditable_id' => $iron->id]);

        Livewire::actingAs($this->owner)->test(Services::class)
            ->call('edit', $iron->id)->set('price', '5500')->call('save')->assertHasNoErrors();
        $this->assertSame('5500.00', $iron->refresh()->price_khr);
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.updated', 'auditable_id' => $iron->id]);

        Livewire::actingAs($this->owner)->test(Services::class)->call('toggle', $iron->id);
        $this->assertFalse($iron->refresh()->is_active);

        // an inactive service cannot be sold any more
        $this->expectException(ValidationException::class);
        app(TransactionService::class)->create(['items' => [['service_id' => $iron->id, 'quantity' => '1']]], $this->owner);
    }

    public function test_service_prices_are_whole_positive_riel(): void
    {
        foreach (['0', '-100', 'abc', '1500.5', '', '12 000'] as $bad) {
            Livewire::actingAs($this->owner)->test(Services::class)
                ->set('name', 'Bad price')->set('price', $bad)->call('save')->assertHasErrors('price');
        }
        $this->assertSame(0, Service::where('name', 'Bad price')->count());

        Livewire::actingAs($this->owner)->test(Services::class)->set('name', '')->set('price', '5000')->call('save')->assertHasErrors('name');
    }

    // ----------------------------------------------------------------- employees

    public function test_admin_adds_an_employee_who_can_then_sign_in(): void
    {
        Livewire::actingAs($this->owner)->test(Employees::class)
            ->set('name', 'Chantha')->set('email', 'chantha@example.test')->set('password', 'secret-pass-1')
            ->set('role', 'employee')->set('canRecordExpenses', true)
            ->call('save')->assertHasNoErrors();

        $u = User::where('email', 'chantha@example.test')->firstOrFail();
        $this->assertSame(Role::Employee, $u->role);
        $this->assertTrue($u->canRecordExpenses());
        $this->assertNotSame('secret-pass-1', $u->password, 'passwords are stored hashed');
        $this->assertDatabaseHas('audit_logs', ['event' => 'employee.created', 'auditable_id' => $u->id]);

        auth()->logout();
        $this->post('/login', ['email' => 'chantha@example.test', 'password' => 'secret-pass-1'])->assertRedirect(route('transactions.create'));
    }

    public function test_employee_form_rules(): void
    {
        $component = fn () => Livewire::actingAs($this->owner)->test(Employees::class);

        $component()->set('name', 'X')->set('email', $this->owner->email)->set('password', 'long-enough-1')->call('save')->assertHasErrors('email');
        $component()->set('name', 'X')->set('email', 'not-an-email')->set('password', 'long-enough-1')->call('save')->assertHasErrors('email');
        $component()->set('name', 'X')->set('email', 'x@example.test')->set('password', 'short')->call('save')->assertHasErrors('password');
        $component()->set('name', 'X')->set('email', 'x@example.test')->set('password', '')->call('save')->assertHasErrors('password');
        $this->assertSame(1, User::count());
    }

    public function test_the_last_admin_cannot_be_removed_or_deactivated_and_nobody_can_lock_themselves_out(): void
    {
        Livewire::actingAs($this->owner)->test(Employees::class)
            ->call('edit', $this->owner->id)->set('role', 'employee')->call('save')->assertHasErrors('role');
        Livewire::actingAs($this->owner)->test(Employees::class)
            ->call('edit', $this->owner->id)->set('isActive', false)->call('save')->assertHasErrors('role');

        $this->owner->refresh();
        $this->assertSame(Role::Admin, $this->owner->role);
        $this->assertTrue($this->owner->is_active);
    }

    public function test_admin_can_deactivate_an_employee_and_reset_their_password(): void
    {
        $staff = $this->employee();

        Livewire::actingAs($this->owner)->test(Employees::class)
            ->call('edit', $staff->id)->set('isActive', false)->set('password', 'brand-new-pass')->call('save')->assertHasNoErrors();

        $staff->refresh();
        $this->assertFalse($staff->is_active);
        $this->assertTrue(Hash::check('brand-new-pass', $staff->password));
        $this->assertDatabaseHas('audit_logs', ['event' => 'employee.updated', 'auditable_id' => $staff->id]);
    }

    // ------------------------------------------------------------------ settings

    public function test_admin_sets_the_exchange_rate_and_the_history_is_kept(): void
    {
        $component = Livewire::actingAs($this->owner)->test(Settings::class)
            ->set('newRate', '4100')->set('rateNote', 'bank rate this week')->call('saveRate')->assertHasNoErrors();

        $this->assertSame('4100.0000', app(ExchangeRateService::class)->current());
        $this->assertSame(2, ExchangeRate::count(), 'the opening rate and the new one');
        $component->assertSee('4,100');

        foreach (['0', '12', 'abc', '999999'] as $bad) {
            Livewire::actingAs($this->owner)->test(Settings::class)->set('newRate', $bad)->call('saveRate')->assertHasErrors('newRate');
        }
        $this->assertSame('4100.0000', app(ExchangeRateService::class)->current());
    }

    public function test_business_details_reach_the_receipt(): void
    {
        Livewire::actingAs($this->owner)->test(Settings::class)
            ->set('businessName', 'Sunrise Laundry')->set('businessPhone', '012 000 111')->set('receiptFooter', 'See you soon!')
            ->call('saveProfile')->assertHasNoErrors();

        $this->assertSame('Sunrise Laundry', app(BusinessSettings::class)->get('business_name'));

        $t = $this->order([['wash', 1]]);
        $this->get(route('receipts.show', $t->code))->assertSee('Sunrise Laundry')->assertSee('012 000 111')->assertSee('See you soon!');
    }

    public function test_business_name_is_required(): void
    {
        Livewire::actingAs($this->owner)->test(Settings::class)->set('businessName', '')->call('saveProfile')->assertHasErrors('businessName');
    }

    public function test_expense_categories_can_be_added_and_hidden_but_not_duplicated(): void
    {
        Livewire::actingAs($this->owner)->test(Settings::class)->set('newCategory', 'Packaging')->call('addCategory')->assertHasNoErrors();
        $cat = ExpenseCategory::where('name', 'Packaging')->firstOrFail();

        Livewire::actingAs($this->owner)->test(Settings::class)->set('newCategory', 'Packaging')->call('addCategory')->assertHasErrors('newCategory');
        Livewire::actingAs($this->owner)->test(Settings::class)->call('toggleCategory', $cat->id);

        $this->assertFalse($cat->refresh()->is_active);
        $this->expectException(ValidationException::class);
        $this->expense('khr_cash', '1000', 'Packaging');
    }
}
