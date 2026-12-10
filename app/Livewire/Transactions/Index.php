<?php

namespace App\Livewire\Transactions;

use App\Enums\SettlementStatus;
use App\Livewire\Concerns\WithDateRange;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\Transaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Transactions')]
class Index extends Component
{
    use WithDateRange, WithPagination;

    /** Search, service, payment status and order status are no longer in the filter box (only Date and Paid with are), so they are kept off the URL: an old link cannot hide rows. */
    public string $search = '';

    public string $serviceId = '';

    #[Url(as: 'method')]
    public string $method = '';

    public string $paymentStatus = '';

    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Transaction::class);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'serviceId', 'method', 'paymentStatus', 'status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'serviceId', 'method', 'paymentStatus', 'status', 'from', 'to']);
        $this->range = 'today';
        $this->resetPage();
    }

    private function query()
    {
        [$from, $to] = $this->bounds();
        $search = trim($this->search);

        return Transaction::query()
            ->with(['customer', 'creator', 'items'])
            ->when($from, fn ($q) => $q->where('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('transaction_date', '<=', $to))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $q->where(fn ($w) => $w
                    ->where('code', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->when($this->serviceId !== '', fn ($q) => $q->whereHas('items', fn ($i) => $i->where('service_id', (int) $this->serviceId)))
            ->when($this->method !== '', fn ($q) => $q->whereHas('payments', fn ($p) => $p->whereIn('status', ['confirmed', 'refunded'])
                ->whereHas('method', fn ($m) => $m->where('code', $this->method))))
            ->when(in_array($this->paymentStatus, array_column(SettlementStatus::cases(), 'value'), true), fn ($q) => $q->where('payment_status', $this->paymentStatus))
            ->when(in_array($this->status, ['active', 'cancelled'], true), fn ($q) => $q->where('status', $this->status))
            ->orderByDesc('transacted_at')->orderByDesc('id');
    }

    public function render()
    {
        /** @var LengthAwarePaginator $transactions */
        $transactions = $this->query()->paginate(15);

        return view('livewire.transactions.index', [
            'transactions' => $transactions,
            'services' => Service::ordered()->get(),
            'methods' => PaymentMethod::orderBy('sort_order')->get(),
            'statuses' => SettlementStatus::cases(),
        ]);
    }
}
