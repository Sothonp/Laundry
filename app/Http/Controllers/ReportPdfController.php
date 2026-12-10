<?php

namespace App\Http\Controllers;

use App\Services\BusinessSettings;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** PDF downloads of the daily / monthly / yearly reports (admin only, see routes). */
class ReportPdfController extends Controller
{
    public function daily(Request $request, ReportService $reports, BusinessSettings $settings): Response
    {
        $date = $this->date($request->query('date'));

        return $this->render($reports->periodReport('day', $date), $settings, "daily-report-{$date->toDateString()}.pdf");
    }

    public function monthly(Request $request, ReportService $reports, BusinessSettings $settings): Response
    {
        $year = $this->clamp($request->integer('year', CarbonImmutable::today()->year), 2000, 2100);
        $month = $this->clamp($request->integer('month', CarbonImmutable::today()->month), 1, 12);

        return $this->render($reports->periodReport('month', CarbonImmutable::create($year, $month, 1)), $settings, sprintf('monthly-report-%04d-%02d.pdf', $year, $month));
    }

    public function yearly(Request $request, ReportService $reports, BusinessSettings $settings): Response
    {
        $year = $this->clamp($request->integer('year', CarbonImmutable::today()->year), 2000, 2100);

        return $this->render($reports->periodReport('year', CarbonImmutable::create($year, 1, 1)), $settings, "yearly-report-{$year}.pdf");
    }

    private function render(array $data, BusinessSettings $settings, string $filename): Response
    {
        return Pdf::loadView('pdf.report', ['data' => $data, 'business' => $settings->all(), 'generatedAt' => now()])
            ->setPaper('a4')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->download($filename);
    }

    private function date(?string $value): CarbonImmutable
    {
        try {
            return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                ? CarbonImmutable::createFromFormat('Y-m-d', $value)->startOfDay()
                : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    private function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
