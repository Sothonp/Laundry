<?php

namespace App\Support;

use App\Models\PaymentMethod;
use Carbon\CarbonImmutable;

/**
 * Builds the JSON the <x-chart> component draws. All chart values are KHR estimates: each payment valued
 * in riel at the exchange rate frozen when it was received (so USD is converted at its own historical rate).
 * Display-only floats are fine here; no totals are ever calculated from these numbers.
 */
final class Charts
{
    /** @return array<string, string> code => display name */
    public static function methodNames(): array
    {
        return PaymentMethod::orderBy('sort_order')->pluck('name', 'code')->all();
    }

    private static function num(mixed $v): float
    {
        return (float) $v;
    }

    /**
     * Revenue per period, stacked by payment method.
     *
     * @param  array<string, array<string, mixed>>  $rows  period key => series row
     * @param  callable(string): string  $label
     */
    public static function stackedByMethod(array $rows, callable $label): array
    {
        $datasets = [];
        foreach (self::methodNames() as $code => $name) {
            $datasets[] = [
                'key' => $code,
                'label' => $name,
                'data' => array_map(fn ($r) => self::num($r[$code] ?? 0), array_values($rows)),
            ];
        }

        return [
            'type' => 'bar',
            'stacked' => true,
            'format' => 'khr',
            'labels' => array_map($label, array_keys($rows)),
            'datasets' => $datasets,
        ];
    }

    /** Income (after refunds) next to expenses, per period. */
    public static function incomeVsExpenses(array $rows, callable $label): array
    {
        return [
            'type' => 'bar',
            'format' => 'khr',
            'labels' => array_map($label, array_keys($rows)),
            'datasets' => [
                ['key' => 'income', 'label' => 'Income', 'data' => array_map(fn ($r) => self::num($r['income']), array_values($rows))],
                ['key' => 'expenses', 'label' => 'Expenses', 'data' => array_map(fn ($r) => self::num($r['expenses']), array_values($rows))],
            ],
        ];
    }

    /** Income and net result as lines (historical trend). */
    public static function trend(array $rows, callable $label): array
    {
        return [
            'type' => 'line',
            'format' => 'khr',
            'labels' => array_map($label, array_keys($rows)),
            'datasets' => [
                ['key' => 'income', 'label' => 'Income', 'data' => array_map(fn ($r) => self::num($r['income']), array_values($rows)), 'fill' => true],
                ['key' => 'net', 'label' => 'Net after expenses', 'data' => array_map(fn ($r) => self::num($r['net']), array_values($rows))],
            ],
        ];
    }

    /** Single-series revenue bars. */
    public static function income(array $rows, callable $label): array
    {
        return [
            'type' => 'bar',
            'format' => 'khr',
            'legend' => false,
            'labels' => array_map($label, array_keys($rows)),
            'datasets' => [
                ['key' => 'income', 'label' => 'Income', 'data' => array_map(fn ($r) => self::num($r['income']), array_values($rows))],
            ],
        ];
    }

    /**
     * Share of revenue by payment method (from ReportService::summary()['methods']).
     *
     * @param  array<string, array<string, mixed>>  $methods
     */
    public static function methodBreakdown(array $methods): array
    {
        return [
            'type' => 'doughnut',
            'format' => 'khr',
            'labels' => array_values(array_map(fn ($m) => $m['name'], $methods)),
            'datasets' => [[
                'label' => 'Revenue',
                'keys' => array_keys($methods),
                'data' => array_values(array_map(fn ($m) => self::num($m['credited_khr']), $methods)),
            ]],
        ];
    }

    /** Expenses by category, valued in KHR at each expense's own rate. */
    public static function expenseCategories(array $categories): array
    {
        return [
            'type' => 'bar',
            'format' => 'khr',
            'legend' => false,
            'labels' => array_column($categories, 'name'),
            'datasets' => [
                ['key' => 'expenses', 'label' => 'Expenses', 'data' => array_map(fn ($c) => self::num($c['khr_equiv']), $categories)],
            ],
        ];
    }

    public static function dayLabel(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j M');
    }

    public static function monthLabel(string $ym): string
    {
        return CarbonImmutable::parse($ym.'-01')->format('M Y');
    }

    public static function monthShort(string $ym): string
    {
        return CarbonImmutable::parse($ym.'-01')->format('M');
    }
}
