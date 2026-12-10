<?php

namespace App\Livewire\Reports;

use App\Services\ReportService;
use App\Support\Charts;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Yearly Report')]
class Yearly extends Component
{
    #[Url]
    public int $year = 0;

    /** Optional second year to compare against (0 = none). */
    #[Url]
    public int $compare = 0;

    public array $charts = [];

    public function mount(): void
    {
        $this->year = $this->year ?: CarbonImmutable::today()->year;
        if ($this->compare === 0 && $this->year > min(Monthly::availableYears())) {
            $this->compare = $this->year - 1;
        }
    }

    public function render(ReportService $reports)
    {
        $year = max(2000, min(2100, $this->year));
        $data = $reports->periodReport('year', CarbonImmutable::create($year, 1, 1));

        $compareData = $this->compare && $this->compare !== $year
            ? $reports->periodReport('year', CarbonImmutable::create(max(2000, min(2100, $this->compare)), 1, 1))
            : null;

        $monthNames = array_map(fn ($m) => CarbonImmutable::create(2000, $m, 1)->format('M'), range(1, 12));
        $series = fn (array $rows, string $col) => array_map(fn ($r) => (float) $r[$col], array_values($rows));

        $this->charts = [
            'incomeExpenses' => Charts::incomeVsExpenses($data['rows'], [Charts::class, 'monthShort']),
            'trend' => Charts::trend($data['rows'], [Charts::class, 'monthShort']),
            'methods' => Charts::methodBreakdown($data['report']['methods']),
            'categories' => Charts::expenseCategories($data['report']['expenses']['by_category']),
            'compare' => [
                'type' => 'bar',
                'format' => 'khr',
                'labels' => $monthNames,
                'datasets' => array_values(array_filter([
                    ['key' => 'income', 'label' => (string) $year, 'data' => $series($data['rows'], 'income')],
                    $compareData ? ['key' => 'other', 'label' => (string) $this->compare, 'data' => $series($compareData['rows'], 'income')] : null,
                ])),
            ],
        ];

        return view('livewire.reports.yearly', [
            'data' => $data,
            'compareData' => $compareData,
            'years' => Monthly::availableYears(),
            'selectedYear' => $year,
        ]);
    }
}
