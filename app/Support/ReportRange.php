<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The date range a report covers, from ?range=this_month (a preset) or ?from=&to= (custom).
 * Also picks how to group the chart (by day for short ranges, by month otherwise).
 */
class ReportRange
{
    public const PRESETS = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_quarter' => 'This quarter',
        'this_year' => 'This year',
        'last_year' => 'Last year',
        'last_12' => 'Last 12 months',
        'custom' => 'Custom range',
    ];

    /** Longest range a report accepts, so a typo like year 0202 can't scan everything. */
    private const MAX_YEARS = 10;

    public function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly string $preset,
    ) {}

    public static function fromRequest(Request $request, string $default = 'this_month'): self
    {
        $preset = array_key_exists($request->input('range'), self::PRESETS) ? $request->input('range') : $default;
        $today = today();

        // A custom from/to wins when both are valid dates.
        if ($request->filled('from') || $request->filled('to')) {
            $from = self::parse($request->input('from'));
            $to = self::parse($request->input('to'));
            if ($from || $to) {
                $from ??= $to->copy()->startOfMonth();
                $to ??= $from->copy()->endOfMonth();
                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from];
                }
                if ($from->lt($to->copy()->subYears(self::MAX_YEARS))) {
                    $from = $to->copy()->subYears(self::MAX_YEARS)->addDay();
                }

                return new self($from->startOfDay(), $to->startOfDay(), 'custom');
            }
        }

        [$from, $to] = match ($preset) {
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$today->copy()->startOfQuarter(), $today->copy()->endOfQuarter()],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
            'last_year' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
            'last_12' => [$today->copy()->startOfMonth()->subMonths(11), $today->copy()->endOfMonth()],
            default => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        };

        return new self($from->startOfDay(), $to->startOfDay(), $preset === 'custom' ? 'this_month' : $preset);
    }

    private static function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value && $date->year >= 2000 && $date->year <= 2100 ? $date : null;
    }

    /** Inclusive number of days in the range. */
    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function fromDate(): string
    {
        return $this->from->toDateString();
    }

    /** The day after the range: "date < this" includes the whole last day whatever the time part. */
    public function endExclusive(): string
    {
        return $this->to->copy()->addDay()->toDateString();
    }

    /** The same-length period just before this one, for "vs previous period". */
    public function previous(): self
    {
        $days = $this->days();

        return new self($this->from->copy()->subDays($days), $this->from->copy()->subDay(), 'custom');
    }

    public function label(): string
    {
        if ($this->from->isSameDay($this->to)) {
            return $this->from->format('M d, Y');
        }
        if ($this->from->isSameYear($this->to)) {
            return $this->from->format('M d').' – '.$this->to->format('M d, Y');
        }

        return $this->from->format('M d, Y').' – '.$this->to->format('M d, Y');
    }

    /** 'day' for ranges up to ~2 months, otherwise 'month'. */
    public function grouping(): string
    {
        return $this->days() <= 62 ? 'day' : 'month';
    }

    /** SQL expression giving the period key ("2026-12-05" or "2026-12") for a date column. */
    public function periodSql(string $column): string
    {
        return 'SUBSTR('.$column.', 1, '.($this->grouping() === 'day' ? 10 : 7).')';
    }

    /**
     * Every period in the range, in order, so empty days/months still show as zero.
     *
     * @return array<string, array{label: string, full: string}>
     */
    public function periods(): array
    {
        $periods = [];
        if ($this->grouping() === 'day') {
            for ($d = $this->from->copy(); $d->lte($this->to); $d->addDay()) {
                $periods[$d->format('Y-m-d')] = ['label' => $d->format('j'), 'full' => $d->format('D, M d, Y')];
            }
        } else {
            for ($m = $this->from->copy()->startOfMonth(); $m->lte($this->to); $m->addMonthNoOverflow()) {
                $periods[$m->format('Y-m')] = ['label' => $m->format($this->from->isSameYear($this->to) ? 'M' : "M 'y"), 'full' => $m->format('F Y')];
            }
        }

        return $periods;
    }

    /** Query string to keep this range in links and the export button. */
    public function query(): array
    {
        return $this->preset === 'custom'
            ? ['from' => $this->fromDate(), 'to' => $this->to->toDateString()]
            : ['range' => $this->preset];
    }

    public function fileSuffix(): string
    {
        return $this->fromDate().'_to_'.$this->to->toDateString();
    }
}
