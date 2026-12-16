<?php

namespace App\Services;

use App\Models\BedMovementItem;
use App\Models\NotificationRead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * In-app notifications, worked out from live data each time (no scheduler needed).
 *
 * Each notification has a stable key. A reminder with several stages (e.g. 3 days before and on the day)
 * gets a new key per stage, so it shows as unread again when the next stage is reached.
 * What is switched on, and how many days ahead, is set on the Settings page.
 */
class Notifications
{
    /**
     * label, hint, default on/off, default days (null = no days setting), days label, whether days is a single number.
     */
    public const TYPES = [
        'dispatch_due' => ['Dispatch reminder', 'Accepted bookings with beds still to dispatch, before the start date.', true, [3, 0], 'Remind me this many days before the start date (0 = on the day)', false],
        'dispatch_late' => ['Late dispatch', 'The start date has passed but beds were not dispatched yet.', true, null, null, false],
        'return_due' => ['Return reminder', 'Beds at a client, before their end date (time to arrange pick-up).', true, [1, 0], 'Remind me this many days before the end date (0 = on the day)', false],
        'return_overdue' => ['Overdue return', 'The end date has passed and beds are still at the client.', true, null, null, false],
        'quote_expiring' => ['Quotation expiring', 'Draft or sent quotations close to their valid-until date.', true, [2, 0], 'Remind me this many days before it expires', false],
        'payment_due' => ['Payment due reminder', 'Accepted bookings with a balance, before the payment due date (client credit term).', true, [3, 0], 'Remind me this many days before the due date (0 = on the day)', false],
        'payment_overdue' => ['Overdue payment', 'The due date has passed and the client still has a balance on the booking.', true, null, null, false],
        'overbooked' => ['Overbooked days', 'Days when booked beds are more than the stock (after an override, lost or damaged beds).', true, [14], 'Look this many days ahead', true],
    ];

    /** Look of each tone: chip classes and icon. */
    public const TONES = [
        'red' => ['bg-coral/15 text-coral', 'warning'],
        'amber' => ['bg-peach/25 text-amber-600 dark:text-peach', 'bell'],
        'cyan' => ['bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300', 'truck'],
        'purple' => ['bg-lavender/15 text-indigo dark:text-lavender', 'arrow-right'],
    ];

    private const MAX_DAYS = 60;

    /** @var array<int, Collection> per user, for this request */
    private array $built = [];

    public function __construct(private BedTracking $tracking, private AvailabilityService $availability) {}

    /** Current settings, with defaults filled in. @return array<string, array{enabled:bool, days:?list<int>}> */
    public static function settings(): array
    {
        $saved = (array) Setting::get('notifications', []);

        return collect(self::TYPES)->map(function ($type, $key) use ($saved) {
            [, , $enabled, $days] = $type;

            return [
                'enabled' => (bool) ($saved[$key]['enabled'] ?? $enabled),
                'days' => $days === null ? null : array_values($saved[$key]['days'] ?? $days),
            ];
        })->all();
    }

    /** "3, 1, 0" → [3, 1, 0] (unique, 0–60, largest first). */
    public static function parseDays(?string $text): array
    {
        return collect(preg_split('/[\s,]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($d) => (int) $d)
            ->filter(fn ($d) => $d >= 0 && $d <= self::MAX_DAYS)
            ->unique()->sortDesc()->values()->all();
    }

    /**
     * Everything that needs attention, most urgent first.
     *
     * @return Collection<int, array{key:string, type:string, tone:string, title:string, body:string, url:string, date:Carbon, read:bool}>
     */
    public function for(User $user): Collection
    {
        if (isset($this->built[$user->id])) {
            return $this->built[$user->id];
        }

        $settings = self::settings();
        $items = collect()
            ->merge($this->dispatches($settings))
            ->merge($this->returns($settings))
            ->merge($this->expiringQuotes($settings))
            ->merge($this->payments($settings))
            ->merge($this->overbooked($settings));

        $read = NotificationRead::where('user_id', $user->id)
            ->whereIn('key', $items->pluck('key'))->pluck('key')->flip();

        $tones = ['red' => 0, 'amber' => 1, 'cyan' => 2, 'purple' => 3];

        return $this->built[$user->id] = $items
            ->map(fn ($n) => $n + ['read' => $read->has($n['key'])])
            ->sortBy(fn ($n) => [$tones[$n['tone']] ?? 9, $n['date']->timestamp])
            ->values();
    }

    public function unreadCount(User $user): int
    {
        return $this->for($user)->where('read', false)->count();
    }

    public function markRead(User $user, iterable $keys): void
    {
        $rows = collect($keys)->unique()->map(fn ($key) => ['user_id' => $user->id, 'key' => $key, 'read_at' => now()])->values()->all();
        if ($rows) {
            NotificationRead::upsert($rows, ['user_id', 'key'], ['read_at']);
        }
        unset($this->built[$user->id]);
    }

    /** Dispatch reminders and late dispatches. */
    private function dispatches(array $settings): Collection
    {
        $due = $settings['dispatch_due'];
        $late = $settings['dispatch_late'];
        if (! $due['enabled'] && ! $late['enabled']) {
            return collect();
        }

        $ahead = $due['enabled'] ? (int) max($due['days'] ?: [0]) : 0;

        return Quotation::with('client:id,name', 'items', 'movements.items')
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('start_date', '<', today()->addDays($ahead + 1)->toDateString())
            ->where('end_date', '>=', today()->subDays(30)->toDateString())
            ->get()
            ->map(function (Quotation $q) use ($due, $late) {
                $toDispatch = $this->tracking->status($q)['to_deliver'];
                if ($toDispatch === 0) {
                    return null;
                }
                $daysLeft = (int) today()->diffInDays($q->start_date, false);
                $what = "{$q->client->name} · ".number_format($toDispatch).' '.str('bed')->plural($toDispatch)." · {$q->quote_no}";

                if ($daysLeft < 0) {
                    return $late['enabled'] ? $this->item("dispatch_late:{$q->id}", 'dispatch_late', 'red',
                        'Dispatch late by '.abs($daysLeft).' '.str('day')->plural(abs($daysLeft)), $what, $q, $q->start_date) : null;
                }

                $stage = $due['enabled'] ? $this->stage($due['days'], $daysLeft) : null;

                return $stage === null ? null : $this->item("dispatch_due:{$q->id}:{$stage}", 'dispatch_due', $daysLeft === 0 ? 'amber' : 'cyan',
                    $this->when('Dispatch', $daysLeft), $what, $q, $q->start_date);
            })
            ->filter();
    }

    /** Return reminders and overdue returns (only for beds that are actually out). */
    private function returns(array $settings): Collection
    {
        $due = $settings['return_due'];
        $overdue = $settings['return_overdue'];
        if (! $due['enabled'] && ! $overdue['enabled']) {
            return collect();
        }

        $out = BedMovementItem::outstanding()->groupBy('quotation_id')->map->sum('outstanding');
        $ahead = $due['enabled'] ? (int) max($due['days'] ?: [0]) : -1;

        return Quotation::with('client:id,name')
            ->whereIn('id', $out->keys())
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->where('end_date', '<', today()->addDays(max($ahead, 0) + 1)->toDateString())
            ->get()
            ->map(function (Quotation $q) use ($out, $due, $overdue) {
                $beds = (int) $out[$q->id];
                $daysLeft = (int) today()->diffInDays($q->end_date, false);
                $what = "{$q->client->name} · ".number_format($beds).' '.str('bed')->plural($beds)." to collect · {$q->quote_no}";

                if ($daysLeft < 0) {
                    return $overdue['enabled'] ? $this->item("return_overdue:{$q->id}", 'return_overdue', 'red',
                        'Return overdue by '.abs($daysLeft).' '.str('day')->plural(abs($daysLeft)), $what, $q, $q->end_date) : null;
                }

                $stage = $due['enabled'] ? $this->stage($due['days'], $daysLeft) : null;

                return $stage === null ? null : $this->item("return_due:{$q->id}:{$stage}", 'return_due', $daysLeft === 0 ? 'amber' : 'purple',
                    $this->when('Return due', $daysLeft), $what, $q, $q->end_date);
            })
            ->filter();
    }

    private function expiringQuotes(array $settings): Collection
    {
        $setting = $settings['quote_expiring'];
        if (! $setting['enabled'] || ! $setting['days']) {
            return collect();
        }

        return Quotation::with('client:id,name')
            ->whereIn('status', Quotation::OPEN_STATUSES)
            ->where('valid_until', '>=', today()->toDateString())
            ->where('valid_until', '<', today()->addDays(max($setting['days']) + 1)->toDateString())
            ->get()
            ->map(function (Quotation $q) use ($setting) {
                $daysLeft = (int) today()->diffInDays($q->valid_until, false);
                $stage = $this->stage($setting['days'], $daysLeft);

                return $stage === null ? null : $this->item("quote_expiring:{$q->id}:{$stage}", 'quote_expiring', 'amber',
                    $daysLeft === 0 ? 'Quotation expires today' : $this->when('Quotation expires', $daysLeft),
                    "{$q->client->name} · {$q->quote_no} · ".money($q->total), $q, $q->valid_until);
            })
            ->filter();
    }

    private function overbooked(array $settings): Collection
    {
        $setting = $settings['overbooked'];
        $ahead = (int) ($setting['days'][0] ?? 0);
        if (! $setting['enabled'] || $ahead < 1) {
            return collect();
        }

        $products = Product::active()->orderBy('name')->get();
        if ($products->isEmpty()) {
            return collect();
        }
        $from = today();
        $calendar = $this->availability->calendar($products, $from, $from->copy()->addDays($ahead - 1));

        return $calendar['rows']->map(function (array $row) use ($from) {
            $bad = collect($row['cells'])->filter(fn ($cell) => $cell['free'] < 0);
            if ($bad->isEmpty()) {
                return null;
            }
            $first = Carbon::parse($bad->keys()->first());
            $worst = -$bad->min('free');

            return [
                'key' => "overbooked:{$row['product']->id}:{$first->toDateString()}",
                'type' => 'overbooked',
                'tone' => 'red',
                'title' => "{$row['product']->name} overbooked",
                'body' => 'Short by up to '.number_format($worst).' on '.$bad->count().' '.str('day')->plural($bad->count()).', from '.$first->format('M j'),
                'url' => route('availability.index', ['from' => $from->toDateString(), 'days' => 30, 'product' => $row['product']->id]),
                'date' => $first,
            ];
        })->filter()->values();
    }

    /** The reminder stage for $daysLeft: the smallest configured day that is ≥ daysLeft, or null if not yet due. */
    /** Payment reminders and overdue balances (accepted bookings that still owe money). */
    private function payments(array $settings): Collection
    {
        $due = $settings['payment_due'];
        $overdue = $settings['payment_overdue'];
        if (! $due['enabled'] && ! $overdue['enabled']) {
            return collect();
        }

        $ahead = $due['enabled'] ? (int) max($due['days'] ?: [0]) : -1;

        return Quotation::with('client:id,name')
            ->whereIn('status', Quotation::BOOKED_STATUSES)
            ->whereColumn('total', '>', 'amount_paid')
            ->whereNotNull('due_date')
            ->where('due_date', '<', today()->addDays($ahead + 1)->toDateString())
            ->when(! $overdue['enabled'], fn ($q) => $q->where('due_date', '>=', today()->toDateString()))
            ->orderBy('due_date')
            ->limit(500)
            ->get()
            ->map(function (Quotation $q) use ($due, $overdue) {
                $daysLeft = (int) today()->diffInDays($q->due_date, false);
                $what = "{$q->client->name} · ".money($q->balance())." balance · {$q->quote_no}";

                if ($daysLeft < 0) {
                    return $overdue['enabled'] ? $this->item("payment_overdue:{$q->id}", 'payment_overdue', 'red',
                        'Payment overdue by '.abs($daysLeft).' '.str('day')->plural(abs($daysLeft)), $what, $q, $q->due_date) : null;
                }

                $stage = $due['enabled'] ? $this->stage($due['days'], $daysLeft) : null;

                return $stage === null ? null : $this->item("payment_due:{$q->id}:{$stage}", 'payment_due', $daysLeft === 0 ? 'amber' : 'purple',
                    $this->when('Payment due', $daysLeft), $what, $q, $q->due_date);
            })
            ->filter();
    }

    private function stage(?array $days, int $daysLeft): ?int
    {
        return collect($days ?? [])->filter(fn ($d) => $d >= $daysLeft)->min();
    }

    private function when(string $what, int $daysLeft): string
    {
        return match ($daysLeft) {
            0 => "{$what} today",
            1 => "{$what} tomorrow",
            default => "{$what} in {$daysLeft} days",
        };
    }

    private function item(string $key, string $type, string $tone, string $title, string $body, Quotation $q, Carbon $date): array
    {
        return ['key' => $key, 'type' => $type, 'tone' => $tone, 'title' => $title, 'body' => $body,
            'url' => route('quotations.show', $q), 'date' => $date->copy()];
    }
}
