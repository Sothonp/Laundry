<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public function __construct(
        private SequenceService $sequences,
        private PaymentService $payments,
        private AuditLogger $audit,
    ) {}

    /**
     * Create an order and (optionally) the payments already received for it, all or nothing.
     *
     * @param  array{
     *   customer_name?: ?string, customer_phone?: ?string, notes?: ?string,
     *   items: list<array{service_id: int|string, quantity: int|float|string}>,
     *   additional_charge?: mixed, discount?: mixed,
     *   payments?: list<array{method: string, amount: mixed, change?: mixed, reference?: ?string}>
     * }  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $by = null): Transaction
    {
        $by ??= Auth::user();
        if (! $by) {
            throw new AuthorizationException('A signed-in user is required to create a transaction.');
        }

        return DB::transaction(function () use ($data, $by) {
            $now = now(); // Asia/Phnom_Penh; staff never type the date or time
            $lines = $this->buildLines($data['items'] ?? []);
            $totals = $this->totals($lines, $data['additional_charge'] ?? 0, $data['discount'] ?? 0);

            $customer = $this->resolveCustomer($data['customer_name'] ?? null, $data['customer_phone'] ?? null);

            $transaction = Transaction::create([
                'code' => $this->sequences->next('LND', $now),
                'customer_id' => $customer?->id,
                'transacted_at' => $now,
                'transaction_date' => $now->toDateString(),
                'subtotal_khr' => $totals['subtotal'],
                'additional_charge_khr' => $totals['additional'],
                'discount_khr' => $totals['discount'],
                'total_khr' => $totals['total'],
                'paid_khr' => '0.00',
                'payment_status' => 'unpaid',
                'status' => 'active',
                'notes' => $this->clean($data['notes'] ?? null, 500),
                'created_by' => $by->id,
            ]);

            $transaction->items()->createMany($lines);
            $transaction->recalculate(); // a free (fully discounted) order is "paid" from the start

            foreach ($data['payments'] ?? [] as $p) {
                $this->payments->record(
                    $transaction,
                    (string) ($p['method'] ?? ''),
                    $p['amount'] ?? null,
                    $by,
                    $p['change'] ?? null,
                    $p['reference'] ?? null,
                );
            }

            $transaction->refresh();

            $this->audit->log(
                'transaction.created',
                "Transaction {$transaction->code} created, total ".Money::format($transaction->total_khr),
                $transaction,
                null,
                ['code' => $transaction->code, 'total_khr' => $transaction->total_khr, 'items' => $this->itemsSnapshot($lines)]
            );

            return $transaction->load(['customer', 'items', 'payments.method', 'creator']);
        });
    }

    /**
     * Admin-only correction of customer details, items, charges, discount and notes.
     * The new total can never fall below what has already been collected.
     *
     * @param  array<string, mixed>  $data  same shape as create(), without payments
     */
    public function update(Transaction $transaction, array $data, User $by): Transaction
    {
        $this->requireAdmin($by, 'edit transactions');

        return DB::transaction(function () use ($transaction, $data, $by) {
            $tx = Transaction::with('items')->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($tx->isCancelled()) {
                throw ValidationException::withMessages(['transaction' => 'A cancelled order cannot be edited.']);
            }

            $lines = $this->buildLines($data['items'] ?? [], $tx);
            $totals = $this->totals($lines, $data['additional_charge'] ?? 0, $data['discount'] ?? 0);

            if (Money::lt($totals['total'], $tx->paid_khr)) {
                throw ValidationException::withMessages([
                    'items' => 'The new total ('.Money::format($totals['total']).') is lower than the '.Money::format($tx->paid_khr).' already paid. Refund or void a payment first.',
                ]);
            }

            $customer = $this->resolveCustomer($data['customer_name'] ?? null, $data['customer_phone'] ?? null);

            $before = [
                'customer_id' => $tx->customer_id,
                'subtotal_khr' => $tx->subtotal_khr,
                'additional_charge_khr' => $tx->additional_charge_khr,
                'discount_khr' => $tx->discount_khr,
                'total_khr' => $tx->total_khr,
                'notes' => $tx->notes,
                'items' => $this->itemsSnapshot($tx->items->map->only(['service_name', 'quantity', 'unit_price_khr', 'subtotal_khr'])->all()),
            ];

            $tx->items()->delete();
            $tx->items()->createMany($lines);
            $tx->update([
                'customer_id' => $customer?->id,
                'subtotal_khr' => $totals['subtotal'],
                'additional_charge_khr' => $totals['additional'],
                'discount_khr' => $totals['discount'],
                'total_khr' => $totals['total'],
                'notes' => $this->clean($data['notes'] ?? null, 500),
                'updated_by' => $by->id,
            ]);
            $tx->recalculate();

            $after = [
                'customer_id' => $tx->customer_id,
                'subtotal_khr' => $tx->subtotal_khr,
                'additional_charge_khr' => $tx->additional_charge_khr,
                'discount_khr' => $tx->discount_khr,
                'total_khr' => $tx->total_khr,
                'notes' => $tx->notes,
                'items' => $this->itemsSnapshot($lines),
            ];

            $this->audit->log('transaction.updated', "Transaction {$tx->code} edited", $tx, $before, $after);

            return $tx->refresh();
        });
    }

    /**
     * Cancel an order. If money was collected, the admin must explicitly refund it as part of the
     * cancellation; nothing is ever silently dropped from the reports.
     */
    public function cancel(Transaction $transaction, string $reason, User $by, bool $refundPayments = false): Transaction
    {
        $this->requireAdmin($by, 'cancel transactions');

        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason for cancelling (at least 3 characters).']);
        }

        return DB::transaction(function () use ($transaction, $reason, $by, $refundPayments) {
            $tx = Transaction::whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($tx->isCancelled()) {
                throw ValidationException::withMessages(['transaction' => 'This order is already cancelled.']);
            }

            $confirmed = $tx->payments()->where('status', PaymentStatus::Confirmed->value)->get();
            if ($confirmed->isNotEmpty() && ! $refundPayments) {
                throw ValidationException::withMessages([
                    'refund' => 'Payments were received for this order. Confirm that they are refunded to the customer, or void any entered by mistake, before cancelling.',
                ]);
            }

            foreach ($confirmed as $payment) {
                $this->payments->refund($payment, "Order {$tx->code} cancelled: {$reason}", $by);
            }

            $tx->refresh();
            $tx->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => mb_substr($reason, 0, 255),
            ]);

            $this->audit->log(
                'transaction.cancelled',
                "Transaction {$tx->code} cancelled: {$reason}",
                $tx,
                ['status' => 'active'],
                ['status' => 'cancelled', 'reason' => $reason, 'payments_refunded' => $confirmed->count()]
            );

            return $tx->refresh();
        });
    }

    /**
     * Turn requested [service_id, quantity] rows into priced line items (price snapshot from the Service).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildLines(array $items, ?Transaction $existing = null): array
    {
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['service_id'])));
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one service.']);
        }

        $services = Service::whereIn('id', collect($items)->pluck('service_id'))->get()->keyBy('id');
        $keepNames = $existing ? $existing->items->pluck('service_id')->filter()->all() : [];

        $lines = [];
        foreach ($items as $i => $item) {
            /** @var Service|null $service */
            $service = $services->get((int) $item['service_id']);
            $quantity = $item['quantity'] ?? null;

            if (! $service || (! $service->is_active && ! in_array($service->id, $keepNames, true))) {
                throw ValidationException::withMessages(['items' => 'One of the selected services is not available.']);
            }
            if (! Money::isNumeric($quantity) || ! Money::gt($quantity, '0') || Money::gt($quantity, '999')) {
                throw ValidationException::withMessages(['items' => "Enter a quantity between 0.01 and 999 for {$service->name}."]);
            }
            if (Money::cmp($quantity, Money::round(Money::norm($quantity), 2), 4) !== 0) {
                throw ValidationException::withMessages(['items' => "Quantity for {$service->name} can have at most 2 decimals."]);
            }

            // Reuse the price already on the order when editing it, otherwise today's configured price.
            $unit = $service->price_khr;
            if ($existing) {
                $old = $existing->items->firstWhere('service_id', $service->id);
                $unit = $old?->unit_price_khr ?? $unit;
            }

            $quantity = bcadd(Money::norm($quantity), '0', 2);
            $lines[] = [
                'service_id' => $service->id,
                'service_name' => $service->name,
                'quantity' => $quantity,
                'unit_price_khr' => bcadd(Money::norm($unit), '0', 2),
                'subtotal_khr' => bcadd(Money::round(Money::mul($quantity, $unit, 4), 0), '0', 2),
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{subtotal: string, additional: string, discount: string, total: string}
     */
    private function totals(array $lines, mixed $additional, mixed $discount): array
    {
        $subtotal = Money::sum(array_column($lines, 'subtotal_khr'));
        $additional = $this->wholeRiel($additional, 'additional_charge', 'Additional charges');
        $discount = $this->wholeRiel($discount, 'discount', 'Discount');

        $gross = Money::add($subtotal, $additional);
        if (Money::gt($discount, $gross)) {
            throw ValidationException::withMessages(['discount' => 'The discount cannot be larger than the order amount ('.Money::format($gross).').']);
        }

        return [
            'subtotal' => $subtotal,
            'additional' => $additional,
            'discount' => $discount,
            'total' => Money::sub($gross, $discount),
        ];
    }

    private function wholeRiel(mixed $value, string $field, string $label): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (! Money::isNumeric($value) || Money::lt($value, '0') || Money::cmp($value, Money::round(Money::norm($value), 0), 4) !== 0) {
            throw ValidationException::withMessages([$field => "{$label} must be a whole number of riel, zero or more."]);
        }

        return bcadd(Money::norm($value), '0', 2);
    }

    /** Find (by phone) or create the customer. Walk-ins with no details get no customer row at all. */
    private function resolveCustomer(?string $name, ?string $phone): ?Customer
    {
        $name = $this->clean($name, 120);
        $phone = $this->clean($phone === null ? null : preg_replace('/[\s\-\.]+/', '', $phone), 30);

        if ($name === null && $phone === null) {
            return null;
        }

        if ($phone !== null) {
            $customer = Customer::where('phone', $phone)->first();
            if ($customer) {
                if ($name !== null && $customer->name !== $name) {
                    $customer->update(['name' => $name]);
                }

                return $customer;
            }
        }

        return Customer::create(['name' => $name, 'phone' => $phone]);
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = $value === null ? null : trim(strip_tags($value));

        return $value === null || $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function itemsSnapshot(array $lines): array
    {
        return array_map(fn ($l) => [
            'service' => $l['service_name'],
            'qty' => (string) $l['quantity'],
            'unit_price_khr' => (string) $l['unit_price_khr'],
            'subtotal_khr' => (string) $l['subtotal_khr'],
        ], array_values($lines));
    }

    private function requireAdmin(User $by, string $action): void
    {
        if (! $by->isAdmin()) {
            throw new AuthorizationException("Only an admin can {$action}.");
        }
    }
}
