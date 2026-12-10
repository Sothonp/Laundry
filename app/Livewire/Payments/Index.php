<?php

namespace App\Livewire\Payments;

use App\Enums\PaymentStatus;
use App\Livewire\Concerns\WithDateRange;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Payments')]
class Index extends Component
{
    use WithDateRange, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'method')]
    public string $method = '';

    #[Url(as: 'status')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Payment::class);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'method', 'status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'method', 'status', 'from', 'to']);
        $this->range = 'today';
        $this->resetPage();
    }

    private function query()
    {
        [$from, $to] = $this->bounds();
        $search = trim($this->search);

        return Payment::query()
            ->with(['transaction.customer', 'method', 'recorder'])
            // Payments are dated by the day the money was received, not the order date.
            ->when($from, fn ($q) => $q->where('paid_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('paid_date', '<=', $to))
            ->when($this->method !== '', fn ($q) => $q->whereHas('method', fn ($m) => $m->where('code', $this->method)))
            ->when(in_array($this->status, array_column(PaymentStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $this->status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $q->where(fn ($w) => $w
                    ->where('code', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhereHas('transaction', fn ($t) => $t->where('code', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like))));
            })
            ->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function render()
    {
        $payments = $this->query()->paginate(20);

        // Money that really arrived within the current filter, per currency.
        $totals = (clone $this->query())->reorder()->received()
            ->selectRaw('currency, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amount')
            ->groupBy('currency')->get()->keyBy('currency');

        return view('livewire.payments.index', [
            'payments' => $payments,
            'totals' => $totals,
            'methods' => PaymentMethod::orderBy('sort_order')->get(),
            'statuses' => PaymentStatus::cases(),
        ]);
    }
}
