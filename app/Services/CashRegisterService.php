<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterReconciliation;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Account balances for the three separate accounts (KHR cash, USD cash, ABA).
 *
 * Nothing is stored twice: balances are derived from the records that caused them.
 *
 *   Expected closing = Opening + Money received - Money paid out
 *
 *   received  = payments received in that account's method (original currency)
 *             + manual cash-in movements
 *   paid out  = expenses paid from the account
 *             + refunds returned to customers (original currency)
 *             + change handed back (riel, from the KHR cash drawer)
 *             + manual cash-out movements
 *
 * Opening balance of a day = the last counted (reconciled) balance before it, or the
 * account's starting balance, plus everything that happened in between.
 */
class CashRegisterService
{
    public function __construct(private AuditLogger $audit) {}

    /** @return Collection<int, CashRegister> */
    public function registers(): Collection
    {
        return CashRegister::orderBy('sort_order')->get();
    }

    /**
     * Money in and out of one account over a date range.
     *
     * @return array{received: string, manual_in: string, change_out: string, refunds_out: string, expenses_out: string, manual_out: string, total_in: string, total_out: string, net: string}
     */
    public function flows(CashRegister $register, CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = $this->d($from);
        $to = $this->d($to);

        $received = $this->scalar(
            Payment::received()
                ->whereHas('method', fn ($q) => $q->where('cash_register_id', $register->id))
                ->whereBetween('paid_date', [$from, $to])
                ->selectRaw('COALESCE(SUM(amount), 0) AS s')
        );

        // Change is always handed out of the KHR cash drawer, whichever method the customer paid with.
        $isKhrCash = $register->isCash() && $register->currency === Currency::KHR;
        $change = $isKhrCash
            ? $this->scalar(Payment::received()->whereBetween('paid_date', [$from, $to])->selectRaw('COALESCE(SUM(change_khr), 0) AS s'))
            : '0.00';

        $refunds = $this->scalar(
            Payment::where('status', PaymentStatus::Refunded->value)
                ->whereHas('method', fn ($q) => $q->where('cash_register_id', $register->id))
                ->whereBetween('refunded_date', [$from, $to])
                ->selectRaw('COALESCE(SUM(refunded_amount), 0) AS s')
        );

        $expenses = $this->scalar(
            Expense::active()->where('cash_register_id', $register->id)
                ->whereBetween('expense_date', [$from, $to])
                ->selectRaw('COALESCE(SUM(amount), 0) AS s')
        );

        $manual = fn (string $dir) => $this->scalar(
            CashRegisterMovement::active()->where('cash_register_id', $register->id)->where('direction', $dir)
                ->whereBetween('movement_date', [$from, $to])
                ->selectRaw('COALESCE(SUM(amount), 0) AS s')
        );
        $manualIn = $manual('in');
        $manualOut = $manual('out');

        $totalIn = Money::add($received, $manualIn);
        $totalOut = Money::sum([$change, $refunds, $expenses, $manualOut]);

        return [
            'received' => $received,
            'manual_in' => $manualIn,
            'change_out' => $change,
            'refunds_out' => $refunds,
            'expenses_out' => $expenses,
            'manual_out' => $manualOut,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'net' => Money::sub($totalIn, $totalOut),
        ];
    }

    /** Opening balance at the start of $date. */
    public function openingBalance(CashRegister $register, CarbonInterface|string $date): string
    {
        $date = $this->d($date);

        $last = CashRegisterReconciliation::where('cash_register_id', $register->id)
            ->where('business_date', '<', $date)
            ->orderByDesc('business_date')->first();

        if ($last) {
            $base = $last->actual_balance;
            $start = CarbonImmutable::parse($last->business_date)->addDay()->toDateString();
        } else {
            $base = $register->initial_balance;
            $start = $register->initial_date?->toDateString() ?? '1970-01-01';
        }

        // Nothing can have happened between the base and this date.
        if ($start >= $date) {
            return bcadd(Money::norm($base), '0', 2);
        }

        $dayBefore = CarbonImmutable::parse($date)->subDay()->toDateString();

        return Money::add($base, $this->flows($register, $start, $dayBefore)['net']);
    }

    /**
     * Full picture of one account on one day.
     *
     * @return array<string, mixed>
     */
    public function summary(CashRegister $register, CarbonInterface|string $date): array
    {
        $date = $this->d($date);
        $opening = $this->openingBalance($register, $date);
        $flows = $this->flows($register, $date, $date);
        $expected = Money::add($opening, $flows['net']);

        $rec = CashRegisterReconciliation::with('reconciler')
            ->where('cash_register_id', $register->id)->where('business_date', $date)->first();

        return [
            'register' => $register,
            'date' => $date,
            'opening' => $opening,
            'flows' => $flows,
            'expected_closing' => $expected,
            'reconciliation' => $rec,
            'actual' => $rec?->actual_balance,
            'difference' => $rec ? Money::sub($rec->actual_balance, $expected) : null,
        ];
    }

    /** Admin counts the money and records the real balance for the day. */
    public function reconcile(CashRegister $register, CarbonInterface|string $date, mixed $actual, ?string $notes, User $by): CashRegisterReconciliation
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can reconcile the cash register.');
        }

        $date = $this->d($date);
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['actual' => 'You cannot reconcile a future date.']);
        }
        if (! Money::isNumeric($actual) || Money::lt($actual, '0')) {
            throw ValidationException::withMessages(['actual' => 'Enter the amount counted (zero or more).']);
        }
        $actual = Money::norm($actual);
        if (Money::cmp($actual, Money::round($actual, $register->currency->decimals()), 4) !== 0) {
            throw ValidationException::withMessages([
                'actual' => $register->currency === Currency::KHR ? 'Riel amounts must be whole numbers.' : 'Dollar amounts can have at most 2 decimals.',
            ]);
        }

        return DB::transaction(function () use ($register, $date, $actual, $notes, $by) {
            $summary = $this->summary($register, $date);
            $existing = $summary['reconciliation'];
            $before = $existing?->only(['actual_balance', 'difference']);

            $rec = CashRegisterReconciliation::updateOrCreate(
                ['cash_register_id' => $register->id, 'business_date' => $date],
                [
                    'opening_balance' => $summary['opening'],
                    'expected_closing' => $summary['expected_closing'],
                    'actual_balance' => bcadd($actual, '0', 2),
                    'difference' => Money::sub($actual, $summary['expected_closing']),
                    'notes' => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 255) : null,
                    'reconciled_by' => $by->id,
                    'reconciled_at' => now(),
                ]
            );

            $this->audit->log(
                'cash_register.reconciled',
                "{$register->name} reconciled for {$date}: expected ".Money::format($rec->expected_closing, $register->currency).', counted '.Money::format($rec->actual_balance, $register->currency).', difference '.Money::format($rec->difference, $register->currency),
                $rec,
                $before,
                $rec->only(['expected_closing', 'actual_balance', 'difference'])
            );

            return $rec->load('reconciler');
        });
    }

    /** Admin-only: set the balance an account started with and the date tracking began. */
    public function setStartingBalance(CashRegister $register, mixed $balance, CarbonInterface|string $date, User $by): CashRegister
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can set starting balances.');
        }
        if (! Money::isNumeric($balance) || Money::lt($balance, '0')) {
            throw ValidationException::withMessages(['balance' => 'Enter a starting balance of zero or more.']);
        }

        $before = $register->only(['initial_balance', 'initial_date']);
        $register->update([
            'initial_balance' => bcadd(Money::norm($balance), '0', 2),
            'initial_date' => $this->d($date),
        ]);

        $this->audit->log(
            'cash_register.starting_balance',
            "{$register->name} starting balance set to ".Money::format($register->initial_balance, $register->currency)." from {$this->d($date)}",
            $register,
            $before,
            $register->only(['initial_balance', 'initial_date'])
        );

        return $register->refresh();
    }

    /** Admin-only manual cash in/out (owner withdrawal, bank deposit, float top-up ...). */
    public function addMovement(CashRegister $register, string $direction, mixed $amount, string $category, ?string $note, User $by): CashRegisterMovement
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can record manual cash movements.');
        }
        if (! in_array($direction, ['in', 'out'], true)) {
            throw ValidationException::withMessages(['direction' => 'Choose money in or money out.']);
        }
        if (! array_key_exists($category, CashRegisterMovement::CATEGORIES)) {
            throw ValidationException::withMessages(['category' => 'Choose a category.']);
        }
        if (! Money::isNumeric($amount) || ! Money::gt($amount, '0')) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }
        $amount = Money::norm($amount);
        if (Money::cmp($amount, Money::round($amount, $register->currency->decimals()), 4) !== 0) {
            throw ValidationException::withMessages([
                'amount' => $register->currency === Currency::KHR ? 'Riel amounts must be whole numbers.' : 'Dollar amounts can have at most 2 decimals.',
            ]);
        }

        return DB::transaction(function () use ($register, $direction, $amount, $category, $note, $by) {
            $now = now();
            $movement = CashRegisterMovement::create([
                'cash_register_id' => $register->id,
                'direction' => $direction,
                'amount' => bcadd($amount, '0', 2),
                'category' => $category,
                'note' => $note !== null && trim($note) !== '' ? mb_substr(trim(strip_tags($note)), 0, 255) : null,
                'occurred_at' => $now,
                'movement_date' => $now->toDateString(),
                'created_by' => $by->id,
            ]);

            $this->audit->log(
                'cash_register.movement',
                "{$register->name}: manual cash {$direction} ".Money::format($movement->amount, $register->currency).' ('.CashRegisterMovement::CATEGORIES[$category].')',
                $movement,
                null,
                $movement->only(['cash_register_id', 'direction', 'amount', 'category', 'note'])
            );

            return $movement;
        });
    }

    public function voidMovement(CashRegisterMovement $movement, string $reason, User $by): CashRegisterMovement
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException('Only an admin can void cash movements.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason (at least 3 characters).']);
        }
        if ($movement->voided_at) {
            throw ValidationException::withMessages(['movement' => 'This movement is already voided.']);
        }

        $movement->update(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => mb_substr($reason, 0, 255)]);
        $this->audit->log('cash_register.movement_voided', "Manual cash movement #{$movement->id} voided: {$reason}", $movement);

        return $movement->refresh();
    }

    private function scalar($query): string
    {
        return bcadd((string) ($query->value('s') ?? '0'), '0', 2);
    }

    private function d(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : CarbonImmutable::parse($date)->toDateString();
    }
}
