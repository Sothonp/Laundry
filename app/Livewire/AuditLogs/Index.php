<?php

namespace App\Livewire\AuditLogs;

use App\Livewire\Concerns\RequiresAdmin;
use App\Livewire\Concerns\WithDateRange;
use App\Models\AuditLog;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Read-only history of every financial change: who, when, and from which value to which. */
#[Title('Audit Log')]
class Index extends Component
{
    use RequiresAdmin, WithDateRange, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'event')]
    public string $event = '';

    #[Url(as: 'user')]
    public string $userId = '';

    public function mount(): void
    {
        $this->admin();
        $this->range = request()->query('range', 'week');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'event', 'userId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        [$from, $to] = $this->bounds();
        $search = trim($this->search);

        $logs = AuditLog::with('user')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($this->event !== '', fn ($q) => $q->where('event', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $this->event).'%'))
            ->when($this->userId !== '', fn ($q) => $q->where('user_id', (int) $this->userId))
            ->when($search !== '', fn ($q) => $q->where('description', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25);

        return view('livewire.audit-logs.index', [
            'logs' => $logs,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'groups' => [
                'transaction' => 'Transactions', 'payment' => 'Payments', 'expense' => 'Expenses',
                'cash_register' => 'Cash register', 'exchange_rate' => 'Exchange rate',
                'employee' => 'Employees', 'service' => 'Services', 'settings' => 'Settings', 'auth' => 'Sign-ins',
            ],
        ]);
    }
}
