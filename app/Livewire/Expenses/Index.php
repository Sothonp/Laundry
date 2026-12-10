<?php

namespace App\Livewire\Expenses;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Livewire\Concerns\WithDateRange;
use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\ExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('Expenses')]
class Index extends Component
{
    use HandlesServiceErrors, WithDateRange, WithPagination;

    // Form
    public string $description = '';

    public string $categoryId = '';

    public string $registerId = '';

    public string $amount = '';

    public ?int $editingId = null;

    // Filters
    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'category')]
    public string $categoryFilter = '';

    #[Url(as: 'source')]
    public string $sourceFilter = '';

    // Void dialog (admin)
    public ?int $voidingId = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Expense::class);
        $this->range = request()->query('range', 'month');
        $this->registerId = (string) CashRegister::orderBy('sort_order')->value('id');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'categoryFilter', 'sourceFilter', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function save(ExpenseService $service): void
    {
        $this->resetErrorBag();
        $data = [
            'description' => $this->description,
            'category_id' => $this->categoryId,
            'register_id' => $this->registerId,
            'amount' => $this->amount,
        ];

        try {
            if ($this->editingId) {
                $expense = Expense::findOrFail($this->editingId);
                $this->authorize('update', $expense);
                $saved = $service->update($expense, $data, auth()->user());
                $this->toast("Expense {$saved->code} updated.");
            } else {
                $this->authorize('create', Expense::class);
                $saved = $service->record($data, auth()->user());
                $this->toast("Expense {$saved->code} recorded.");
            }
        } catch (ValidationException $e) {
            $this->failWith($e, ['category_id' => 'categoryId', 'register_id' => 'registerId']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->resetForm();
        $this->resetPage();
    }

    public function edit(int $id): void
    {
        $expense = Expense::findOrFail($id);
        $this->authorize('update', $expense);

        $this->editingId = $expense->id;
        $this->description = $expense->description;
        $this->categoryId = (string) $expense->expense_category_id;
        $this->registerId = (string) $expense->cash_register_id;
        $this->amount = rtrim(rtrim((string) $expense->amount, '0'), '.');
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function openVoid(int $id): void
    {
        $this->authorize('void', Expense::findOrFail($id));
        $this->voidingId = $id;
        $this->reason = '';
        $this->resetErrorBag();
    }

    public function closeVoid(): void
    {
        $this->reset(['voidingId', 'reason']);
    }

    public function confirmVoid(ExpenseService $service): void
    {
        $expense = Expense::findOrFail($this->voidingId);
        $this->authorize('void', $expense);

        try {
            $service->void($expense, $this->reason, auth()->user());
        } catch (ValidationException $e) {
            $this->failWith($e);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->toast("Expense {$expense->code} voided.");
        $this->closeVoid();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'categoryFilter', 'sourceFilter', 'from', 'to']);
        $this->range = 'month';
        $this->resetPage();
    }

    /** Expense report as a spreadsheet-friendly CSV of the current filter. */
    public function exportCsv(): StreamedResponse
    {
        $this->authorize('viewAny', Expense::class);
        $rows = $this->query()->with(['category', 'register', 'recorder'])->get();
        $name = 'expenses-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 (Khmer text) correctly
            fputcsv($out, ['Expense ID', 'Date', 'Time', 'Description', 'Category', 'Paid from', 'Currency', 'Amount', 'Status', 'Recorded by']);
            foreach ($rows as $e) {
                fputcsv($out, [$e->code, $e->expense_date->toDateString(), $e->expensed_at->format('H:i'), $e->description, $e->category?->name, $e->register?->name, $e->currency->value, $e->amount, $e->status, $e->recorder?->name]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function resetForm(): void
    {
        $this->reset(['description', 'categoryId', 'amount', 'editingId']);
        $this->registerId = (string) CashRegister::orderBy('sort_order')->value('id');
        $this->resetErrorBag();
    }

    private function query()
    {
        [$from, $to] = $this->bounds();
        $search = trim($this->search);

        return Expense::query()
            ->when($from, fn ($q) => $q->where('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('expense_date', '<=', $to))
            ->when($this->categoryFilter !== '', fn ($q) => $q->where('expense_category_id', (int) $this->categoryFilter))
            ->when($this->sourceFilter !== '', fn ($q) => $q->where('cash_register_id', (int) $this->sourceFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $q->where(fn ($w) => $w->where('description', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->orderByDesc('expensed_at')->orderByDesc('id');
    }

    public function render()
    {
        $expenses = $this->query()->with(['category', 'register', 'recorder'])->paginate(15);

        $totals = (clone $this->query())->reorder()->active()
            ->selectRaw('currency, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amount')
            ->groupBy('currency')->get()->keyBy('currency');

        return view('livewire.expenses.index', [
            'expenses' => $expenses,
            'totals' => $totals,
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('sort_order')->get(),
            'allCategories' => ExpenseCategory::orderBy('sort_order')->get(),
            'registers' => CashRegister::orderBy('sort_order')->get(),
            'selectedRegister' => CashRegister::find($this->registerId),
            'canRecord' => auth()->user()->can('create', Expense::class),
        ]);
    }
}
