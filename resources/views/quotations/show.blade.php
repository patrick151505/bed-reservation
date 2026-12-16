<x-layouts.app :title="$quotation->quote_no" breadcrumb="Quotations">
    @php
        $office = auth()->user()->can('office'); // warehouse users only view and record dispatches / returns
        $status = $quotation->status;
        $accepted = $status === 'accepted';
        $openRevision = $quotation->revisions->first(fn ($r) => in_array($r->status, ['draft', 'sent'], true));
        $replacedBy = $quotation->revisions->firstWhere('status', 'accepted');
        $shortList = collect(session('shortages', $shortages));
        $state = $tracking['status'] ?? null;
        $balance = $accepted ? $quotation->balance() : null;
        $beds = $quotation->totalBeds();
        $bedTypes = $quotation->items->count();

        // ---- Progress steps (Quote → Sent → Booked → Dispatched → Returned → Paid) ----
        $ended = in_array($status, ['rejected', 'cancelled', 'superseded'], true);
        $dispatchedAll = $state && $state['to_deliver'] === 0;
        $returned = $state && $state['key'] === 'returned';
        $paid = $accepted && $balance <= 0;
        $steps = [
            ['Quote made', true],
            ['Sent to client', in_array($status, ['sent', 'accepted'], true)],
            ['Booked', $accepted],
            ['Dispatched', $accepted && $dispatchedAll],
            ['Returned', $accepted && $returned],
        ];
        if ($office) {
            $steps[] = ['Paid', $paid];
        }
        $current = collect($steps)->search(fn ($s) => ! $s[1]); // first step not done yet (false = all done)

        // ---- Which tab opens first ----
        $paymentErrors = $errors->getBag('payment')->isNotEmpty() || session('open_payment');
        $movementOpen = in_array(old('type'), ['delivery', 'return'], true) || session('open_movement');
        $docErrors = $errors->hasAny(['po_number', 'so_number', 'type', 'files', 'files.*']) && ! $quotation->isEditable() && ! $movementOpen;
        $showDocs = $accepted || $quotation->po_number || $quotation->so_number || $quotation->attachments->isNotEmpty();
        $showPayments = $office && ($accepted || $quotation->payments->isNotEmpty());
        $defaultTab = match (true) {
            $movementOpen && $tracking !== null => 'delivery',
            $paymentErrors && $showPayments => 'payments',
            $docErrors && $showDocs => 'documents',
            $accepted && $tracking && ! $returned => 'delivery',
            $accepted && $returned && ! $paid && $showPayments => 'payments',
            default => 'quote',
        };
        $tabs = array_filter([
            'quote' => ['Quote', 'document', null],
            'delivery' => $tracking ? ['Delivery & Returns', 'truck', $state['label']] : null,
            'payments' => $showPayments ? ['Payments', 'cash', $quotation->paymentStatus()[1] ?? null] : null,
            'documents' => $showDocs ? ['Documents', 'paperclip', null] : null,
            'history' => ['History', 'clock', $quotation->activities->count() ?: null],
        ]);

        // ---- "More" menu: the less common actions ----
        $more = [];
        if ($office) {
            $more = match ($status) {
                'draft' => [['reject', 'Mark as rejected', 'Reject this quotation?']],
                'sent' => [['reopen', 'Back to draft', null], ['reject', 'Mark as rejected', 'Reject this quotation?']],
                'accepted' => [['revise', 'Revise (change beds, dates or prices)', null], ['cancel', 'Cancel Booking', 'Cancel this booking? The beds become available again.']],
                'rejected', 'cancelled' => [['reopen', 'Reopen as draft', null]],
                default => [],
            };
        }
        $canDelete = $office && ! $accepted;
        $dateRange = $quotation->start_date->format('M j').' – '.$quotation->end_date->format($quotation->start_date->year === $quotation->end_date->year ? 'M j, Y' : 'M j, Y');
    @endphp

    {{-- Header: number, client, status, main buttons --}}
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-mono text-xl font-semibold tracking-tight sm:text-2xl">{{ $quotation->quote_no }}</h1>
                <x-badge :color="$quotation->statusColor()" class="!text-sm">{{ $quotation->statusLabel() }}</x-badge>
            </div>
            <p class="mt-1 text-sm text-muted">
                @if ($office)
                    <a href="{{ route('clients.show', $quotation->client) }}" class="font-medium text-ink hover:text-brand-dark">{{ $quotation->client->name }}</a>
                @else
                    <span class="font-medium text-ink">{{ $quotation->client->name }}</span>
                @endif
                · {{ $dateRange }} · {{ number_format($beds) }} {{ Str::plural('bed', $beds) }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('quotations.print', $quotation) }}" target="_blank" class="btn-secondary !px-4 !py-2.5">
                <x-icon name="printer" class="size-4" /> Print / PDF
            </a>
            @if ($quotation->isEditable() && $office)
                <a href="{{ route('quotations.edit', $quotation) }}" class="btn-secondary !px-4 !py-2.5">
                    <x-icon name="pencil" class="size-4" /> Edit
                </a>
            @endif
            @if ($more || $canDelete)
                <details class="relative">
                    <summary class="btn-secondary cursor-pointer list-none !px-4 !py-2.5 [&::-webkit-details-marker]:hidden">
                        More
                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                    </summary>
                    <div class="absolute right-0 z-30 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl border border-line bg-surface p-2 shadow-[var(--shadow-soft)]">
                        @foreach ($more as [$action, $label, $confirm])
                            <form method="POST" action="{{ route('quotations.status', $quotation) }}" @if ($confirm) onsubmit="return confirm(@js($confirm))" @endif>
                                @csrf
                                <input type="hidden" name="action" value="{{ $action }}">
                                <button type="submit" @class(['w-full rounded-xl px-3 py-2 text-left text-sm transition hover:bg-panel',
                                                              'text-coral' => in_array($action, ['cancel', 'reject'], true)])>{{ $label }}</button>
                            </form>
                        @endforeach
                        @if ($canDelete)
                            <form method="POST" action="{{ route('quotations.destroy', $quotation) }}" onsubmit="return confirm(@js('Delete '.$quotation->quote_no.'? This cannot be undone.'))"
                                  @class(['border-t border-line pt-1 mt-1' => $more])>
                                @csrf @method('DELETE')
                                <button type="submit" class="w-full rounded-xl px-3 py-2 text-left text-sm text-coral transition hover:bg-coral/10">Delete quotation</button>
                            </form>
                        @endif
                    </div>
                </details>
            @endif
        </div>
    </div>

    {{-- Progress --}}
    @if ($ended)
        <div class="card mb-5 flex items-center gap-3 !py-4 text-sm">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-panel text-muted"><x-icon name="warning" class="size-5" /></span>
            <p class="text-muted">
                @switch($status)
                    @case('rejected') The client said no. Beds are not booked. @break
                    @case('cancelled') This booking was cancelled. Beds are not booked. @break
                    @case('superseded')
                        Replaced by revision
                        @if ($replacedBy)<a href="{{ route('quotations.show', $replacedBy) }}" class="font-medium text-brand-dark hover:underline">{{ $replacedBy->quote_no }}</a>@endif.
                        Its beds are no longer booked; open the revision to continue.
                        @break
                @endswitch
            </p>
        </div>
    @else
        <ol class="card mb-5 grid grid-cols-3 gap-y-4 !py-4 sm:flex sm:items-center sm:justify-between sm:gap-2">
            @foreach ($steps as $i => [$label, $done])
                @php $isCurrent = $i === $current; @endphp
                <li class="flex flex-col items-center gap-1.5 text-center sm:flex-1 sm:flex-row sm:gap-2 sm:text-left">
                    <span @class(['grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold',
                                  'bg-emerald-500 text-white' => $done,
                                  'bg-brand text-white ring-4 ring-brand/20' => $isCurrent,
                                  'bg-panel text-muted' => ! $done && ! $isCurrent])>
                        @if ($done)
                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span @class(['text-xs sm:text-sm', 'font-semibold text-ink' => $isCurrent, 'text-ink' => $done && ! $isCurrent, 'text-muted' => ! $done && ! $isCurrent])>{{ $label }}</span>
                    @if (! $loop->last)
                        <span @class(['hidden h-0.5 flex-1 rounded sm:block', 'bg-emerald-500' => $done, 'bg-line' => ! $done])></span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    {{-- Next step: the one thing to do now --}}
    @php
        $late = $state['late'] ?? false;
        $overdueReturn = ($state['key'] ?? null) === 'overdue';
        $next = match (true) {
            $ended => null,
            $status === 'draft' => ['brand', 'document', 'Send this quote to the client',
                'Print or save it as PDF and send it to '.$quotation->client->name.'. Then press Mark as Sent. Beds are not booked yet.'],
            $status === 'sent' => ['brand', 'clock', 'Waiting for the client\'s answer',
                'When '.$quotation->client->name.' agrees, get their Purchase Order (P.O.) and press Accept & Book. '
                .($quotation->valid_until ? 'This quote is valid until '.$quotation->valid_until->format('M j, Y').'.' : '')],
            $accepted && $state && $state['to_deliver'] > 0 => [$late ? 'red' : 'brand', 'truck',
                ($late ? 'Dispatch is late: ' : 'Next: dispatch ').number_format($state['to_deliver']).' '.Str::plural('bed', $state['to_deliver']),
                ($late ? 'They were due at the client on ' : 'Deliver to '.$quotation->client->name.' by ').$quotation->start_date->format('D, M j').'. Press Record Dispatch when the truck leaves.'],
            $accepted && $state && $state['at_client'] > 0 => [$overdueReturn ? 'red' : 'purple', 'arrow-right',
                ($overdueReturn ? 'Return is late: collect ' : 'Next: collect ').number_format($state['at_client']).' '.Str::plural('bed', $state['at_client']).' from the client',
                ($overdueReturn ? 'They were due back on ' : 'Due back on ').$quotation->end_date->format('D, M j').'. Press Record Return when they arrive at the warehouse; you can mark damaged or lost beds.'],
            $accepted && $office && $balance > 0 => [$quotation->isOverdue() ? 'red' : 'indigo', 'cash',
                'Next: collect payment of '.money($balance),
                'All beds are back. '.($quotation->due_date ? ($quotation->isOverdue() ? 'Payment was due ' : 'Payment is due ').$quotation->due_date->format('M j, Y').'.' : '')],
            $accepted => ['green', 'check', 'All done', $office ? 'Beds are back and the booking is fully paid.' : 'All beds are back in the warehouse.'],
            default => null,
        };
        $tone = [
            'brand' => 'border-line bg-surface shadow-[var(--shadow-soft)]', 'red' => 'border-coral/40 bg-coral/10', 'purple' => 'border-lavender/40 bg-lavender/10',
            'indigo' => 'border-indigo/25 bg-lavender/10', 'green' => 'border-emerald-300/50 bg-emerald-50 dark:bg-emerald-500/10',
        ];
        $iconTone = [
            'brand' => 'bg-brand text-white', 'red' => 'bg-coral text-white', 'purple' => 'bg-indigo text-white',
            'indigo' => 'bg-indigo text-white', 'green' => 'bg-emerald-500 text-white',
        ];
    @endphp

    @if ($next)
        <div class="mb-5 rounded-2xl border p-5 {{ $tone[$next[0]] }}">
            <div class="flex flex-wrap items-center gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl {{ $iconTone[$next[0]] }}">
                    @if ($next[1] === 'check')
                        <svg class="size-6" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    @else
                        <x-icon :name="$next[1]" :class="$next[1] === 'arrow-right' ? 'size-5 rotate-180' : 'size-5'" />
                    @endif
                </span>
                <div class="min-w-0 flex-1 basis-56">
                    <p @class(['font-semibold', 'text-coral' => $next[0] === 'red'])>{{ $next[2] }}</p>
                    <p class="mt-0.5 text-sm text-muted">{{ $next[3] }}</p>
                </div>
                <div class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:max-sm:flex-1 [&_button]:max-sm:w-full">
                    @if ($office && $status === 'draft')
                        <form method="POST" action="{{ route('quotations.status', $quotation) }}">
                            @csrf <input type="hidden" name="action" value="send">
                            <button type="submit" class="btn-primary py-2.5">Mark as Sent</button>
                        </form>
                        <button type="button" data-toggle="#accept-panel" class="btn-secondary py-2.5" title="The client already agreed">Accept &amp; Book</button>
                    @elseif ($office && $status === 'sent')
                        <button type="button" data-toggle="#accept-panel" class="btn-primary py-2.5">Accept &amp; Book</button>
                    @elseif ($accepted && $state && $state['to_deliver'] > 0)
                        <button type="button" data-show-tab="delivery" data-toggle="#delivery-panel" class="btn-primary py-2.5">
                            <x-icon name="truck" class="size-4" /> Record Dispatch
                        </button>
                    @elseif ($accepted && $state && $state['at_client'] > 0)
                        <button type="button" data-show-tab="delivery" data-toggle="#return-panel" class="btn-primary py-2.5">Record Return</button>
                    @elseif ($accepted && $office && $balance > 0)
                        <button type="button" data-show-tab="payments" data-toggle="#payment-panel" class="btn-primary py-2.5">+ Record Payment</button>
                    @endif
                </div>
            </div>

            {{-- Good to know while beds are out: the money side --}}
            @if ($office && $accepted && $balance > 0 && $state && ($state['to_deliver'] > 0 || $state['at_client'] > 0))
                <p class="mt-3 border-t border-line/70 pt-3 text-xs text-muted">
                    Payment: <b @class(['text-ink' => ! $quotation->isOverdue(), 'text-coral' => $quotation->isOverdue()])>{{ money($balance) }}</b> still to collect
                    @if ($quotation->due_date) · due {{ $quotation->due_date->format('M j, Y') }} @endif
                    · <button type="button" data-show-tab="payments" class="font-medium text-brand-dark hover:underline">Payments</button>
                </p>
            @endif

            {{-- Accept & Book: P.O. and Sales Order are required --}}
            @if ($quotation->isEditable() && $office)
                @php
                    $acceptErrors = $errors->hasAny(['po_number', 'po_files', 'po_files.*', 'so_number', 'so_files', 'so_files.*', 'override_reason']);
                    $openAccept = $acceptErrors || session('open_accept');
                @endphp
                <form id="accept-panel" method="POST" action="{{ route('quotations.status', $quotation) }}" enctype="multipart/form-data"
                      @class(['mt-5 rounded-2xl border border-line bg-surface p-5', 'hidden' => ! $openAccept])>
                    @csrf
                    <input type="hidden" name="action" value="accept">

                    <div class="mb-4 flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">Accept &amp; Book</p>
                            <p class="text-xs text-muted">This books {{ number_format($beds) }} {{ Str::plural('bed', $beds) }} for {{ $dateRange }}. The client's Purchase Order and your Sales Order are required. Files: PDF or image (JPG, PNG, WebP), up to 10 MB each.</p>
                        </div>
                        <button type="button" data-toggle="#accept-panel" class="text-xl leading-none text-muted hover:text-ink" aria-label="Close">&times;</button>
                    </div>

                    @if ($acceptErrors)
                        <ul class="mb-4 list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                            @foreach (collect($errors->all())->unique() as $message)<li>{{ $message }}</li>@endforeach
                        </ul>
                    @endif

                    <div class="grid gap-5 md:grid-cols-2">
                        @foreach (['po' => ['Purchase Order (P.O.)', 'Client\'s P.O. number'], 'so' => ['Sales Order (S.O.)', 'Your S.O. number']] as $type => [$title, $placeholder])
                            <div class="rounded-xl border border-line bg-panel p-4">
                                <p class="mb-3 text-sm font-semibold">{{ $title }} <span class="text-coral">*</span></p>
                                <label class="mb-1.5 block text-xs font-medium text-muted">Number</label>
                                <input name="{{ $type }}_number" value="{{ old($type.'_number', $quotation->parent?->{$type.'_number'}) }}" required maxlength="100"
                                       placeholder="{{ $placeholder }}" @class(['input bg-surface py-2.5', 'border-coral' => $errors->has($type.'_number')])>

                                <label class="mb-1.5 mt-3 block text-xs font-medium text-muted">Attachment</label>
                                <label @class(['flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed bg-surface px-4 py-5 text-center text-sm transition hover:border-brand hover:bg-brand/5',
                                               'border-coral' => $errors->has($type.'_files') || $errors->has($type.'_files.*'), 'border-line' => ! ($errors->has($type.'_files') || $errors->has($type.'_files.*'))])>
                                    <x-icon name="upload" class="size-6 text-muted" />
                                    <span class="font-medium text-brand-dark">Choose file(s)</span>
                                    <span class="text-xs text-muted" data-file-names>PDF or image · max 10 MB</span>
                                    <input type="file" name="{{ $type }}_files[]" multiple required accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                           class="sr-only" data-file-input>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    @if ($shortList->isNotEmpty())
                        <div class="mt-5 rounded-xl border border-coral/30 bg-coral/5 p-4">
                            <p class="flex items-center gap-2 font-semibold text-coral"><x-icon name="warning" /> Not enough beds for these dates</p>
                            <ul class="mt-2 space-y-1 text-sm">
                                @foreach ($shortList as $row)
                                    <li><b>{{ $row['product'] }}</b>: requested {{ number_format($row['requested']) }}, only {{ number_format($row['available']) }} free
                                        <span class="text-coral">(short by {{ number_format($row['short']) }})</span></li>
                                @endforeach
                            </ul>
                            <label class="mb-1.5 mt-3 block text-xs font-medium text-muted">Override reason (required to accept anyway)</label>
                            <input name="override_reason" required maxlength="255" value="{{ old('override_reason') }}"
                                   placeholder="e.g. Extra beds being returned early by Hotel X" class="input py-2.5">
                        </div>
                    @endif

                    <div class="mt-5 flex flex-wrap justify-end gap-3">
                        <button type="button" data-toggle="#accept-panel" class="btn-secondary py-2.5">Cancel</button>
                        <button type="submit" @class(['py-2.5', 'btn-danger' => $shortList->isNotEmpty(), 'btn-primary' => $shortList->isEmpty()])>
                            {{ $shortList->isNotEmpty() ? 'Accept with Override' : 'Accept & Book' }}
                        </button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    {{-- Things worth knowing about this quote --}}
    @if ($quotation->parent || ($accepted && $openRevision) || $quotation->override_reason || ($quotation->isEditable() && $shortList->isNotEmpty() && ! session('open_accept')))
        <div class="mb-5 space-y-2">
            @if ($quotation->isEditable() && $shortList->isNotEmpty() && ! $errors->any())
                <p class="flex flex-wrap items-center gap-2 rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                    <x-icon name="warning" class="size-4" />
                    Not enough beds for these dates: {{ $shortList->map(fn ($r) => $r['product'].' short by '.number_format($r['short']))->join(', ') }}.
                </p>
            @endif
            @if ($quotation->parent)
                <p class="flex flex-wrap items-center gap-1 rounded-xl bg-lavender/10 px-4 py-3 text-sm">
                    <x-icon name="document" class="size-4 text-indigo dark:text-lavender" />
                    Revision {{ $quotation->revision }} of
                    <a href="{{ route('quotations.show', $quotation->parent) }}" class="font-medium text-brand-dark hover:underline">{{ $quotation->parent->quote_no }}</a>
                    ({{ strtolower($quotation->parent->statusLabel()) }}).
                    @if ($quotation->isEditable() && $quotation->parent->status === 'accepted')
                        Accepting this revision replaces it; until then the original booking stays.
                    @endif
                </p>
            @endif
            @if ($accepted && $openRevision)
                <p class="rounded-xl bg-peach/15 px-4 py-3 text-sm">
                    Revision <a href="{{ route('quotations.show', $openRevision) }}" class="font-medium text-brand-dark hover:underline">{{ $openRevision->quote_no }}</a>
                    is in progress ({{ strtolower($openRevision->statusLabel()) }}). This booking stays active until it is accepted.
                </p>
            @endif
            @if ($quotation->override_reason)
                <p class="rounded-xl bg-peach/15 px-4 py-3 text-sm text-amber-700 dark:text-peach">
                    <b>Accepted with stock override:</b> {{ $quotation->override_reason }}
                </p>
            @endif
        </div>
    @endif

    {{-- Key facts at a glance --}}
    <div @class(['mb-6 grid grid-cols-2 gap-3 sm:gap-4', 'lg:grid-cols-5' => $office, 'lg:grid-cols-4' => ! $office])>
        <div class="card !p-4">
            <p class="text-xs uppercase tracking-wide text-muted">Rental dates</p>
            <p class="mt-1 font-semibold">{{ $dateRange }}</p>
            <p class="text-xs text-muted">{{ $quotation->days }} {{ Str::plural('day', $quotation->days) }} (both dates count)</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs uppercase tracking-wide text-muted">Beds</p>
            <p class="mt-1 font-semibold">{{ number_format($beds) }}</p>
            <p class="truncate text-xs text-muted">{{ $quotation->items->pluck('product_name')->join(', ') ?: '—' }}</p>
        </div>
        <div class="card col-span-2 !p-4 lg:col-span-1">
            <p class="text-xs uppercase tracking-wide text-muted">Deliver to</p>
            <p class="mt-1 line-clamp-2 text-sm font-medium" title="{{ $quotation->delivery_address }}">{{ $quotation->delivery_address ?: 'No address yet' }}</p>
            @if ($quotation->delivery_address)
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($quotation->delivery_address) }}" target="_blank" rel="noopener"
                   class="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-brand-dark hover:underline"><x-icon name="map-pin" class="size-3.5" /> Map</a>
            @endif
        </div>
        @if ($office)
            <div class="card !p-4">
                <p class="text-xs uppercase tracking-wide text-muted">Total</p>
                <p class="mt-1 text-lg font-semibold text-brand-dark">{{ money($quotation->total) }}</p>
                <p class="text-xs text-muted">{{ $quotation->client->pricingTier?->name ? $quotation->client->pricingTier->name.' pricing' : 'incl. add-ons & VAT' }}</p>
            </div>
            <div class="card !p-4">
                @if ($accepted)
                    <p class="text-xs uppercase tracking-wide text-muted">Balance</p>
                    <p @class(['mt-1 text-lg font-semibold', 'text-coral' => $quotation->isOverdue(), 'text-emerald-600 dark:text-emerald-300' => $balance <= 0])>{{ money($balance) }}</p>
                    <p class="text-xs text-muted">{{ $balance <= 0 ? 'Fully paid' : ($quotation->due_date ? 'Due '.$quotation->due_date->format('M j, Y') : 'Not paid yet') }}</p>
                @else
                    <p class="text-xs uppercase tracking-wide text-muted">Valid until</p>
                    <p @class(['mt-1 font-semibold', 'text-coral' => $quotation->valid_until?->isPast()])>{{ $quotation->valid_until?->format('M j, Y') ?? '—' }}</p>
                    <p class="text-xs text-muted">{{ $quotation->valid_until ? $quotation->valid_until->diffForHumans() : 'No expiry' }}</p>
                @endif
            </div>
        @else
            <div class="card !p-4">
                <p class="text-xs uppercase tracking-wide text-muted">Return by</p>
                <p class="mt-1 font-semibold">{{ $quotation->end_date->format('M j, Y') }}</p>
                <p class="text-xs text-muted">{{ $quotation->end_date->diffForHumans() }}</p>
            </div>
        @endif
    </div>

    {{-- Tabs --}}
    <div data-tabs data-default-tab="{{ $defaultTab }}">
        <nav class="scroll-tabs mb-5 gap-1 rounded-2xl bg-surface p-1.5 text-sm shadow-sm" role="tablist">
            @foreach ($tabs as $key => [$label, $icon, $badge])
                <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $key === $defaultTab ? 'true' : 'false' }}"
                        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 font-medium text-muted transition hover:text-ink aria-selected:bg-brand aria-selected:text-white aria-selected:shadow-sm">
                    <x-icon :name="$icon" class="size-4" /> {{ $label }}
                    @if ($badge !== null)
                        <span class="rounded-full bg-black/5 px-2 py-0.5 text-[11px] font-semibold [[aria-selected=true]_&]:bg-white/25">{{ $badge }}</span>
                    @endif
                </button>
            @endforeach
        </nav>

        {{-- Quote: what was offered --}}
        <section data-tab-panel="quote" @class(['hidden' => $defaultTab !== 'quote'])>
            <div class="grid gap-6 xl:grid-cols-3">
                <div class="space-y-6 xl:col-span-2">
                    <div class="card">
                        <h2 class="mb-4 font-semibold">Beds</h2>
                        <div class="overflow-x-auto">
                            <table class="table">
                                <thead><tr><th>Product</th><th class="text-right">Qty</th>@if ($office)<th class="text-right">Price / day</th>@endif<th class="text-right">Days</th>@if ($office)<th class="text-right">Line total</th>@endif</tr></thead>
                                <tbody>
                                    @foreach ($quotation->items as $item)
                                        <tr>
                                            <td>
                                                <p class="font-medium">{{ $item->product_name }}</p>
                                                @if ($office)
                                                    <p class="text-[11px] uppercase tracking-wide text-muted">{{ ['special' => 'Special price', 'tier' => 'Tier price', 'base' => 'Base price', 'manual' => 'Manual price'][$item->price_source] ?? '' }}</p>
                                                @endif
                                            </td>
                                            <td class="text-right">{{ number_format($item->quantity) }}</td>
                                            @if ($office)<td class="text-right">{{ money($item->unit_price) }}</td>@endif
                                            <td class="text-right">{{ $quotation->days }}</td>
                                            @if ($office)<td class="text-right font-semibold">{{ money($item->line_total) }}</td>@endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if ($quotation->addons->isNotEmpty())
                        <div class="card">
                            <h2 class="mb-4 font-semibold">Add-ons &amp; Fees</h2>
                            <div class="overflow-x-auto">
                                <table class="table">
                                    <thead><tr><th>Add-on</th><th>Charged</th><th class="text-right">Qty</th>@if ($office)<th class="text-right">Price</th><th class="text-right">Line total</th>@endif</tr></thead>
                                    <tbody>
                                        @foreach ($quotation->addons as $addon)
                                            <tr>
                                                <td class="font-medium">{{ $addon->name }}</td>
                                                <td class="text-muted">{{ $addon->charge_type === 'per_day' ? 'Per day × '.$quotation->days : 'Per booking' }}</td>
                                                <td class="text-right">{{ number_format($addon->quantity) }}</td>
                                                @if ($office)
                                                    <td class="text-right">{{ money($addon->unit_price) }}</td>
                                                    <td class="text-right font-semibold">{{ money($addon->line_total) }}</td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if ($quotation->payment_terms || $quotation->terms || $quotation->notes)
                        <div class="card space-y-4">
                            @if ($quotation->notes)
                                <div>
                                    <h2 class="text-xs uppercase tracking-wide text-muted">Notes</h2>
                                    <p class="mt-1 whitespace-pre-line text-sm">{{ $quotation->notes }}</p>
                                </div>
                            @endif
                            @if ($quotation->payment_terms && $office)
                                <div>
                                    <h2 class="text-xs uppercase tracking-wide text-muted">Payment terms</h2>
                                    <p class="mt-1 font-medium">{{ $quotation->payment_terms }}</p>
                                </div>
                            @endif
                            @if ($quotation->terms)
                                <div>
                                    <h2 class="text-xs uppercase tracking-wide text-muted">Terms &amp; conditions</h2>
                                    <p class="mt-1 whitespace-pre-line text-sm text-muted">{{ $quotation->terms }}</p>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="space-y-6">
                    @if ($office)
                        <div class="card space-y-2.5 text-sm">
                            <h2 class="mb-1 font-semibold">Totals</h2>
                            <div class="flex justify-between"><span class="text-muted">Beds</span><span>{{ money($quotation->items_total) }}</span></div>
                            <div class="flex justify-between"><span class="text-muted">Add-ons</span><span>{{ money($quotation->addons_total) }}</span></div>
                            @if ((float) $quotation->discount)
                                <div class="flex justify-between"><span class="text-muted">Discount</span><span>− {{ money($quotation->discount) }}</span></div>
                            @endif
                            @if ((float) $quotation->tax_rate)
                                <div class="flex justify-between"><span class="text-muted">VAT {{ rtrim(rtrim($quotation->tax_rate, '0'), '.') }}%</span><span>{{ money($quotation->tax_amount) }}</span></div>
                            @endif
                            <div class="flex items-baseline justify-between border-t border-line pt-3">
                                <span class="font-semibold">Total</span>
                                <span class="text-2xl font-semibold text-brand-dark">{{ money($quotation->total) }}</span>
                            </div>
                            @if ($accepted)
                                <div class="flex justify-between"><span class="text-muted">Paid</span><span>− {{ money($quotation->amount_paid) }}</span></div>
                                <div class="flex items-baseline justify-between border-t border-line pt-3">
                                    <span class="font-semibold">Balance</span>
                                    <span @class(['text-lg font-semibold', 'text-coral' => $quotation->isOverdue(), 'text-emerald-600 dark:text-emerald-300' => $balance <= 0])>{{ money($balance) }}</span>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="card space-y-3 text-sm">
                        <h2 class="font-semibold">Details</h2>
                        <div class="flex justify-between gap-4"><span class="text-muted">Client</span>@if ($office)<a href="{{ route('clients.show', $quotation->client) }}" class="text-right font-medium hover:text-brand-dark">{{ $quotation->client->name }}</a>@else<span class="text-right font-medium">{{ $quotation->client->name }}</span>@endif</div>
                        @if ($quotation->client->contact_person ?? null)
                            <div class="flex justify-between gap-4"><span class="text-muted">Contact</span><span class="text-right">{{ $quotation->client->contact_person }}@if ($quotation->client->phone ?? null)<span class="block text-xs text-muted">{{ $quotation->client->phone }}</span>@endif</span></div>
                        @endif
                        @if ($office && $quotation->client->pricingTier)
                            <div class="flex justify-between gap-4"><span class="text-muted">Tier</span><x-tier-badge :tier="$quotation->client->pricingTier" /></div>
                        @endif
                        <div class="flex justify-between gap-4"><span class="text-muted">Valid until</span><span>{{ $quotation->valid_until?->format('M d, Y') ?? '—' }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-muted">Created</span><span class="text-right">{{ $quotation->created_at->format('M d, Y') }}<span class="block text-xs text-muted">by {{ $quotation->creator?->name ?? '—' }}</span></span></div>
                        @if ($accepted)
                            <div class="flex justify-between gap-4"><span class="text-muted">Booked</span><span class="text-right">{{ $quotation->accepted_at?->format('M d, Y') }}<span class="block text-xs text-muted">by {{ $quotation->acceptor?->name ?? '—' }}</span></span></div>
                        @endif
                        @if ($quotation->parent || $quotation->revisions->isNotEmpty())
                            <div class="border-t border-line pt-3">
                                <p class="mb-2 text-muted">Revision history</p>
                                @foreach (collect([$quotation->parent])->filter()->concat($quotation->revisions->sortBy('revision')) as $rel)
                                    <a href="{{ route('quotations.show', $rel) }}" class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-panel">
                                        <span class="font-mono text-xs">{{ $rel->quote_no }}</span>
                                        <x-badge :color="$rel->statusColor()">{{ $rel->statusLabel() }}</x-badge>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        @if ($tracking)
            <section data-tab-panel="delivery" @class(['hidden' => $defaultTab !== 'delivery'])>
                @include('quotations._tracking')
            </section>
        @endif

        @if ($showPayments)
            <section data-tab-panel="payments" @class(['hidden' => $defaultTab !== 'payments'])>
                @include('quotations._payments')
            </section>
        @endif

        @if ($showDocs)
            <section data-tab-panel="documents" @class(['hidden' => $defaultTab !== 'documents'])>
                @include('quotations._documents')
            </section>
        @endif

        {{-- History --}}
        <section data-tab-panel="history" @class(['hidden' => $defaultTab !== 'history'])>
            <div class="card">
                <h2 class="mb-1 font-semibold">Change History</h2>
                <p class="mb-5 text-xs text-muted">Every edit shows what it was before and after, who changed it and when.</p>

                @forelse ($quotation->activities as $activity)
                    <div class="relative flex gap-4 pb-6 last:pb-0">
                        <div class="absolute bottom-0 left-[7px] top-5 w-px bg-line [div:last-child>&]:hidden"></div>
                        <span @class([
                            'relative mt-1.5 size-[15px] shrink-0 rounded-full border-4 border-surface ring-2',
                            'bg-brand ring-brand/40' => $activity->event === 'created',
                            'bg-lavender ring-lavender/40' => $activity->event === 'updated',
                            'bg-emerald-500 ring-emerald-500/30' => $activity->event === 'status',
                            'bg-peach ring-peach/40' => $activity->event === 'revision',
                            'bg-indigo ring-indigo/40' => $activity->event === 'payment',
                        ])></span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <p class="text-sm font-medium">{{ $activity->description }}</p>
                                <p class="text-xs text-muted">
                                    {{ $activity->user?->name ?? 'System' }} · {{ $activity->created_at->format('M d, Y g:i A') }}
                                    <span class="opacity-70">({{ $activity->created_at->diffForHumans() }})</span>
                                </p>
                            </div>

                            @if ($activity->changes)
                                <div class="mt-3 overflow-x-auto rounded-xl border border-line">
                                    <table class="table-scroll w-full text-left text-sm">
                                        <thead class="bg-panel text-xs uppercase tracking-wide text-muted">
                                            <tr>
                                                <th class="w-48 px-4 py-2 font-medium">Field</th>
                                                <th class="px-4 py-2 font-medium">Before</th>
                                                <th class="w-6"></th>
                                                <th class="px-4 py-2 font-medium">After</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($activity->changes as $change)
                                                <tr class="border-t border-line align-top">
                                                    <td class="px-4 py-2.5 font-medium">{{ $change['field'] }}</td>
                                                    <td @class(['whitespace-pre-line px-4 py-2.5', 'text-muted italic' => $change['before'] === 'Not included', 'text-coral line-through decoration-coral/50' => $change['before'] !== 'Not included'])>{{ $change['before'] }}</td>
                                                    <td class="py-2.5 text-muted">→</td>
                                                    <td @class(['whitespace-pre-line px-4 py-2.5 font-medium', 'text-muted italic' => $change['after'] === 'Removed', 'text-emerald-600 dark:text-emerald-400' => $change['after'] !== 'Removed'])>{{ $change['after'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">No history recorded yet.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.app>
