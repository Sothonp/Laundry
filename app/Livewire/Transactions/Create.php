<?php

namespace App\Livewire\Transactions;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\Transaction;
use App\Services\ExchangeRateService;
use App\Services\PaymentService;
use App\Services\TransactionService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * New Transaction screen (also used by admins to correct an existing order).
 *
 * Flow: tap a service -> set quantity -> choose how the customer paid -> enter the amount ->
 * Confirm payment -> Save. Nothing is marked paid until an amount is entered AND confirmed.
 */
#[Title('New Transaction')]
class Create extends Component
{
    use HandlesServiceErrors;

    /** Set when an admin is editing an existing order. */
    public ?Transaction $transaction = null;

    public string $customerName = '';

    public string $customerPhone = '';

    public string $notes = '';

    /** @var array<int, array{service_id: int, quantity: string}> */
    public array $lines = [];

    public string $additionalCharge = '';

    public string $discount = '';

    public string $payMethod = PaymentMethod::KHR_CASH;

    public string $payAmount = '';

    public string $payChange = '';

    public string $payReference = '';

    /** @var array<int, array<string, string>> payments confirmed on screen, written when the order is saved */
    public array $payments = [];

    public bool $saved = false;

    public function mount(?Transaction $transaction = null): void
    {
        if ($transaction?->exists) {
            $this->authorize('update', $transaction);
            $transaction->load(['items', 'customer']);
            $this->transaction = $transaction;
            $this->customerName = (string) $transaction->customer?->name;
            $this->customerPhone = (string) $transaction->customer?->phone;
            $this->notes = (string) $transaction->notes;
            $this->additionalCharge = $this->plain($transaction->additional_charge_khr);
            $this->discount = $this->plain($transaction->discount_khr);
            $this->lines = $transaction->items->map(fn ($i) => [
                'service_id' => (int) $i->service_id,
                'quantity' => $this->plain($i->quantity, 2),
            ])->all();
        } else {
            $this->authorize('create', Transaction::class);
        }
    }

    // ---------------------------------------------------------------- lines

    public function addService(int $serviceId): void
    {
        foreach ($this->lines as $i => $line) {
            if ($line['service_id'] === $serviceId) {
                $this->lines[$i]['quantity'] = $this->plain(Money::add($line['quantity'], 1), 2);
                $this->refreshComputed();

                return;
            }
        }

        if ($this->services->contains('id', $serviceId)) {
            $this->lines[] = ['service_id' => $serviceId, 'quantity' => '1'];
        }
        $this->refreshComputed();
    }

    public function increment(int $index): void
    {
        if (isset($this->lines[$index])) {
            $this->lines[$index]['quantity'] = $this->plain(Money::add($this->lines[$index]['quantity'], 1), 2);
            $this->refreshComputed();
        }
    }

    public function decrement(int $index): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }
        $next = Money::sub($this->lines[$index]['quantity'], 1);
        if (Money::gt($next, '0')) {
            $this->lines[$index]['quantity'] = $this->plain($next, 2);
        } else {
            $this->removeLine($index);
        }
        $this->refreshComputed();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->refreshComputed();
    }

    // ------------------------------------------------------------- payments

    public function selectMethod(string $code): void
    {
        $this->payMethod = $code;
        $this->payChange = '';
        $this->resetErrorBag(['payMethod', 'payAmount', 'payChange', 'payReference']);
        $this->refreshComputed();
    }

    /** Fill the amount with exactly what is still owed (riel methods only). */
    public function fillBalance(): void
    {
        if ($this->activeMethod()?->currency->value === 'KHR') {
            $this->payAmount = $this->plain($this->balance);
            $this->payChange = '';
            $this->refreshComputed();
        }
    }

    /** "Confirm payment": the cashier has checked the money really arrived. */
    public function addPayment(PaymentService $service): void
    {
        $this->resetErrorBag(['payMethod', 'payAmount', 'payChange', 'payReference']);

        $method = $this->activeMethod();
        if (! $method) {
            $this->addError('payMethod', 'Choose how the customer paid.');

            return;
        }
        if (Money::isZero($this->total)) {
            $this->addError('payAmount', 'Add a service first.');

            return;
        }
        if (Money::isZero($this->balance)) {
            $this->addError('payAmount', 'The order is already fully paid.');

            return;
        }

        $reference = trim($this->payReference) !== '' ? trim($this->payReference) : null;

        try {
            $quote = $service->quote($method, $this->payAmount, $this->balance, trim($this->payChange) === '' ? null : $this->payChange);
            $service->assertReferenceFree($method, $reference);

            foreach ($this->payments as $p) {
                if ($reference !== null && $p['method'] === $method->code && $p['reference'] === $reference) {
                    throw ValidationException::withMessages(['reference' => "Reference '{$reference}' is already on this order."]);
                }
            }
        } catch (ValidationException $e) {
            $this->failWith($e, ['amount' => 'payAmount', 'change' => 'payChange', 'reference' => 'payReference', 'method' => 'payMethod']);

            return;
        }

        $this->payments[] = [
            'method' => $method->code,
            'name' => $method->name,
            'currency' => $method->currency->value,
            'amount' => $quote['amount'],
            'change' => $quote['change_khr'],
            'credited' => $quote['credited_khr'],
            'reference' => (string) $reference,
        ];

        $this->payAmount = '';
        $this->payChange = '';
        $this->payReference = '';
        $this->refreshComputed();
    }

    public function removePayment(int $index): void
    {
        unset($this->payments[$index]);
        $this->payments = array_values($this->payments);
        $this->refreshComputed();
    }

    // ----------------------------------------------------------------- save

    public function save(TransactionService $service): void
    {
        if ($this->saved) {
            return;
        }
        $this->resetErrorBag();

        if (trim($this->payAmount) !== '') {
            $this->addError('payAmount', 'You typed a payment amount but did not confirm it. Press "Confirm payment" or clear the amount.');

            return;
        }

        $data = [
            'customer_name' => $this->customerName,
            'customer_phone' => $this->customerPhone,
            'notes' => $this->notes,
            'items' => $this->lines,
            'additional_charge' => $this->additionalCharge,
            'discount' => $this->discount,
        ];

        try {
            if ($this->transaction) {
                $this->authorize('update', $this->transaction);
                $saved = $service->update($this->transaction, $data, auth()->user());
                $message = "Transaction {$saved->code} updated.";
            } else {
                $this->authorize('create', Transaction::class);
                $data['payments'] = array_map(fn ($p) => [
                    'method' => $p['method'],
                    'amount' => $p['amount'],
                    'change' => $p['change'],
                    'reference' => $p['reference'] !== '' ? $p['reference'] : null,
                ], $this->payments);

                $saved = $service->create($data, auth()->user());
                $message = "Transaction {$saved->code} saved.";
            }
        } catch (ValidationException $e) {
            $this->failWith($e, ['additional_charge' => 'additionalCharge']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->saved = true;
        session()->flash('success', $message);
        $this->redirectRoute('transactions.show', ['transaction' => $saved->code]);
    }

    // ------------------------------------------------------------- computed

    /** @return Collection<int, Service> */
    #[Computed]
    public function services(): Collection
    {
        $keep = collect($this->lines)->pluck('service_id')->all();

        return Service::ordered()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))->get();
    }

    /** @return Collection<int, PaymentMethod> */
    #[Computed]
    public function methods(): Collection
    {
        return PaymentMethod::active()->with('register')->orderBy('sort_order')->get();
    }

    /** @return array{subtotal: string, additional: string, discount: string, total: string} */
    #[Computed]
    public function totals(): array
    {
        $prices = $this->services->pluck('price_khr', 'id');
        $subtotal = '0.00';

        foreach ($this->lines as $line) {
            if (! Money::isNumeric($line['quantity']) || ! $prices->has($line['service_id'])) {
                continue;
            }
            // When editing, an existing line keeps the price it was sold at.
            $unit = $this->transaction?->items->firstWhere('service_id', $line['service_id'])?->unit_price_khr ?? $prices[$line['service_id']];
            $subtotal = Money::add($subtotal, Money::round(Money::mul($line['quantity'], $unit, 4), 0));
        }

        $additional = Money::isNumeric($this->additionalCharge) && Money::gt($this->additionalCharge, '0') ? Money::norm($this->additionalCharge) : '0';
        $discount = Money::isNumeric($this->discount) && Money::gt($this->discount, '0') ? Money::norm($this->discount) : '0';
        $gross = Money::add($subtotal, $additional);
        $total = Money::max('0', Money::sub($gross, $discount));

        return ['subtotal' => $subtotal, 'additional' => bcadd($additional, '0', 2), 'discount' => bcadd($discount, '0', 2), 'total' => $total];
    }

    #[Computed]
    public function total(): string
    {
        return $this->totals['total'];
    }

    /** KHR credited by the payments confirmed on screen (or already collected, when editing). */
    #[Computed]
    public function paid(): string
    {
        if ($this->transaction) {
            return (string) $this->transaction->paid_khr;
        }

        return Money::sum(array_column($this->payments, 'credited'));
    }

    #[Computed]
    public function balance(): string
    {
        return Money::max('0', Money::sub($this->total, $this->paid));
    }

    #[Computed]
    public function rate(): string
    {
        return app(ExchangeRateService::class)->current();
    }

    /** Live "what would happen" for the amount being typed. Never saves anything. */
    #[Computed]
    public function preview(): ?array
    {
        $method = $this->activeMethod();
        if (! $method || trim($this->payAmount) === '' || Money::isZero($this->balance)) {
            return null;
        }

        try {
            return app(PaymentService::class)->quote(
                $method,
                $this->payAmount,
                $this->balance,
                trim($this->payChange) === '' ? null : $this->payChange
            ) + ['error' => null];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }

    public function activeMethod(): ?PaymentMethod
    {
        return $this->methods->firstWhere('code', $this->payMethod);
    }

    public function render()
    {
        return view('livewire.transactions.create');
    }

    /** Computed values are cached for the whole request; clear them after anything that changes the order. */
    private function refreshComputed(): void
    {
        unset($this->services, $this->totals, $this->total, $this->paid, $this->balance, $this->preview);
    }

    /** "6000.00" -> "6000"; keeps decimals only when they matter. */
    private function plain(mixed $value, int $max = 0): string
    {
        $value = Money::norm($value ?? 0);
        if (! str_contains($value, '.')) {
            return $value;
        }

        return rtrim(rtrim(bcadd($value, '0', max($max, 2)), '0'), '.') ?: '0';
    }
}
