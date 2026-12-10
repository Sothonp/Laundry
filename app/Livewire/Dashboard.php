<?php

namespace App\Livewire;

use App\Services\ReportService;
use App\Support\Charts;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Live overview of the business. Every figure is read from the payment / expense / transaction
 * tables on each refresh; there is no cached or hard-coded data.
 *
 * The page polls every 10 seconds (wire:poll), so a payment recorded on another computer shows up
 * here within seconds without anyone pressing refresh.
 */
#[Title('Dashboard')]
class Dashboard extends Component
{
    /** Chart.js configs; the front-end redraws whenever this changes. */
    public array $charts = [];

    public function render(ReportService $reports)
    {
        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth();
        $monthEnd = $today->endOfMonth();

        $todayReport = $reports->summary($today, $today);
        $monthReport = $reports->summary($monthStart, $monthEnd);

        // One pass over the last ~12 months feeds every chart.
        $seriesFrom = $today->subMonths(11)->startOfMonth()->min($today->startOfYear());
        $daily = $reports->dailySeries($seriesFrom, $today);
        $monthly = $reports->monthlyFromDaily($daily);

        $thisMonthDaily = array_filter($daily, fn ($_, $d) => $d >= $monthStart->toDateString(), ARRAY_FILTER_USE_BOTH);
        $stats = $reports->dayStats($thisMonthDaily, $monthStart, $monthEnd);

        $last30 = array_slice($daily, -30, null, true);
        $trend = array_slice($monthly, -12, null, true);
        $thisYear = array_filter($monthly, fn ($_, $m) => str_starts_with($m, (string) $today->year), ARRAY_FILTER_USE_BOTH);

        $this->charts = [
            'daily' => Charts::stackedByMethod($last30, [Charts::class, 'dayLabel']),
            'monthly' => Charts::income($thisYear, [Charts::class, 'monthShort']),
            'methods' => Charts::methodBreakdown($monthReport['methods']),
            'incomeExpenses' => Charts::incomeVsExpenses($last30, [Charts::class, 'dayLabel']),
            'trend' => Charts::trend($trend, [Charts::class, 'monthLabel']),
        ];

        return view('livewire.dashboard', [
            'today' => $todayReport,
            'month' => $monthReport,
            'stats' => $stats,
            'outstanding' => $reports->outstandingNow(),
            'now' => now(),
        ]);
    }
}
