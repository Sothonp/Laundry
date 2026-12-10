<?php

namespace App\Livewire\Transactions;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentMethod;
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

#[Title('Transaction')]
class Show extends Component
{
    use HandlesServiceErrors;

    public Transaction $transaction;

    // Record a (further) payment
    public string $payMethod = PaymentMethod::KHR_CASH;

    public string $payAmount = '';

    public string $payChange = '';

    public string $payReference = '';

    // Cancel / void / refund dialog
    public ?string $modal = null;      // cancel | void | refund

    public ?int $modalPaymentId = null;

    public string $reason = '';

    public bool $refundPayments = false;

    public function mount(Transaction $transaction): void
    {
        $this->authorize('view', $transaction);
        $this->transaction = $transaction;
    }

    // -------------------------------------------------------------- payment

    public function selectMethod(string $code): void
    {
        $this->payMethod = $code;
        $this->payChange = '';
        $this->resetErrorBag();
        unset($this->preview);
    }

    public function fillBalance(): void
    {
        if ($this->activeMethod()?->currency->value === 'KHR') {
            $this->payAmount = (string) (int) $this->transaction->balanceKhr();
            $this->payChange = '';
        }
    }

    public function recordPayment(PaymentService $service): void
    {
        $this->authorize('create', Payment::class);
        $this->resetErrorBag();

        try {
            $payment = $service->record(
                $this->transaction,
                $this->payMethod,
                $this->payAmount,
                auth()->user(),
                trim($this->payChange) === '' ? null : $this->payChange,
                $this->payReference,
            );
        } catch (ValidationException $e) {
            $this->failWith($e, ['amount' => 'payAmount', 'change' => 'payChange', 'reference' => 'payReference', 'method' => 'payMethod']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->reset(['payAmount', 'payChange', 'payReference']);
        $this->transaction->refresh();
        unset($this->preview);
        $this->toast("Payment {$payment->code} recorded: ".money($payment->amount, $payment->currency).'.');
    }

    // --------------------------------------------------------------- dialogs

    public function openModal(string $type, ?int $paymentId = null): void
    {
        $this->reset(['reason', 'refundPayments']);
        $this->resetErrorBag();
        $this->modal = in_array($type, ['cancel', 'void', 'refund'], true) ? $type : null;
        $this->modalPaymentId = $paymentId;
    }

    public function closeModal(): void
    {
        $this->reset(['modal', 'modalPaymentId', 'reason', 'refundPayments']);
        $this->resetErrorBag();
    }

    public function confirmModal(PaymentService $payments, TransactionService $transactions): void
    {
        $this->resetErrorBag();

        try {
            match ($this->modal) {
                'cancel' => $this->doCancel($transactions),
                'void' => $this->doVoid($payments),
                'refund' => $this->doRefund($payments),
                default => null,
            };
        } catch (ValidationException $e) {
            $this->failWith($e, ['refund' => 'refundPayments', 'payment' => 'reason', 'transaction' => 'reason']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->transaction->refresh();
        $this->closeModal();
    }

    private function doCancel(TransactionService $service): void
    {
        $this->authorize('cancel', $this->transaction);
        $service->cancel($this->transaction, $this->reason, auth()->user(), $this->refundPayments);
        $this->toast('Transaction cancelled.');
    }

    private function doVoid(PaymentService $service): void
    {
        $payment = $this->transaction->payments()->findOrFail($this->modalPaymentId);
        $this->authorize('void', $payment);
        $service->void($payment, $this->reason, auth()->user());
        $this->toast("Payment {$payment->code} voided.");
    }

    private function doRefund(PaymentService $service): void
    {
        $payment = $this->transaction->payments()->findOrFail($this->modalPaymentId);
        $this->authorize('refund', $payment);
        $service->refund($payment, $this->reason, auth()->user());
        $this->toast("Payment {$payment->code} refunded.");
    }

    // -------------------------------------------------------------- computed

    /** @return Collection<int, PaymentMethod> */
    #[Computed]
    public function methods(): Collection
    {
        return PaymentMethod::active()->with('register')->orderBy('sort_order')->get();
    }

    public function activeMethod(): ?PaymentMethod
    {
        return $this->methods->firstWhere('code', $this->payMethod);
    }

    #[Computed]
    public function rate(): string
    {
        return app(ExchangeRateService::class)->current();
    }

    #[Computed]
    public function preview(): ?array
    {
        $method = $this->activeMethod();
        $balance = $this->transaction->balanceKhr();
        if (! $method || trim($this->payAmount) === '' || Money::isZero($balance)) {
            return null;
        }

        try {
            return app(PaymentService::class)->quote($method, $this->payAmount, $balance, trim($this->payChange) === '' ? null : $this->payChange) + ['error' => null];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }

    /** History of everything done to this order and its payments (admins only). */
    #[Computed]
    public function history(): Collection
    {
        if (! auth()->user()->isAdmin()) {
            return collect();
        }
        $paymentIds = $this->transaction->payments()->pluck('id');

        return AuditLog::with('user')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('auditable_type', 'Transaction')->where('auditable_id', $this->transaction->id))
                ->orWhere(fn ($w) => $w->where('auditable_type', 'Payment')->whereIn('auditable_id', $paymentIds)))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get();
    }

    public function render()
    {
        $this->transaction->load(['customer', 'items', 'payments.method', 'payments.recorder', 'payments.voider', 'payments.refunder', 'creator', 'canceller']);

        return view('livewire.transactions.show');
    }
}
