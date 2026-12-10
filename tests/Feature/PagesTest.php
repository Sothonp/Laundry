<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/** Every page opens, receipts and PDFs render, and sign-in behaves. */
class PagesTest extends TestCase
{
    use InteractsWithShop, RefreshDatabase;

    private Transaction $sample;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();

        $this->sample = $this->order([['wash', 2]], [['method' => 'khr_cash', 'amount' => '5000']], ['customer_name' => 'Sok Dara', 'customer_phone' => '012345678']);
        $this->pay($this->sample, 'usd_cash', '1.00');
        $this->expense('khr_cash', '2000');
    }

    public function test_every_admin_page_opens(): void
    {
        $this->actingAs($this->owner);

        foreach ([
            route('dashboard'), route('transactions.create'), route('transactions.index'),
            route('transactions.show', $this->sample->code), route('transactions.edit', $this->sample->code),
            route('payments.index'), route('expenses.index'), route('cash-register'),
            route('reports.daily'), route('reports.monthly'), route('reports.yearly'),
            route('services.index'), route('employees.index'), route('settings'), route('audit-log'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_pages_survive_hostile_query_strings(): void
    {
        $this->actingAs($this->owner);

        foreach ([
            route('transactions.index', ['range' => 'nonsense', 'from' => 'x', 'to' => '2026-99-99', 'q' => str_repeat('%_', 50)]),
            route('payments.index', ['range' => 'custom', 'from' => 'garbage', 'to' => '1999-01-01', 'method' => 'nope', 'status' => 'nope']),
            route('expenses.index', ['range' => 'custom', 'from' => '2026-12-31', 'to' => '2026-01-01']),
            route('reports.daily', ['date' => 'not-a-date']),
            route('reports.monthly', ['year' => '99999', 'month' => '13']),
            route('reports.yearly', ['year' => 'abc']),
            route('cash-register', ['date' => '2026-02-31']),
            route('audit-log', ['range' => 'custom', 'from' => 'zzz']),
            route('reports.daily.pdf', ['date' => 'not-a-date']),
            route('reports.monthly.pdf', ['year' => '99999', 'month' => '13']),
            route('reports.yearly.pdf', ['year' => 'abc']),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_an_unknown_order_is_a_404_not_an_error(): void
    {
        $this->actingAs($this->owner)->get('/transactions/LND-19990101-0001')->assertNotFound();
    }

    public function test_the_receipt_shows_what_was_bought_paid_and_still_owed(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('receipts.show', $this->sample->code))
            ->assertOk()
            ->assertSee($this->sample->code)
            ->assertSee('Sok Dara')
            ->assertSee('Washing')
            ->assertSee('៛12,000')   // total
            ->assertSee('៛3,000')    // 12,000 - 5,000 - $1.00 (4,000) = 3,000 still owed
            ->assertSee('BALANCE DUE')
            ->assertSee('Thank you');
    }

    public function test_a_cancelled_order_is_stamped_on_its_receipt(): void
    {
        $this->actingAs($this->owner);
        app(TransactionService::class)->cancel($this->sample, 'customer left', $this->owner, true);

        $this->get(route('receipts.show', $this->sample->code))->assertOk()->assertSee('CANCELLED');
    }

    public function test_receipt_and_report_pdfs_are_real_pdf_files(): void
    {
        $this->actingAs($this->owner);

        foreach ([
            route('receipts.pdf', $this->sample->code),
            route('reports.daily.pdf', ['date' => '2026-12-10']),
            route('reports.monthly.pdf', ['year' => 2026, 'month' => 12]),
            route('reports.yearly.pdf', ['year' => 2026]),
        ] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $response->getContent(), $url);
        }
    }

    public function test_an_employee_can_print_a_receipt(): void
    {
        $this->actingAs($this->employee());
        $this->get(route('receipts.show', $this->sample->code))->assertOk();
        $this->get(route('receipts.pdf', $this->sample->code))->assertOk();
    }

    // ------------------------------------------------------------------ sign-in

    public function test_signing_in_sends_each_role_to_its_home_and_is_audited(): void
    {
        auth()->logout();
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->owner);
        $this->assertNotNull($this->owner->refresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'auditable_id' => $this->owner->id]);

        auth()->logout();
        $staff = $this->employee();
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('transactions.create'));
    }

    public function test_wrong_passwords_and_deactivated_accounts_are_refused(): void
    {
        auth()->logout();
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $gone = User::factory()->employee()->inactive()->create();
        $this->post('/login', ['email' => $gone->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => '', 'password' => ''])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_repeated_wrong_passwords_are_throttled_even_for_the_right_password(): void
    {
        auth()->logout();
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $this->owner->email, 'password' => 'wrong'.$i]);
        }

        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many', session('errors')->getBag('default')->first('email'));
        $this->assertGuest();
    }

    public function test_signing_out_and_the_signed_in_redirect_from_the_login_page(): void
    {
        $this->actingAs($this->owner)->get('/login')->assertRedirect();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/login')->assertOk();
    }
}
