<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Quotation extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'draft' => ['Draft', 'gray'],
        'sent' => ['Sent', 'cyan'],
        'accepted' => ['Accepted', 'green'],
        'rejected' => ['Rejected', 'red'],
        'cancelled' => ['Cancelled', 'gray'],
        'superseded' => ['Superseded', 'purple'], // replaced by an accepted revision
    ];

    /** Statuses that still hold beds (count against availability). */
    public const BOOKED_STATUSES = ['accepted'];

    /** Quotations still waiting for an answer: they hold no beds yet. */
    public const OPEN_STATUSES = ['draft', 'sent'];

    protected $fillable = [
        'client_id', 'client_address_id', 'delivery_address', 'start_date', 'end_date', 'days',
        'valid_until', 'discount', 'tax_rate', 'notes', 'payment_terms', 'terms',
    ];

    /** Cached per-status counts for the quotations list tabs (cleared whenever a quotation changes). */
    public const COUNTS_CACHE = 'quotations.status-counts';

    protected static function booted(): void
    {
        $forget = fn () => \Illuminate\Support\Facades\Cache::forget(self::COUNTS_CACHE);
        static::saved($forget);
        static::deleted($forget);
        static::restored($forget);
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'valid_until' => 'date',
            'accepted_at' => 'datetime',
            'due_date' => 'date',
            'term_days' => 'integer',
            'amount_paid' => 'decimal:2',
            'days' => 'integer',
            'items_total' => 'decimal:2',
            'addons_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function clientAddress(): BelongsTo
    {
        return $this->belongsTo(ClientAddress::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    /** Still to pay on this booking. */
    public function balance(): float
    {
        return max(0, round((float) $this->total - (float) $this->amount_paid, 2));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'accepted' && $this->balance() > 0 && $this->due_date?->lt(today());
    }

    /** Payment state of an accepted booking: [key, label, badge colour], or null if not billed. */
    public function paymentStatus(): ?array
    {
        if ($this->status !== 'accepted') {
            return null;
        }

        return match (true) {
            $this->balance() <= 0 => ['paid', 'Paid', 'green'],
            $this->isOverdue() => ['overdue', 'Overdue', 'red'],
            (float) $this->amount_paid > 0 => ['partial', 'Partly paid', 'cyan'],
            default => ['unpaid', 'Unpaid', 'gray'],
        };
    }

    /** Due date for a booking starting on $start with a credit term of $days. */
    public static function dueDateFor(Carbon $start, int $days): Carbon
    {
        return $start->copy()->addDays($days);
    }

    /** Re-total amount_paid from the payments table. */
    public function refreshAmountPaid(): void
    {
        $this->forceFill(['amount_paid' => (float) Payment::where('quotation_id', $this->id)->sum('amount')])->save();
    }

    /** The quotation this one revises. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    /** Revisions made from this quotation. */
    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Quotation number without the revision suffix, e.g. QT-2026-0001. */
    public function baseNumber(): string
    {
        return preg_replace('/-R\d+$/', '', $this->quote_no);
    }

    /**
     * Quotations whose beds should not count against this one:
     * itself, plus the accepted quotation it is revising (it will be replaced).
     *
     * @return list<int>
     */
    public function availabilityExclusions(): array
    {
        return array_values(array_filter([$this->id, $this->parent?->status === 'accepted' ? $this->parent_id : null]));
    }

    /**
     * Copy this accepted quotation into a new draft revision (QT-2026-0001-R1).
     */
    public function createRevision(int $userId): self
    {
        $base = $this->baseNumber();
        $next = (int) static::withTrashed()->where('quote_no', 'like', "{$base}-R%")->lockForUpdate()->max('revision') + 1;

        $revision = $this->replicate([
            'quote_no', 'number_year', 'status', 'accepted_at', 'accepted_by', 'override_reason', 'created_by', 'parent_id', 'revision',
            'due_date', 'amount_paid', // set again when the revision is accepted
        ]); // number_seq is kept so searching "42" also finds QT-2026-0042-R1
        $revision->forceFill([
            'quote_no' => "{$base}-R{$next}",
            'parent_id' => $this->id,
            'revision' => $next,
            'status' => 'draft',
            'created_by' => $userId,
            'valid_until' => today()->addDays(7),
        ])->save();

        foreach ($this->items as $item) {
            $revision->items()->create($item->only(['product_id', 'product_name', 'quantity', 'unit_price', 'price_source', 'line_total']));
        }
        foreach ($this->addons as $addon) {
            $revision->addons()->create($addon->only(['addon_id', 'name', 'charge_type', 'quantity', 'unit_price', 'line_total']));
        }

        return $revision;
    }

    /** An open (draft/sent) revision of this quotation, if any. */
    public function openRevision(): ?self
    {
        return $this->revisions()->whereIn('status', ['draft', 'sent'])->latest('id')->first();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(BedMovement::class)->orderBy('moved_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(QuotationAttachment::class)->orderBy('type')->latest('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(QuotationActivity::class)->latest('created_at')->latest('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(QuotationAddon::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        // Each part is looked up on its own index first, then combined as "id IN (...) OR client_id IN (...)".
        // (One big OR across columns would make the database read every row.)
        // Document numbers match from the start; a plain number matches the sequence ("42" → QT-2026-0042);
        // client names match anywhere.
        $like = addcslashes($term, '%_\\').'%';
        $cap = 10000; // a prefix this broad ("QT") is not a useful search anyway

        $ids = collect(['quote_no', 'po_number', 'so_number'])
            ->flatMap(fn ($column) => static::withTrashed()->where($column, 'like', $like)->limit($cap)->pluck('id'));
        if (ctype_digit($term) && strlen($term) <= 9) {
            $ids = $ids->merge(static::withTrashed()->where('number_seq', (int) $term)->limit($cap)->pluck('id'));
        }
        $clientIds = Client::withTrashed()->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->limit(1000)->pluck('id');

        $query->where(fn ($q) => $q
            ->whereIn($this->qualifyColumn('id'), $ids->unique()->values()->all() ?: [0])
            ->when($clientIds->isNotEmpty(), fn ($q) => $q->orWhereIn($this->qualifyColumn('client_id'), $clientIds->all())));
    }

    /** Inclusive day count: Dec 1 → Dec 5 = 5 days. */
    public static function daysBetween(Carbon|string $start, Carbon|string $end): int
    {
        return Carbon::parse($start)->startOfDay()->diffInDays(Carbon::parse($end)->startOfDay()) + 1;
    }

    /**
     * Give a new (non-revision) quotation the next number of the year, e.g. QT-2026-0042.
     * Uses the indexed (number_year, number_seq) pair, so it stays instant with millions of rows.
     */
    public function assignNumber(): void
    {
        $year = (int) now()->format('Y');
        $last = (int) static::withTrashed()->where('number_year', $year)->lockForUpdate()->max('number_seq');

        $this->number_year = $year;
        $this->number_seq = $last + 1;
        $this->quote_no = 'QT-'.$year.'-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** The number the next new quotation would get. */
    public static function nextNumber(): string
    {
        $probe = new static;
        $probe->assignNumber();

        return $probe->quote_no;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true);
    }

    public function isExpired(): bool
    {
        return $this->isEditable() && $this->valid_until && $this->valid_until->lt(today());
    }

    public function statusLabel(): string
    {
        return $this->isExpired() ? 'Expired' : self::STATUSES[$this->status][0];
    }

    public function statusColor(): string
    {
        return $this->isExpired() ? 'amber' : self::STATUSES[$this->status][1];
    }

    public function totalBeds(): int
    {
        return (int) $this->items->sum('quantity');
    }
}
