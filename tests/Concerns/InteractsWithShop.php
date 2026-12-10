<?php

namespace Tests\Concerns;

use App\Models\CashRegister;
use App\Models\ExpenseCategory;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ExchangeRateService;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Database\Seeders\ReferenceDataSeeder;

/** Shared helpers: a seeded shop (3 accounts, 3 fixture services, rate 4,000) and quick ways to make orders and payments. */
trait InteractsWithShop
{
    protected User $owner;

    protected function setUpShop(string $now = '2026-12-10 18:35:00'): void
    {
        Carbon::setTestNow($now);
        $this->seed(ReferenceDataSeeder::class);
        $this->createFixtureServices();
        $this->owner = User::factory()->admin()->create(['name' => 'Owner']);
        $this->actingAs($this->owner); // audit rows are attributed to the signed-in user
    }

    /**
     * Round-number services used only by the tests, so their arithmetic stays easy to check by hand.
     * They are deliberately separate from the shop's real price list in ServiceSeeder.
     */
    protected function createFixtureServices(): void
    {
        foreach ([['wash', 'Washing', 6000], ['dry', 'Drying', 4000], ['wash_dry', 'Washing + Drying', 9000]] as $i => [$code, $name, $price]) {
            Service::create(['code' => $code, 'name' => $name, 'price_khr' => $price, 'sort_order' => $i + 1, 'is_active' => true]);
        }
    }

    protected function employee(bool $canRecordExpenses = false): User
    {
        return User::factory()->employee()->create(['can_record_expenses' => $canRecordExpenses, 'name' => 'Staff '.fake()->unique()->numerify('###')]);
    }

    protected function serviceId(string $code): int
    {
        return Service::where('code', $code)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int|string}>  $items  [service code, quantity]
     * @param  list<array<string, mixed>>  $payments
     */
    protected function order(array $items = [['wash', 1]], array $payments = [], array $extra = [], ?User $by = null): Transaction
    {
        return app(TransactionService::class)->create([
            'items' => array_map(fn ($i) => ['service_id' => $this->serviceId($i[0]), 'quantity' => (string) $i[1]], $items),
            'payments' => $payments,
        ] + $extra, $by ?? $this->owner);
    }

    protected function pay(Transaction $t, string $method, mixed $amount, mixed $change = null, ?string $reference = null, ?User $by = null)
    {
        return app(PaymentService::class)->record($t, $method, $amount, $by ?? $this->owner, $change, $reference);
    }

    protected function expense(string $registerCode, mixed $amount, string $category = 'Electricity', string $description = 'Test expense', ?User $by = null)
    {
        $registerId = CashRegister::where('code', $registerCode)->value('id');
        $categoryId = ExpenseCategory::where('name', $category)->value('id');

        return app(ExpenseService::class)->record([
            'description' => $description,
            'category_id' => $categoryId,
            'register_id' => $registerId,
            'amount' => $amount,
        ], $by ?? $this->owner);
    }

    protected function setRate(string $rate): void
    {
        app(ExchangeRateService::class)->set($rate, $this->owner);
    }

    protected function report(string $from, ?string $to = null): array
    {
        return app(ReportService::class)->summary($from, $to ?? $from);
    }

    protected function day(string $date, string $time = '10:00:00'): void
    {
        Carbon::setTestNow("{$date} {$time}");
    }
}
