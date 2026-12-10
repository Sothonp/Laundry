<?php

namespace App\Livewire\Concerns;

use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;

/** Today / Yesterday / This week / This month / This year / All / Custom range filter. */
trait WithDateRange
{
    #[Url(as: 'range')]
    public string $range = 'today';

    #[Url(as: 'from')]
    public ?string $from = null;

    #[Url(as: 'to')]
    public ?string $to = null;

    /** @return array<string, string> */
    public function rangeOptions(): array
    {
        return [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'week' => 'This week',
            'month' => 'This month',
            'year' => 'This year',
            'all' => 'All time',
            'custom' => 'Custom range',
        ];
    }

    /**
     * Inclusive [from, to] dates (Y-m-d) in Cambodia time, or [null, null] for "all".
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function bounds(): array
    {
        $today = CarbonImmutable::today();

        return match ($this->range) {
            'yesterday' => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            'week' => [$today->startOfWeek()->toDateString(), $today->endOfWeek()->toDateString()],
            'month' => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
            'year' => [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()],
            'all' => [null, null],
            'custom' => $this->customBounds(),
            default => [$today->toDateString(), $today->toDateString()],
        };
    }

    /** @return array{0: ?string, 1: ?string} */
    private function customBounds(): array
    {
        $from = $this->validDate($this->from);
        $to = $this->validDate($this->to);

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function validDate(?string $value): ?string
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public function updatedRange(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function rangeLabel(): string
    {
        [$from, $to] = $this->bounds();

        if ($from === null && $to === null) {
            return $this->range === 'all' ? 'All time' : 'Any date';
        }
        if ($from === $to) {
            return CarbonImmutable::parse($from)->format('j M Y');
        }

        return ($from ? CarbonImmutable::parse($from)->format('j M Y') : '…').' – '.($to ? CarbonImmutable::parse($to)->format('j M Y') : '…');
    }
}
