<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Payments\PaymentProviderNotConfigured;
use App\Services\Payments\PaymentRequest;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single place that writes payments.
 *
 * Phase 1 is fully manual: staff enter the amount they verified and confirm.
 * Every write happens in a DB transaction with the order row locked, so two
 * cashiers can never overpay the same order, and every change is audited.
 */
class PaymentService
{
    public function __construct(
        private ExchangeRateService $rates,
        private SequenceService $sequences,
        private PaymentProviderManager $providers,
        private AuditLogger $audit,
    ) {}

    /**
     * Record a payment received for an order.
     *
     * @param  mixed  $amount  amount received, in the payment method's currency
     * @param  mixed  $change  riel handed back to the customer (cash only); defaults to the exact over-payment
     *
     * @throws ValidationException keys: method, amount, change, reference, transaction
     */
    public function record(
        Transaction $transaction,
        string $methodCode,
        mixed $amount,
        ?User $by = null,
        mixed $change = null,
        ?string $reference = null,
    ): Payment {
        $by ??= Auth::user();
        if (! $by) {
            throw new AuthorizationException('A signed-in user is required to record a payment.');
        }

        return DB::transaction(function () use ($transaction, $methodCode, $amount, $by, $change, $reference) {
            // Lock the order so concurrent payments are applied one after another.
            $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($tx->isCancelled()) {
                throw ValidationException::withMessages(['transaction' => 'This order was cancelled; payments cannot be recorded.']);
            }

            $method = PaymentMethod::with('register')->where('code', $methodCode)->where('is_active', true)->first();
            if (! $method) {
                throw ValidationException::withMessages(['method' => 'Choose a valid payment method.']);
            }

            $currency = $method->currency;

            $balance = $tx->balanceKhr();
            if (Money::isZero($balance)) {
                throw ValidationException::withMessages(['amount' => 'This order is already fully paid.']);
            }

            $quote = $this->quote($method, $amount, $balance, $change);
            $amount = $quote['amount'];
            $rate = $quote['rate'];
            $amountKhr = $quote['amount_khr'];
            $changeKhr = $quote['change_khr'];
            $creditedKhr = $quote['credited_khr'];

            $reference = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
            $this->assertReferenceFree($method, $reference);

            // The provider decides the status. Manual => Confirmed (staff verified the money).
            try {
                $result = $this->providers->forMethod($method)->initiate(
                    new PaymentRequest($tx, $method, $amount, $reference, $by)
                );
            } catch (PaymentProviderNotConfigured $e) {
                throw ValidationException::withMessages(['method' => $e->getMessage()]);
            }

            $now = now();
            $payment = Payment::create([
                'code' => $this->sequences->next('PAY', $now),
                'transaction_id' => $tx->id,
                'payment_method_id' => $method->id,
                'currency' => $currency->value,
                'amount' => $amount,
                'exchange_rate' => bcadd($rate, '0', 4),
                'amount_khr' => $amountKhr,
                'change_khr' => $changeKhr,
                'credited_khr' => $creditedKhr,
                'status' => $result->status->value,
                'provider' => $result->provider,
                'reference' => $result->reference,
                'paid_at' => $now,
                'paid_date' => $now->toDateString(),
                'recorded_by' => $by->id,
            ]);

            $tx->recalculate();

            $this->audit->log(
                'payment.recorded',
                "Payment {$payment->code} of ".Money::format($amount, $currency)." ({$method->name}) recorded on {$tx->code}",
                $payment,
                null,
                $payment->only(['code', 'transaction_id', 'currency', 'amount', 'exchange_rate', 'change_khr', 'credited_khr', 'status', 'reference'])
            );

            return $payment->load('method');
        });
    }

    /** The payment was entered by mistake: it is treated as if it never happened (but stays on record). */
    public function void(Payment $payment, string $reason, User $by): Payment
    {
        $this->requireAdmin($by, 'void payments');

        return DB::transaction(function () use ($payment, $reason, $by) {
            $tx = Transaction::whereKey($payment->transaction_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($payment->status !== PaymentStatus::Confirmed) {
                throw ValidationException::withMessages(['payment' => 'Only a confirmed payment can be voided.']);
            }

            $old = ['status' => $payment->status->value];
            $payment->update([
                'status' => PaymentStatus::Voided->value,
                'voided_at' => now(),
                'voided_by' => $by->id,
                'void_reason' => $this->requireReason($reason),
            ]);

            $tx->recalculate();

            $this->audit->log('payment.voided', "Payment {$payment->code} voided: {$reason}", $payment, $old, ['status' => 'voided', 'reason' => $reason]);

            return $payment->refresh();
        });
    }

    /**
     * Money really received was later returned to the customer. The payment keeps counting as income on its
     * original date; the refund is recorded as an outflow on today's date.
     */
    public function refund(Payment $payment, string $reason, User $by): Payment
    {
        $this->requireAdmin($by, 'refund payments');

        return DB::transaction(function () use ($payment, $reason, $by) {
            $tx = Transaction::whereKey($payment->transaction_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($payment->status !== PaymentStatus::Confirmed) {
                throw ValidationException::withMessages(['payment' => 'Only a confirmed payment can be refunded.']);
            }

            // Hand back what the order actually kept, in the customer's original currency.
            $refundAmount = Money::fromKhr($payment->credited_khr, $payment->currency, $payment->exchange_rate);

            $old = ['status' => $payment->status->value];
            $now = now();
            $payment->update([
                'status' => PaymentStatus::Refunded->value,
                'refunded_at' => $now,
                'refunded_date' => $now->toDateString(),
                'refunded_amount' => $refundAmount,
                'refunded_by' => $by->id,
                'refund_reason' => $this->requireReason($reason),
            ]);

            $tx->recalculate();

            $this->audit->log(
                'payment.refunded',
                "Payment {$payment->code} refunded (".Money::format($refundAmount, $payment->currency)."): {$reason}",
                $payment,
                $old,
                ['status' => 'refunded', 'refunded_amount' => $refundAmount, 'reason' => $reason]
            );

            return $payment->refresh();
        });
    }

    /**
     * Work out how a payment would be applied against a remaining balance, without saving anything.
     * Used both when saving and for the live preview on the New Transaction screen, so they can never disagree.
     *
     * @param  string  $balanceKhr  what the customer still owes, in KHR
     * @return array{amount: string, rate: string, amount_khr: string, change_khr: string, credited_khr: string}
     *
     * @throws ValidationException keys: amount, change
     */
    public function quote(PaymentMethod $method, mixed $amount, string $balanceKhr, mixed $change = null): array
    {
        $method->loadMissing('register');
        $currency = $method->currency;

        $amount = $this->validAmount($amount, $currency);
        $rate = $currency === Currency::KHR ? '1' : $this->rates->current();
        $amountKhr = Money::toKhr($amount, $currency, $rate);

        [$changeKhr, $creditedKhr] = $this->settleAgainstBalance($method, $amountKhr, $balanceKhr, $change);

        return [
            'amount' => $amount,
            'rate' => $rate,
            'amount_khr' => $amountKhr,
            'change_khr' => $changeKhr,
            'credited_khr' => $creditedKhr,
        ];
    }

    /** @return array{0: string, 1: string} [change_khr, credited_khr] */
    private function settleAgainstBalance(PaymentMethod $method, string $amountKhr, string $balance, mixed $change): array
    {
        $overpay = Money::max('0', Money::sub($amountKhr, $balance));
        $isCash = $method->isCash();

        if (! $isCash) {
            if (! Money::isZero($overpay)) {
                throw ValidationException::withMessages([
                    'amount' => 'ABA payments cannot exceed the balance of '.Money::format($balance).'. Enter the exact amount received.',
                ]);
            }
            $changeKhr = '0.00';
        } else {
            $changeKhr = ($change === null || $change === '') ? $overpay : Money::norm($change);

            if (Money::lt($changeKhr, '0') || Money::cmp($changeKhr, Money::round($changeKhr, 0), 2) !== 0) {
                throw ValidationException::withMessages(['change' => 'Change must be a whole number of riel.']);
            }
            if (Money::lt($changeKhr, $overpay)) {
                throw ValidationException::withMessages([
                    'change' => 'Change must be at least '.Money::format($overpay).' (the customer paid more than the balance of '.Money::format($balance).').',
                ]);
            }
            if (Money::gte($changeKhr, $amountKhr)) {
                throw ValidationException::withMessages(['change' => 'Change cannot be as large as the amount received.']);
            }
            $changeKhr = bcadd($changeKhr, '0', 2);
        }

        $credited = Money::sub($amountKhr, $changeKhr);
        if (! Money::gt($credited, '0')) {
            throw ValidationException::withMessages(['amount' => 'Nothing would be applied to the order.']);
        }
        if (Money::gt($credited, $balance)) {
            throw ValidationException::withMessages(['amount' => 'Payment exceeds the balance of '.Money::format($balance).'.']);
        }

        return [$changeKhr, $credited];
    }

    private function validAmount(mixed $amount, Currency $currency): string
    {
        if (! Money::isNumeric($amount)) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
        }

        $amount = Money::norm($amount);
        if (! Money::gt($amount, '0')) {
            throw ValidationException::withMessages(['amount' => 'The amount must be greater than zero.']);
        }
        if (Money::cmp($amount, Money::round($amount, $currency->decimals()), 4) !== 0) {
            throw ValidationException::withMessages([
                'amount' => $currency === Currency::KHR ? 'Riel amounts must be whole numbers.' : 'Dollar amounts can have at most 2 decimals.',
            ]);
        }
        if (Money::gt($amount, '1000000000')) {
            throw ValidationException::withMessages(['amount' => 'That amount is too large.']);
        }

        return bcadd($amount, '0', 2);
    }

    /** Duplicate-payment protection: the same reference cannot be confirmed twice for one method. */
    public function assertReferenceFree(PaymentMethod $method, ?string $reference): void
    {
        if ($method->requires_reference && $reference === null) {
            throw ValidationException::withMessages(['reference' => 'A reference is required for this payment method.']);
        }

        if ($reference !== null) {
            $exists = Payment::where('payment_method_id', $method->id)
                ->where('reference', $reference)
                ->whereIn('status', [...PaymentStatus::receivedValues(), PaymentStatus::Pending->value])
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'reference' => "Reference '{$reference}' was already recorded for {$method->name}. Check for a duplicate payment.",
                ]);
            }
        }
    }

    private function requireReason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason (at least 3 characters).']);
        }

        return mb_substr($reason, 0, 255);
    }

    private function requireAdmin(User $by, string $action): void
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException("Only an admin can {$action}.");
        }
    }
}
