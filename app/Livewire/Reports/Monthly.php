<?php

namespace App\Livewire\Reports;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Transaction;
use App\Services\ReportService;
use App\Support\Charts;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Monthly Report')]
class Monthly extends Component
{
    #[Url]
    public int $year = 0;

    #[Url]
    public int $month = 0;

    public array $charts = [];

    public function mount(): void
    {
        $today = CarbonImmutable::today();
        $this->year = $this->year ?: $today->year;
        $this->month = $this->month ?: $today->month;
    }

    public function shift(int $by): void
    {
        $d = CarbonImmutable::create($this->year, $this->month, 1)->addMonths($by);
        $this->year = $d->year;
        $this->month = $d->month;
    }

    public function thisMonth(): void
    {
        $today = CarbonImmutable::today();
        $this->year = $today->year;
        $this->month = $today->month;
    }

    /** Years that have any data, plus the current year. @return list<int> */
    public static function availableYears(): array
    {
        $first = collect([
            Payment::min('paid_date'),
            Transaction::min('transaction_date'),
            Expense::min('expense_date'),
        ])->filter()->map(fn ($d) => (int) substr((string) $d, 0, 4))->min() ?? CarbonImmutable::today()->year;

        return range(CarbonImmutable::today()->year, min($first, CarbonImmutable::today()->year));
    }

    public function render(ReportService $reports)
    {
        $year = max(2000, min(2100, $this->year));
        $month = max(1, min(12, $this->month));
        $data = $reports->periodReport('month', CarbonImmutable::create($year, $month, 1));

        $this->charts = [
            'daily' => Charts::stackedByMethod($data['rows'], [Charts::class, 'dayLabel']),
            'methods' => Charts::methodBreakdown($data['report']['methods']),
            'categories' => Charts::expenseCategories($data['report']['expenses']['by_category']),
            'incomeExpenses' => Charts::incomeVsExpenses($data['rows'], [Charts::class, 'dayLabel']),
        ];

        return view('livewire.reports.monthly', [
            'data' => $data,
            'years' => self::availableYears(),
            'selectedYear' => $year,
            'selectedMonth' => $month,
        ]);
    }
}
