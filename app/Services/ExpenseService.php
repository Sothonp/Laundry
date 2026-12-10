<?php

namespace App\Services;

use App\Enums\Currency;
use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Business expenses. Kept completely separate from revenue: an expense is never
 * a negative payment. The expense reduces the balance of the account it was paid from
 * (KHR cash / USD cash / ABA) because the cash register reads expenses directly.
 */
class ExpenseService
{
    public function __construct(
        private ExchangeRateService $rates,
        private SequenceService $sequences,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{description: string, category_id: int|string, register_id: int|string, amount: mixed}  $data
     */
    public function record(array $data, ?User $by = null): Expense
    {
        $by ??= Auth::user();
        if (! $by || ! $by->canRecordExpenses()) {
            throw new AuthorizationException('You are not allowed to record expenses.');
        }

        return DB::transaction(function () use ($data, $by) {
            [$category, $register, $amount] = $this->validated($data);
            $now = now();

            [$rate, $amountKhr] = $this->conversion($register->currency, $amount);

            $expense = Expense::create([
                'code' => $this->sequences->next('EXP', $now),
                'description' => $this->description($data['description'] ?? ''),
                'expense_category_id' => $category->id,
                'cash_register_id' => $register->id,
                'currency' => $register->currency->value,
                'amount' => $amount,
                'exchange_rate' => $rate,
                'amount_khr' => $amountKhr,
                'expensed_at' => $now,
                'expense_date' => $now->toDateString(),
                'status' => 'active',
                'recorded_by' => $by->id,
            ]);

            $this->audit->log(
                'expense.recorded',
                "Expense {$expense->code}: ".Money::format($amount, $register->currency)." {$category->name} ({$register->name})",
                $expense,
                null,
                $expense->only(['code', 'description', 'expense_category_id', 'cash_register_id', 'currency', 'amount'])
            );

            return $expense->load(['category', 'register']);
        });
    }

    /** Admin-only edit. The original exchange rate is kept unless the currency itself changes. */
    public function update(Expense $expense, array $data, User $by): Expense
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can edit expenses.');
        }

        return DB::transaction(function () use ($expense, $data, $by) {
            $expense = Expense::whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'A voided expense cannot be edited.']);
            }

            [$category, $register, $amount] = $this->validated($data);

            if ($register->currency === $expense->currency) {
                $rate = $expense->exchange_rate;
                $amountKhr = $register->currency === Currency::KHR
                    ? $amount
                    : Money::toKhr($amount, $register->currency, $rate);
            } else {
                [$rate, $amountKhr] = $this->conversion($register->currency, $amount);
            }

            $before = $expense->only(['description', 'expense_category_id', 'cash_register_id', 'currency', 'amount']);
            $expense->update([
                'description' => $this->description($data['description'] ?? ''),
                'expense_category_id' => $category->id,
                'cash_register_id' => $register->id,
                'currency' => $register->currency->value,
                'amount' => $amount,
                'exchange_rate' => $rate,
                'amount_khr' => $amountKhr,
                'updated_by' => $by->id,
            ]);

            $after = $expense->only(array_keys($before));
            [$old, $new] = AuditLogger::diff(array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v, $before), array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v, $after));
            $this->audit->log('expense.updated', "Expense {$expense->code} edited", $expense, $old, $new);

            return $expense->refresh();
        });
    }

    public function void(Expense $expense, string $reason, User $by): Expense
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can void expenses.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason (at least 3 characters).']);
        }

        return DB::transaction(function () use ($expense, $reason, $by) {
            $expense = Expense::whereKey($expense->getKey())->lockForUpdate()->firstOrFail();
            if ($expense->isVoided()) {
                throw ValidationException::withMessages(['expense' => 'This expense is already voided.']);
            }

            $expense->update([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $by->id,
                'void_reason' => mb_substr($reason, 0, 255),
            ]);

            $this->audit->log('expense.voided', "Expense {$expense->code} voided: {$reason}", $expense, ['status' => 'active'], ['status' => 'voided', 'reason' => $reason]);

            return $expense->refresh();
        });
    }

    /** @return array{0: ExpenseCategory, 1: CashRegister, 2: string} */
    private function validated(array $data): array
    {
        $category = ExpenseCategory::where('is_active', true)->find($data['category_id'] ?? null);
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Choose an expense category.']);
        }

        $register = CashRegister::find($data['register_id'] ?? null);
        if (! $register) {
            throw ValidationException::withMessages(['register_id' => 'Choose where the money was paid from.']);
        }

        $amount = $data['amount'] ?? null;
        if (! Money::isNumeric($amount) || ! Money::gt($amount, '0')) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }
        $amount = Money::norm($amount);
        if (Money::cmp($amount, Money::round($amount, $register->currency->decimals()), 4) !== 0) {
            throw ValidationException::withMessages([
                'amount' => $register->currency === Currency::KHR ? 'Riel amounts must be whole numbers.' : 'Dollar amounts can have at most 2 decimals.',
            ]);
        }
        if (Money::gt($amount, '1000000000')) {
            throw ValidationException::withMessages(['amount' => 'That amount is too large.']);
        }

        return [$category, $register, bcadd($amount, '0', 2)];
    }

    /** @return array{0: string, 1: string} [rate used, amount in KHR] */
    private function conversion(Currency $currency, string $amount): array
    {
        if ($currency === Currency::KHR) {
            return ['1.0000', $amount];
        }
        $rate = $this->rates->current();

        return [bcadd($rate, '0', 4), Money::toKhr($amount, $currency, $rate)];
    }

    private function description(string $text): string
    {
        $text = trim(strip_tags($text));
        if (mb_strlen($text) < 2) {
            throw ValidationException::withMessages(['description' => 'Describe what the money was spent on.']);
        }

        return mb_substr($text, 0, 255);
    }
}
