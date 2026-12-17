<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Services\AvailabilityService;
use App\Services\BedTracking;
use App\Services\QuotationCalculator;
use App\Services\QuotationHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuotationController extends Controller
{
    public function __construct(
        private readonly QuotationCalculator $calculator,
        private readonly AvailabilityService $availability,
        private readonly QuotationHistory $history,
        private readonly BedTracking $tracking,
    ) {}

    /** Sortable columns on the list: key => [label, first direction when clicked]. */
    public const SORTS = [
        'quote_no' => ['Quote No', 'desc'],
        'client' => ['Client', 'asc'],
        'rental' => ['Rental dates', 'asc'],
        'beds' => ['Beds', 'desc'],
        'total' => ['Total', 'desc'],
        'status' => ['Status', 'asc'],
        'created' => ['Created', 'desc'],
    ];

    /**
     * Order the list. Uses columns or sub-queries (never select aliases), because the paginator
     * first reads only the ids of the page with this same ORDER BY. The id is the tie-breaker.
     */
    private function applySort(\Illuminate\Database\Eloquent\Builder $query, string $sort, string $dir): void
    {
        match ($sort) {
            'quote_no' => $query->orderBy('number_year', $dir)->orderBy('number_seq', $dir),
            'client' => $query->orderBy(Client::select('name')->whereColumn('clients.id', 'quotations.client_id'), $dir),
            'rental' => $query->orderBy('start_date', $dir)->orderBy('end_date', $dir),
            'beds' => $query->orderBy(\App\Models\QuotationItem::selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('quotation_id', 'quotations.id'), $dir),
            'total' => $query->orderBy('total', $dir),
            // Workflow order (Draft, Sent, Accepted, …), not alphabetical.
            'status' => $query->orderByRaw('CASE status '.collect(array_keys(Quotation::STATUSES))
                ->map(fn ($status, $i) => "WHEN '{$status}' THEN {$i}")->implode(' ').' ELSE 99 END '.$dir),
            default => $query->orderBy('created_at', $dir),
        };
        $query->orderBy('id', $dir);
    }

    public function index(Request $request): View
    {
        $statuses = array_values(array_intersect(
            (array) $request->input('status', []),
            [...array_keys(Quotation::STATUSES), 'expired'],
        ));
        [$from, $to, $dateLabel] = $this->dateRange($request);
        $dateField = $request->input('date_field') === 'rental' ? 'rental' : 'created';
        $sort = array_key_exists($request->input('sort'), self::SORTS) ? $request->input('sort') : 'created';
        $dir = $request->input('dir') === 'asc' ? 'asc' : ($request->input('dir') === 'desc' ? 'desc' : self::SORTS[$sort][1]);

        $quotations = Quotation::query()
            ->with('client')
            ->withSum('items as beds', 'quantity')
            ->search($request->string('search')->trim()->value())
            ->when($statuses, fn ($q) => $q->where(function ($q) use ($statuses) {
                $plain = array_diff($statuses, ['expired']);
                if ($plain) {
                    $q->whereIn('status', $plain);
                }
                if (in_array('expired', $statuses, true)) {
                    $q->orWhere(fn ($q) => $q->whereIn('status', ['draft', 'sent'])->where('valid_until', '<', today()->toDateString()));
                }
            }))
            ->when($from, fn ($q) => $dateField === 'rental'
                // bookings active at any point in the range
                // Plain comparisons (no DATE()) so the indexes are used.
                ? $q->where('start_date', '<', $to->copy()->addDay()->toDateString())->where('end_date', '>=', $from->toDateString())
                : $q->where('created_at', '>=', $from->copy()->startOfDay())->where('created_at', '<', $to->copy()->addDay()->startOfDay()))
            ->tap(fn ($q) => $this->applySort($q, $sort, $dir))
            ->fastPaginate();

        // Tab counts read the whole table, so they are cached; any change to a quotation clears them.
        $counts = collect(\Illuminate\Support\Facades\Cache::remember(Quotation::COUNTS_CACHE, now()->addMinutes(10), function () {
            $counts = Quotation::selectRaw('status, COUNT(*) as aggregate_count')->groupBy('status')->pluck('aggregate_count', 'status')->map(fn ($n) => (int) $n);
            $counts['expired'] = Quotation::whereIn('status', ['draft', 'sent'])->where('valid_until', '<', today()->toDateString())->count();

            return $counts->all();
        }));

        return view('quotations.index', compact('quotations', 'counts', 'statuses', 'from', 'to', 'dateLabel', 'dateField', 'sort', 'dir'));
    }

    /**
     * Date filter presets: today, yesterday, 7d, 30d, custom (from/to).
     *
     * @return array{0: ?\Illuminate\Support\Carbon, 1: ?\Illuminate\Support\Carbon, 2: string}
     */
    private function dateRange(Request $request): array
    {
        return match ($request->input('date')) {
            'today' => [today(), today(), 'Today'],
            'yesterday' => [today()->subDay(), today()->subDay(), 'Yesterday'],
            '7d' => [today()->subDays(6), today(), 'Last 7 days'],
            '30d' => [today()->subDays(29), today(), 'Last 30 days'],
            'custom' => (function () use ($request) {
                $from = rescue(fn () => \Illuminate\Support\Carbon::parse($request->input('from'))->startOfDay(), null, false);
                $to = rescue(fn () => \Illuminate\Support\Carbon::parse($request->input('to'))->startOfDay(), null, false);
                if (! $from && ! $to) {
                    return [null, null, 'All time'];
                }
                $from ??= $to;
                $to ??= $from;
                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from];
                }

                return [$from, $to, $from->format('M d, Y').' – '.$to->format('M d, Y')];
            })(),
            default => [null, null, 'All time'],
        };
    }

    public function create(Request $request): View
    {
        $quotation = new Quotation([
            'client_id' => $request->integer('client') ?: null,
            'start_date' => $start = $this->dateParam($request, 'start') ?? today()->addDay(),
            'end_date' => max($start, $this->dateParam($request, 'end') ?? $start->copy()->addDays(2)),
            'valid_until' => today()->addDays(7),
            'tax_rate' => config('app.tax_rate'),
            'discount' => 0,
        ]);

        return view('quotations.create', $this->formData($quotation));
    }

    public function store(Request $request): RedirectResponse
    {
        $quotation = $this->calculator->save(new Quotation, $this->validated($request), $request->user()->id);
        $this->history->log($quotation, 'created', 'Quotation created ('.money($quotation->total).')', $request->user()->id);

        return redirect()->route('quotations.show', $quotation)->with('success', "Quotation {$quotation->quote_no} created.");
    }

    public function show(Quotation $quotation): View
    {
        $quotation->load(['client.pricingTier', 'items.product', 'addons', 'creator', 'acceptor', 'parent', 'revisions', 'activities.user', 'attachments.uploader', 'payments.recorder',
            'movements' => fn ($q) => $q->with('items', 'warehouse', 'creator', 'attachments')]);
        $shortages = $quotation->isEditable() ? $this->availability->shortages($quotation) : collect();

        $tracking = null;
        if ($quotation->status === 'accepted' || $quotation->movements->isNotEmpty()) {
            $summary = $this->tracking->summary($quotation);
            $productIds = $summary->pluck('product_id');
            $tracking = [
                'summary' => $summary,
                'status' => $this->tracking->status($quotation, $summary),
                'warehouses' => \App\Models\Warehouse::active()->orderByDesc('is_default')->orderBy('name')
                    ->with(['stocks' => fn ($q) => $q->whereIn('product_id', $productIds)])->get(),
            ];
        }

        return view('quotations.show', compact('quotation', 'shortages', 'tracking'));
    }

    public function edit(Quotation $quotation): View|RedirectResponse
    {
        if (! $quotation->isEditable()) {
            return redirect()->route('quotations.show', $quotation)->with('error', 'Only draft or sent quotations can be edited.');
        }

        $quotation->load(['items', 'addons', 'parent']);

        return view('quotations.edit', $this->formData($quotation));
    }

    public function update(Request $request, Quotation $quotation): RedirectResponse
    {
        abort_unless($quotation->isEditable(), 403, 'This quotation can no longer be edited.');

        $before = $this->history->snapshot($quotation->load(['client', 'items', 'addons']));
        $this->calculator->save($quotation, $this->validated($request), $request->user()->id);
        $changes = $this->history->diff($before, $this->history->snapshot($quotation->fresh(['client', 'items', 'addons'])));

        if (! $changes) {
            return redirect()->route('quotations.show', $quotation)->with('success', 'No changes to save.');
        }

        $this->history->log($quotation, 'updated', count($changes).' '.str('change')->plural(count($changes)).' made', $request->user()->id, $changes);

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated. See the change history below.');
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        abort_if($quotation->status === 'accepted', 403, 'Cancel an accepted quotation instead of deleting it.');
        $quotation->delete();

        return redirect()->route('quotations.index')->with('success', "Quotation {$quotation->quote_no} deleted.");
    }

    /**
     * Move a quotation through its workflow: send, accept, reject, cancel, reopen (back to draft).
     */
    public function status(Request $request, Quotation $quotation): RedirectResponse
    {
        $action = $request->validate([
            'action' => ['required', Rule::in(['send', 'accept', 'reject', 'cancel', 'reopen', 'revise'])],
            'override_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $allowed = [
            'send' => ['draft'],
            'accept' => ['draft', 'sent'],
            'reject' => ['draft', 'sent'],
            'cancel' => ['draft', 'sent', 'accepted'],
            'reopen' => ['sent', 'rejected', 'cancelled'],
            'revise' => ['accepted'],
        ];

        if (! in_array($quotation->status, $allowed[$action['action']], true)) {
            return back()->with('error', 'That action is not possible for a '.$quotation->status.' quotation.');
        }

        if ($action['action'] === 'revise') {
            return $this->revise($request, $quotation);
        }

        if ($action['action'] === 'accept') {
            return $this->accept($request, $quotation);
        }

        if ($action['action'] === 'cancel' && (float) $quotation->amount_paid > 0) {
            return back()->with('error', 'This booking has '.money($quotation->amount_paid).' in payments. Remove the payments (or refund them) before cancelling.');
        }

        if ($action['action'] === 'cancel' && ($out = $this->tracking->status($quotation)['at_client']) > 0) {
            return back()->with('error', "{$out} ".str('bed')->plural($out)." are still at the client. Record the return before cancelling this booking.");
        }

        $from = $quotation->statusLabel();
        $quotation->forceFill(['status' => [
            'send' => 'sent', 'reject' => 'rejected', 'cancel' => 'cancelled', 'reopen' => 'draft',
        ][$action['action']]])->save();
        $this->history->log($quotation, 'status', "Status: {$from} → {$quotation->statusLabel()}", $request->user()->id);

        return back()->with('success', "Quotation {$quotation->quote_no} marked as {$quotation->status}.");
    }

    public function print(Quotation $quotation): View
    {
        $quotation->load(['client', 'items', 'addons']);

        return view('quotations.print', compact('quotation'));
    }

    /** JSON for the quotation form: availability of products for a date range. */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'products' => ['array'],
            'products.*' => ['integer'],
            'exclude' => ['nullable', 'array'],
            'exclude.*' => ['integer'],
        ]);

        return response()->json(
            $this->availability->check($data['products'] ?? [], $data['start'], $data['end'], $data['exclude'] ?? null)
        );
    }

    /** JSON for the quotation form: a client's addresses and final prices. */
    public function clientData(Client $client): JsonResponse
    {
        $client->load(['addresses', 'productPrices', 'pricingTier']);

        return response()->json([
            'tier' => $client->pricingTier?->is_active ? $client->pricingTier->name.' · '.$client->pricingTier->ruleLabel() : null,
            'addresses' => $client->addresses->map->only(['id', 'label', 'address', 'contact_person', 'phone', 'is_default'])->values(),
            'payment_terms' => $client->payment_terms,
            'term_days' => $client->term_days,
            'terms' => $client->terms,
            'prices' => Product::all()->mapWithKeys(fn ($p) => [$p->id => $client->priceBreakdown($p)]),
        ]);
    }

    /**
     * Accept & book. Requires the client's P.O. number + file and our Sales Order number + file.
     */
    private function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'po_files' => ['required', 'array', 'min:1', 'max:5'],
            'po_files.*' => QuotationAttachment::FILE_RULES,
            'so_number' => ['required', 'string', 'max:100'],
            'so_files' => ['required', 'array', 'min:1', 'max:5'],
            'so_files.*' => QuotationAttachment::FILE_RULES,
            'override_reason' => ['nullable', 'string', 'max:255'],
        ], [
            'po_number.required' => 'Enter the client\'s P.O. number.',
            'po_files.required' => 'Attach the P.O. (image or PDF).',
            'so_number.required' => 'Enter the Sales Order number.',
            'so_files.required' => 'Attach the Sales Order (image or PDF).',
            'po_files.*.mimes' => 'The P.O. file must be a PDF or an image (JPG, PNG, WebP).',
            'so_files.*.mimes' => 'The Sales Order file must be a PDF or an image (JPG, PNG, WebP).',
            'po_files.*.max' => 'Each P.O. file must be 10 MB or smaller.',
            'so_files.*.max' => 'Each Sales Order file must be 10 MB or smaller.',
        ]);
        $reason = $data['override_reason'] ?? null;

        return DB::transaction(function () use ($request, $quotation, $data, $reason) {
            // Lock products so two admins can't accept the same beds at the same time.
            Product::whereIn('id', $quotation->items()->pluck('product_id'))->lockForUpdate()->get();
            $quotation->load('items');

            $shortages = $this->availability->shortages($quotation);

            if ($shortages->isNotEmpty() && blank($reason)) {
                return back()
                    ->withInput($request->only(['po_number', 'so_number']))
                    ->with('shortages', $shortages->all())
                    ->with('open_accept', true)
                    ->with('error', 'Not enough beds for these dates. Enter an override reason to accept anyway (please re-attach the files).');
            }

            // Beds already delivered on the booking being revised must still fit in the revision.
            $parent = $quotation->parent?->status === 'accepted' ? $quotation->parent : null;
            if ($parent) {
                $booked = $quotation->items->groupBy('product_id')->map->sum('quantity');
                $tooMany = $this->tracking->summary($parent)
                    ->filter(fn ($row) => $row['at_client'] > ($booked[$row['product_id']] ?? 0));
                if ($tooMany->isNotEmpty()) {
                    $row = $tooMany->first();
                    return back()->with('error', "{$row['at_client']} {$row['product']} are already at the client on {$parent->quote_no}, "
                        .'but this revision books '.($booked[$row['product_id']] ?? 0).'. Record the return first, or raise the quantity.');
                }
            }

            $userId = $request->user()->id;
            foreach (['po', 'so'] as $type) {
                foreach ($request->file("{$type}_files") as $file) {
                    QuotationAttachment::store($quotation, $file, $type, $userId);
                }
            }

            // Credit term: a revision keeps the booking's term, otherwise the client's (default 30 days).
            $termDays = $quotation->parent?->term_days ?? $quotation->client->term_days ?? \App\Models\Client::DEFAULT_TERM_DAYS;

            $quotation->forceFill([
                'status' => 'accepted',
                'term_days' => $termDays,
                'due_date' => Quotation::dueDateFor($quotation->start_date, $termDays),
                'accepted_at' => now(),
                'accepted_by' => $userId,
                'override_reason' => $shortages->isNotEmpty() ? $reason : null,
                'po_number' => $data['po_number'],
                'so_number' => $data['so_number'],
            ])->save();

            // A revision replaces the accepted quotation it was made from.
            $replaced = $quotation->parent?->status === 'accepted' ? $quotation->parent : null;
            $replaced?->forceFill(['status' => 'superseded'])->save();

            // Deliveries and returns follow the booking to its revision.
            if ($replaced) {
                \App\Models\BedMovement::where('quotation_id', $replaced->id)->update(['quotation_id' => $quotation->id]);
                QuotationAttachment::where('quotation_id', $replaced->id)->whereNotNull('bed_movement_id')->update(['quotation_id' => $quotation->id]);
                // Payments follow too, so the client's balance stays right.
                \App\Models\Payment::where('quotation_id', $replaced->id)->update(['quotation_id' => $quotation->id]);
                $quotation->refreshAmountPaid();
                $replaced->refreshAmountPaid();
            }

            $this->history->log($quotation, 'status', "Accepted & booked · P.O. {$data['po_number']} · S.O. {$data['so_number']}"
                .($shortages->isNotEmpty() ? " · stock override: {$reason}" : '')
                .($replaced ? " (replaces {$replaced->quote_no})" : ''), $userId);
            if ($replaced) {
                $this->history->log($replaced, 'status', "Superseded by {$quotation->quote_no}", $userId);
            }

            return back()->with('success', "Quotation {$quotation->quote_no} accepted"
                .($shortages->isNotEmpty() ? ' with stock override' : '')
                .($replaced ? " and replaces {$replaced->quote_no}." : '.'));
        });
    }

    /** Change the payment due date of an accepted booking. */
    public function updateDueDate(Request $request, Quotation $quotation): RedirectResponse
    {
        abort_unless($quotation->status === 'accepted', 403, 'Only accepted bookings have a due date.');

        $data = $request->validate([
            'due_date' => ['required', 'date', 'after_or_equal:2000-01-01'],
        ]);

        $before = $quotation->due_date?->format('M d, Y') ?? '—';
        $quotation->forceFill(['due_date' => $data['due_date']])->save();
        $after = $quotation->due_date->format('M d, Y');

        if ($before !== $after) {
            $this->history->log($quotation, 'updated', 'Payment due date changed', $request->user()->id, [
                ['field' => 'Due date', 'before' => $before, 'after' => $after],
            ]);
        }

        return back()->with('success', "Payment due date set to {$after}.");
    }

    /** View (inline) or download an attachment. */
    public function attachment(Request $request, Quotation $quotation, QuotationAttachment $attachment)
    {
        abort_unless($attachment->quotation_id === $quotation->id, 404);
        $disk = Storage::disk(QuotationAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404, 'File not found.');

        return $request->boolean('download')
            ? $disk->download($attachment->path, $attachment->original_name)
            : $disk->response($attachment->path, $attachment->original_name, [
                'Content-Type' => $attachment->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
    }

    /** Add more documents to an accepted quotation, or correct the P.O./S.O. numbers. */
    public function updateDocuments(Request $request, Quotation $quotation): RedirectResponse
    {
        abort_unless($quotation->status === 'accepted', 403, 'Documents can be changed on accepted quotations only.');

        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'so_number' => ['required', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(QuotationAttachment::DOCUMENT_TYPES)],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => QuotationAttachment::FILE_RULES,
        ]);

        $userId = $request->user()->id;
        $changes = [];
        foreach (['po_number' => 'P.O. number', 'so_number' => 'S.O. number'] as $field => $label) {
            if ($quotation->{$field} !== $data[$field]) {
                $changes[] = ['field' => $label, 'before' => $quotation->{$field} ?? '—', 'after' => $data[$field]];
            }
        }

        foreach ($request->file('files', []) as $file) {
            $saved = QuotationAttachment::store($quotation, $file, $data['type'] ?? 'other', $userId);
            $changes[] = ['field' => $saved->typeLabel().' file', 'before' => 'Not included', 'after' => $saved->original_name];
        }

        if (! $changes) {
            return back()->with('success', 'No changes to save.');
        }

        $quotation->forceFill(['po_number' => $data['po_number'], 'so_number' => $data['so_number']])->save();
        $this->history->log($quotation, 'updated', 'Documents updated', $userId, $changes);

        return back()->with('success', 'Documents updated.');
    }

    public function destroyAttachment(Request $request, Quotation $quotation, QuotationAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->quotation_id === $quotation->id, 404);
        abort_unless($quotation->status === 'accepted', 403, 'Files on this quotation are kept as a record and cannot be removed.');

        // P.O. and S.O. files are required on accepted quotations: keep at least one of each.
        if ($quotation->status === 'accepted' && in_array($attachment->type, ['po', 'so'], true)
            && $quotation->attachments()->where('type', $attachment->type)->count() <= 1) {
            return back()->with('error', "This is the only {$attachment->typeLabel()} file. Upload a replacement first, then delete this one.");
        }

        $attachment->delete();
        $this->history->log($quotation, 'updated', 'Document removed', $request->user()->id, [
            ['field' => $attachment->typeLabel().' file', 'before' => $attachment->original_name, 'after' => 'Removed'],
        ]);

        return back()->with('success', 'File removed.');
    }

    /** A Y-m-d date from the query string (e.g. from the availability page), or null. */
    private function dateParam(Request $request, string $key): ?\Illuminate\Support\Carbon
    {
        $value = $request->query($key);

        return is_string($value) ? rescue(fn () => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $value)->startOfDay(), null, false) : null;
    }

    private function revise(Request $request, Quotation $quotation): RedirectResponse
    {
        if ($open = $quotation->openRevision()) {
            return redirect()->route('quotations.edit', $open)
                ->with('success', "Revision {$open->quote_no} is already in progress. Continue editing it here.");
        }

        $revision = DB::transaction(function () use ($quotation, $request) {
            $revision = $quotation->load(['items', 'addons'])->createRevision($request->user()->id);
            $this->history->log($quotation, 'revision', "Revision {$revision->quote_no} created", $request->user()->id);
            $this->history->log($revision, 'revision', "Created as revision of {$quotation->quote_no}", $request->user()->id);

            return $revision;
        });

        return redirect()->route('quotations.edit', $revision)->with('success',
            "Revision {$revision->quote_no} created. {$quotation->quote_no} stays booked until this revision is accepted.");
    }

    private function formData(Quotation $quotation): array
    {
        $clients = Client::where('is_active', true)
            ->when($quotation->client_id, fn ($q) => $q->orWhere('id', $quotation->client_id))
            ->orderBy('name')->get(['id', 'name']);

        return [
            'quotation' => $quotation,
            'clients' => $clients,
            'products' => Product::active()
                ->when($quotation->exists, fn ($q) => $q->orWhereIn('id', $quotation->items->pluck('product_id')))
                ->orderBy('name')->get(),
            'addonCatalog' => Addon::active()->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'client_address_id' => ['nullable', 'integer'],
            'delivery_address' => ['nullable', 'required_if_accepted:save_address', 'string', 'max:1000'],
            'save_address' => ['nullable', 'boolean'],
            'new_address_label' => ['nullable', 'string', 'max:100'],
            'new_address_contact' => ['nullable', 'string', 'max:255'],
            'new_address_phone' => ['nullable', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'valid_until' => ['nullable', 'date'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'terms' => ['nullable', 'string', 'max:5000'],

            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],

            'addons' => ['nullable', 'array', 'max:50'],
            'addons.*.addon_id' => ['nullable', 'integer', 'exists:addons,id'],
            'addons.*.name' => ['required', 'string', 'max:100'],
            'addons.*.charge_type' => ['required', Rule::in(array_keys(Addon::CHARGE_TYPES))],
            'addons.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'addons.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ], [
            'items.required' => 'Add at least one bed line.',
            'delivery_address.required_if_accepted' => 'Type the new address to save it to the client.',
            'items.*.product_id.distinct' => 'Each product can only appear once. Increase the quantity instead.',
            'end_date.after_or_equal' => 'End date must be the same as or after the start date.',
            'addons.*.name.required' => 'Each add-on needs a name.',
        ]);
    }
}
