<x-layouts.app :title="$quotation->quote_no" breadcrumb="Quotations">
    @php
        $action = fn ($name, $label, $class, $confirm = null) => [$name, $label, $class, $confirm];
        $actions = match ($quotation->status) {
            'draft' => [$action('send', 'Mark as Sent', 'btn-secondary'), $action('accept', 'Accept & Book', 'btn-primary'), $action('reject', 'Reject', 'btn-danger', 'Reject this quotation?')],
            'sent' => [$action('accept', 'Accept & Book', 'btn-primary'), $action('reject', 'Reject', 'btn-danger', 'Reject this quotation?'), $action('reopen', 'Back to Draft', 'btn-secondary')],
            'accepted' => [$action('revise', 'Revise', 'btn-primary'), $action('cancel', 'Cancel Booking', 'btn-danger', 'Cancel this booking? The beds become available again.')],
            'superseded' => [],
            default => [$action('reopen', 'Reopen as Draft', 'btn-secondary')],
        };
        $openRevision = $quotation->revisions->first(fn ($r) => in_array($r->status, ['draft', 'sent'], true));
        $replacedBy = $quotation->revisions->firstWhere('status', 'accepted');
        $shortList = collect(session('shortages', $shortages));
        $office = auth()->user()->can('office'); // warehouse users only view and record dispatches / returns
        if (! $office) {
            $actions = [];
        }
    @endphp

    <x-page-header :title="$quotation->quote_no" :subtitle="$quotation->client->name">
        <x-slot:actions>
            <x-badge :color="$quotation->statusColor()" class="text-sm">{{ $quotation->statusLabel() }}</x-badge>
            <a href="{{ route('quotations.print', $quotation) }}" target="_blank" class="btn-secondary">Print / PDF</a>
            @if ($quotation->isEditable() && $office)
                <a href="{{ route('quotations.edit', $quotation) }}" class="btn-secondary">Edit</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    {{-- Workflow actions --}}
    <div class="card mb-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="text-sm text-muted">
                @switch($quotation->status)
                    @case('draft') Draft: not yet sent to the client. Beds are <b>not</b> booked. @break
                    @case('sent') Waiting for the client's answer. Beds are <b>not</b> booked yet. @break
                    @case('accepted')
                        Accepted {{ $quotation->accepted_at?->format('M d, Y g:i A') }} by {{ $quotation->acceptor?->name ?? '—' }}.
                        <b class="text-ink">{{ number_format($quotation->totalBeds()) }} {{ $quotation->totalBeds() === 1 ? 'bed is' : 'beds are' }} booked</b> for these dates.
                        @break
                    @case('rejected') Rejected by the client. @break
                    @case('cancelled') Cancelled. Beds are not booked. @break
                    @case('superseded')
                        Replaced by revision
                        @if ($replacedBy)<a href="{{ route('quotations.show', $replacedBy) }}" class="font-medium text-brand-dark hover:underline">{{ $replacedBy->quote_no }}</a>@endif.
                        Its beds are no longer booked.
                        @break
                @endswitch
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($actions as [$name, $label, $class, $confirm])
                    @if ($name === 'accept')
                        <button type="button" data-toggle="#accept-panel" class="{{ $class }} py-2.5">{{ $label }}</button>
                        @continue
                    @endif
                    <form method="POST" action="{{ route('quotations.status', $quotation) }}" @if ($confirm) onsubmit="return confirm(@js($confirm))" @endif>
                        @csrf
                        <input type="hidden" name="action" value="{{ $name }}">
                        <button type="submit" class="{{ $class }} py-2.5">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>

        {{-- Revision links --}}
        @if ($quotation->parent)
            <p class="mt-4 flex flex-wrap items-center gap-1 rounded-xl bg-lavender/10 px-4 py-3 text-sm">
                <x-icon name="document" class="size-4 text-indigo dark:text-lavender" />
                Revision {{ $quotation->revision }} of
                <a href="{{ route('quotations.show', $quotation->parent) }}" class="font-medium text-brand-dark hover:underline">{{ $quotation->parent->quote_no }}</a>
                ({{ strtolower($quotation->parent->statusLabel()) }}).
                @if ($quotation->isEditable() && $quotation->parent->status === 'accepted')
                    Accepting this revision replaces it; until then the original booking stays.
                @endif
            </p>
        @endif
        @if ($quotation->status === 'accepted' && $openRevision)
            <p class="mt-4 rounded-xl bg-peach/15 px-4 py-3 text-sm">
                Revision <a href="{{ route('quotations.show', $openRevision) }}" class="font-medium text-brand-dark hover:underline">{{ $openRevision->quote_no }}</a>
                is in progress ({{ strtolower($openRevision->statusLabel()) }}). This booking stays active until it is accepted.
            </p>
        @endif

        @if ($quotation->override_reason)
            <p class="mt-4 rounded-xl bg-peach/15 px-4 py-3 text-sm text-amber-700 dark:text-peach">
                <b>Accepted with stock override:</b> {{ $quotation->override_reason }}
            </p>
        @endif

        {{-- Accept & Book: P.O. and Sales Order are required --}}
        @if ($quotation->isEditable() && $office)
            @php
                $acceptErrors = $errors->hasAny(['po_number', 'po_files', 'po_files.*', 'so_number', 'so_files', 'so_files.*', 'override_reason']);
                $openAccept = $acceptErrors || session('open_accept');
            @endphp
            <form id="accept-panel" method="POST" action="{{ route('quotations.status', $quotation) }}" enctype="multipart/form-data"
                  @class(['mt-5 rounded-2xl border border-brand/30 bg-brand/5 p-5', 'hidden' => ! $openAccept])>
                @csrf
                <input type="hidden" name="action" value="accept">

                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold">Accept &amp; Book</p>
                        <p class="text-xs text-muted">The client's Purchase Order and your Sales Order are required. Files: PDF or image (JPG, PNG, WebP), up to 10 MB each.</p>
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
                        <div class="rounded-xl border border-line bg-surface p-4">
                            <p class="mb-3 text-sm font-semibold">{{ $title }} <span class="text-coral">*</span></p>
                            <label class="mb-1.5 block text-xs font-medium text-muted">Number</label>
                            <input name="{{ $type }}_number" value="{{ old($type.'_number', $quotation->parent?->{$type.'_number'}) }}" required maxlength="100"
                                   placeholder="{{ $placeholder }}" @class(['input py-2.5', 'border-coral' => $errors->has($type.'_number')])>

                            <label class="mb-1.5 mt-3 block text-xs font-medium text-muted">Attachment</label>
                            <label @class(['flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-5 text-center text-sm transition hover:border-brand hover:bg-brand/5',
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

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($tracking)
                @include('quotations._tracking')
            @endif

            @if ($quotation->status === 'accepted' || $quotation->po_number || $quotation->so_number || $quotation->attachments->isNotEmpty())
                @include('quotations._documents')
            @endif

            @if ($office && ($quotation->status === 'accepted' || $quotation->payments->isNotEmpty()))
                @include('quotations._payments')
            @endif

            <div class="card">
                <h2 class="mb-4 font-semibold">Beds</h2>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Product</th><th class="text-right">Qty</th><th class="text-right">Price / day</th><th class="text-right">Days</th><th class="text-right">Line total</th></tr></thead>
                        <tbody>
                            @foreach ($quotation->items as $item)
                                <tr>
                                    <td>
                                        <p class="font-medium">{{ $item->product_name }}</p>
                                        <p class="text-[11px] uppercase tracking-wide text-muted">{{ ['special' => 'Special price', 'tier' => 'Tier price', 'base' => 'Base price', 'manual' => 'Manual price'][$item->price_source] ?? '' }}</p>
                                    </td>
                                    <td class="text-right">{{ number_format($item->quantity) }}</td>
                                    <td class="text-right">{{ money($item->unit_price) }}</td>
                                    <td class="text-right">{{ $quotation->days }}</td>
                                    <td class="text-right font-semibold">{{ money($item->line_total) }}</td>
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
                            <thead><tr><th>Add-on</th><th>Charged</th><th class="text-right">Qty</th><th class="text-right">Price</th><th class="text-right">Line total</th></tr></thead>
                            <tbody>
                                @foreach ($quotation->addons as $addon)
                                    <tr>
                                        <td class="font-medium">{{ $addon->name }}</td>
                                        <td class="text-muted">{{ $addon->charge_type === 'per_day' ? 'Per day × '.$quotation->days : 'Per booking' }}</td>
                                        <td class="text-right">{{ number_format($addon->quantity) }}</td>
                                        <td class="text-right">{{ money($addon->unit_price) }}</td>
                                        <td class="text-right font-semibold">{{ money($addon->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($quotation->payment_terms || $quotation->terms || $quotation->notes)
                <div class="card space-y-4">
                    @if ($quotation->payment_terms)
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
                    @if ($quotation->notes)
                        <div>
                            <h2 class="text-xs uppercase tracking-wide text-muted">Notes</h2>
                            <p class="mt-1 whitespace-pre-line text-sm text-muted">{{ $quotation->notes }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="card space-y-3 text-sm">
                <h2 class="font-semibold">Details</h2>
                <div class="flex justify-between gap-4"><span class="text-muted">Client</span>@can('office')<a href="{{ route('clients.show', $quotation->client) }}" class="text-right font-medium hover:text-brand-dark">{{ $quotation->client->name }}</a>@else<span class="text-right font-medium">{{ $quotation->client->name }}</span>@endcan</div>
                @if ($quotation->client->pricingTier)
                    <div class="flex justify-between gap-4"><span class="text-muted">Tier</span><x-tier-badge :tier="$quotation->client->pricingTier" /></div>
                @endif
                <div class="flex justify-between gap-4"><span class="text-muted">Dates</span><span class="text-right">{{ $quotation->start_date->format('M d, Y') }} – {{ $quotation->end_date->format('M d, Y') }}</span></div>
                <div class="flex justify-between gap-4"><span class="text-muted">Days</span><span>{{ $quotation->days }}</span></div>
                <div class="flex justify-between gap-4"><span class="text-muted">Valid until</span><span>{{ $quotation->valid_until?->format('M d, Y') ?? '—' }}</span></div>
                <div class="flex justify-between gap-4"><span class="text-muted">Created by</span><span>{{ $quotation->creator?->name ?? '—' }}</span></div>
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
                <div class="border-t border-line pt-3">
                    <p class="text-muted">Delivery address</p>
                    <p class="mt-1 whitespace-pre-line">{{ $quotation->delivery_address ?: '—' }}</p>
                    @if ($quotation->delivery_address)
                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($quotation->delivery_address) }}" target="_blank" rel="noopener"
                           class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-brand-dark hover:underline"><x-icon name="map-pin" class="size-4" /> View on map</a>
                    @endif
                </div>
            </div>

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
                @if ($quotation->status === 'accepted')
                    <div class="flex justify-between"><span class="text-muted">Paid</span><span>− {{ money($quotation->amount_paid) }}</span></div>
                    <div class="flex items-baseline justify-between border-t border-line pt-3">
                        <span class="font-semibold">Balance</span>
                        <span @class(['text-lg font-semibold', 'text-coral' => $quotation->isOverdue(), 'text-emerald-600 dark:text-emerald-300' => $quotation->balance() <= 0])>{{ money($quotation->balance()) }}</span>
                    </div>
                @endif
            </div>

            @unless ($quotation->status === 'accepted' || ! $office)
                <form method="POST" action="{{ route('quotations.destroy', $quotation) }}" onsubmit="return confirm(@js('Delete '.$quotation->quote_no.'?'))">
                    @csrf @method('DELETE')
                    <button type="submit" class="w-full text-center text-sm text-muted hover:text-coral">Delete quotation</button>
                </form>
            @endunless
        </div>
    </div>

    {{-- Change history --}}
    <div class="card mt-6">
        <h2 class="mb-1 font-semibold">Change History</h2>
        <p class="mb-5 text-xs text-muted">Every edit shows what it was before and after, who changed it and when.</p>

        @forelse ($quotation->activities as $activity)
            <div class="relative flex gap-4 pb-6 last:pb-0">
                {{-- timeline line --}}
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
                            <table class="w-full text-left text-sm">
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
</x-layouts.app>
