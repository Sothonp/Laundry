<?php

namespace App\Livewire\Reports;

use App\Models\Expense;
use App\Models\Payment;
use App\Services\ReportService;
use App\Support\Charts;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Daily Report')]
class Daily extends Component
{
    #[Url]
    public string $date = '';

    public array $charts = [];

    public function mount(): void
    {
        $this->date = $this->validDate($this->date) ?? CarbonImmutable::today()->toDateString();
    }

    public function previous(): void
    {
        $this->date = CarbonImmutable::parse($this->date)->subDay()->toDateString();
    }

    public function next(): void
    {
        $this->date = CarbonImmutable::parse($this->date)->addDay()->toDateString();
    }

    public function today(): void
    {
        $this->date = CarbonImmutable::today()->toDateString();
    }

    private function validDate(?string $value): ?string
    {
        try {
            return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('Y-m-d', $value)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function render(ReportService $reports)
    {
        $date = $this->validDate($this->date) ?? CarbonImmutable::today()->toDateString();
        $data = $reports->periodReport('day', $date);

        $this->charts = [
            'trend' => Charts::stackedByMethod($data['rows'], [Charts::class, 'dayLabel']),
            'methods' => Charts::methodBreakdown($data['report']['methods']),
            'categories' => Charts::expenseCategories($data['report']['expenses']['by_category']),
        ];

        return view('livewire.reports.daily', [
            'data' => $data,
            'date' => $date,
            'payments' => Payment::with(['transaction.customer', 'method', 'recorder'])->where('paid_date', $date)->orderBy('paid_at')->get(),
            'expenses' => Expense::with(['category', 'register', 'recorder'])->where('expense_date', $date)->orderBy('expensed_at')->get(),
        ]);
    }
}
