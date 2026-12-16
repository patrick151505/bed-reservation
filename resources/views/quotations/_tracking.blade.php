{{-- Where this booking's beds are: deliveries out of a warehouse, returns back in. --}}
@php
    $summary = $tracking['summary'];
    $state = $tracking['status'];
    $warehouses = $tracking['warehouses'];
    $canRecord = $quotation->status === 'accepted';
    $openPanel = in_array(old('type'), ['delivery', 'return'], true) ? old('type') : session('open_movement');
    $movementErrors = $openPanel && $errors->any();
    $latestId = $quotation->movements->max('id');
    $defaultWarehouse = $warehouses->firstWhere('is_default', true)?->id ?? $warehouses->first()?->id;
    $nowLocal = now()->format('Y-m-d\TH:i');
    $field = 'input py-2 text-sm';
    $hasReturns = $summary->contains(fn ($r) => $r['returned'] + $r['damaged'] + $r['lost'] > 0);
@endphp

<div class="card">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <h2 class="flex items-center gap-2 font-semibold"><x-icon name="truck" class="size-5 text-muted" /> Bed Tracking</h2>
            <x-badge :color="$state['color']">{{ $state['label'] }}</x-badge>
        </div>
        @if ($canRecord)
            <div class="flex flex-wrap gap-2">
                @if ($state['to_deliver'] > 0)
                    <button type="button" data-toggle="#delivery-panel" class="btn-primary px-4 py-2 text-sm">Record Dispatch</button>
                @endif
                @if ($state['at_client'] > 0)
                    <button type="button" data-toggle="#return-panel" class="btn-secondary px-4 py-2 text-sm">Record Return</button>
                @endif
            </div>
        @endif
    </div>

    {{-- Where they are now --}}
    @if ($state['at_client'] > 0)
        <div @class(['mb-4 flex flex-wrap items-center gap-3 rounded-xl px-4 py-3 text-sm',
                     'bg-coral/10 text-coral' => $state['key'] === 'overdue', 'bg-lavender/10' => $state['key'] !== 'overdue'])>
            <x-icon name="map-pin" class="size-5 shrink-0" />
            <span class="min-w-0 flex-1">
                <b>{{ number_format($state['at_client']) }} {{ Str::plural('bed', $state['at_client']) }}</b> at
                {{ $quotation->client->name }}{{ $quotation->delivery_address ? ' · '.$quotation->delivery_address : '' }}.
                @if ($state['key'] === 'overdue')
                    Due back {{ $quotation->end_date->format('M j') }} ({{ $quotation->end_date->diffForHumans(today(), ['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }} late). They keep blocking stock until returned.
                @else
                    Due back {{ $quotation->end_date->format('M j, Y') }}.
                @endif
            </span>
            @if ($quotation->delivery_address)
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($quotation->delivery_address) }}" target="_blank" rel="noopener"
                   class="text-xs font-medium underline">Map</a>
            @endif
        </div>
    @elseif ($state['key'] === 'awaiting')
        <p @class(['mb-4 rounded-xl px-4 py-3 text-sm', 'bg-coral/10 text-coral' => $state['late'], 'bg-panel text-muted' => ! $state['late']])>
            All beds are still in the warehouse.
            {{ $state['late'] ? 'Dispatch was due '.$quotation->start_date->format('M j').'.' : 'Dispatch is due '.$quotation->start_date->format('M j, Y').'.' }}
        </p>
    @endif

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Bed type</th><th class="text-right">Booked</th><th class="text-right">Dispatched</th>
                    <th class="text-right">At client</th>
                    @if ($hasReturns)<th class="text-right">Returned</th><th class="text-right">Damaged</th><th class="text-right">Lost</th>@endif
                    <th class="text-right">To dispatch</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary as $row)
                    <tr>
                        <td class="whitespace-nowrap font-medium">{{ $row['product'] }}</td>
                        <td class="text-right">{{ number_format($row['booked']) }}</td>
                        <td class="text-right">{{ number_format($row['delivered']) }}</td>
                        <td class="text-right font-semibold {{ $row['at_client'] ? 'text-indigo dark:text-lavender' : 'text-muted' }}">{{ number_format($row['at_client']) }}</td>
                        @if ($hasReturns)
                            <td class="text-right">{{ number_format($row['returned']) }}</td>
                            <td class="text-right {{ $row['damaged'] ? 'text-amber-600 dark:text-peach' : 'text-muted' }}">{{ number_format($row['damaged']) }}</td>
                            <td class="text-right {{ $row['lost'] ? 'text-coral' : 'text-muted' }}">{{ number_format($row['lost']) }}</td>
                        @endif
                        <td class="text-right {{ $row['to_deliver'] ? '' : 'text-muted' }}">{{ number_format($row['to_deliver']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($canRecord)
        @foreach (['delivery', 'return'] as $type)
            @php
                $isDelivery = $type === 'delivery';
                $rows = $summary->filter(fn ($r) => $isDelivery ? $r['to_deliver'] > 0 : $r['at_client'] > 0);
            @endphp
            @continue($rows->isEmpty())

            <form id="{{ $type }}-panel" method="POST" action="{{ route('quotations.movements.store', $quotation) }}" enctype="multipart/form-data"
                  @class(['mt-5 rounded-2xl border p-5', 'border-brand/30 bg-brand/5' => $isDelivery, 'border-lavender/30 bg-lavender/5' => ! $isDelivery, 'hidden' => $openPanel !== $type])>
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">

                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold">{{ $isDelivery ? 'Record Dispatch' : 'Record Return' }}</p>
                        <p class="text-xs text-muted">
                            {{ $isDelivery ? 'Beds leave the warehouse and are counted as at the client.' : 'Good beds go back into stock, damaged beds go to maintenance in that warehouse, lost beds are removed from stock.' }}
                        </p>
                    </div>
                    <button type="button" data-toggle="#{{ $type }}-panel" class="text-xl leading-none text-muted hover:text-ink" aria-label="Close">&times;</button>
                </div>

                @if ($movementErrors && $openPanel === $type)
                    <ul class="mb-4 list-inside list-disc rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                        @foreach (collect($errors->all())->unique() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                @endif

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-muted">{{ $isDelivery ? 'From warehouse' : 'Back to warehouse' }}</label>
                        <select name="warehouse_id" required class="{{ $field }}">
                            @foreach ($warehouses as $w)
                                @php $here = $w->stocks->keyBy('product_id'); @endphp
                                <option value="{{ $w->id }}" @selected((int) old('warehouse_id', $defaultWarehouse) === $w->id)>
                                    {{ $w->name }}@if ($isDelivery) ({{ $rows->map(fn ($r) => number_format($here->get($r['product_id'])?->goodQuantity() ?? 0).' '.$r['product'])->join(', ') }} ready)@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-muted">{{ $isDelivery ? 'Dispatched on' : 'Returned on' }}</label>
                        <input type="datetime-local" name="moved_at" value="{{ old('moved_at', $nowLocal) }}" max="{{ now()->addDay()->format('Y-m-d\TH:i') }}" class="{{ $field }}">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-muted">Handled by (driver / staff)</label>
                        <input name="handled_by" value="{{ old('handled_by') }}" maxlength="255" placeholder="e.g. Juan Cruz, truck ABC-1234" class="{{ $field }}">
                    </div>
                </div>

                <div class="mt-4 overflow-x-auto rounded-xl border border-line bg-surface">
                    <table class="w-full text-sm">
                        <thead class="text-xs text-muted">
                            <tr class="border-b border-line">
                                <th class="px-4 py-2 text-left font-medium">Bed type</th>
                                @if ($isDelivery)
                                    <th class="px-4 py-2 text-right font-medium">Left to dispatch</th>
                                    <th class="w-36 px-4 py-2 text-right font-medium">Dispatch now</th>
                                @else
                                    <th class="px-4 py-2 text-right font-medium">At client</th>
                                    <th class="w-28 px-2 py-2 text-right font-medium">Good</th>
                                    <th class="w-28 px-2 py-2 text-right font-medium">Damaged</th>
                                    <th class="w-28 px-2 py-2 text-right font-medium">Lost</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php $pid = $row['product_id']; @endphp
                                <tr class="border-b border-line last:border-0">
                                    <td class="px-4 py-2 font-medium">{{ $row['product'] }}</td>
                                    @if ($isDelivery)
                                        <td class="px-4 py-2 text-right text-muted">{{ number_format($row['to_deliver']) }}</td>
                                        <td class="px-4 py-2">
                                            <input type="number" name="items[{{ $pid }}][quantity]" min="0" max="{{ $row['to_deliver'] }}"
                                                   value="{{ old("items.$pid.quantity", $row['to_deliver']) }}" class="{{ $field }} text-right">
                                        </td>
                                    @else
                                        <td class="px-4 py-2 text-right text-muted">{{ number_format($row['at_client']) }}</td>
                                        @foreach (['good' => $row['at_client'], 'damaged' => 0, 'lost' => 0] as $kind => $default)
                                            <td class="px-2 py-2">
                                                <input type="number" name="items[{{ $pid }}][{{ $kind }}]" min="0" max="{{ $row['at_client'] }}"
                                                       value="{{ old("items.$pid.$kind", $default) }}" class="{{ $field }} text-right">
                                            </td>
                                        @endforeach
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @unless ($isDelivery)
                    <p class="mt-2 text-xs text-muted">Leave beds out of the count if they're still at the client (e.g. a partial return).</p>
                @endunless

                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-muted">Notes</label>
                        <textarea name="notes" rows="2" maxlength="1000" class="{{ $field }}" placeholder="{{ $isDelivery ? 'e.g. Received by front desk, Ms. Santos' : 'e.g. 2 beds with broken legs' }}">{{ old('notes') }}</textarea>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-muted">{{ $isDelivery ? 'Signed delivery receipt / photo' : 'Return receipt / photo' }} (optional)</label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border-2 border-dashed border-line bg-surface px-4 py-3 text-sm transition hover:border-brand">
                            <x-icon name="upload" class="size-5 text-muted" />
                            <span class="truncate text-muted" data-file-names>PDF or image · max 10 MB</span>
                            <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*" class="sr-only" data-file-input>
                        </label>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-3">
                    <button type="button" data-toggle="#{{ $type }}-panel" class="btn-secondary py-2.5">Cancel</button>
                    <button type="submit" class="btn-primary py-2.5">{{ $isDelivery ? 'Save Dispatch' : 'Save Return' }}</button>
                </div>
            </form>
        @endforeach
    @endif

    {{-- Trips --}}
    @if ($quotation->movements->isNotEmpty())
        <p class="mb-3 mt-6 text-xs font-medium uppercase tracking-wide text-muted">Dispatches &amp; returns</p>
        <ol class="space-y-3">
            @foreach ($quotation->movements->sortByDesc('moved_at') as $movement)
                <li class="rounded-xl border border-line p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <span @class(['grid size-9 shrink-0 place-items-center rounded-xl',
                                          'bg-brand/15 text-brand-dark' => $movement->isDelivery(), 'bg-lavender/15 text-indigo dark:text-lavender' => ! $movement->isDelivery()])>
                                <x-icon :name="$movement->isDelivery() ? 'truck' : 'arrow-right'" :class="$movement->isDelivery() ? 'size-5' : 'size-5 rotate-180'" />
                            </span>
                            <div>
                                <p class="font-medium">
                                    {{ $movement->isDelivery() ? 'Dispatched from' : 'Returned to' }} {{ $movement->warehouse->name }}
                                </p>
                                <p class="text-xs text-muted">
                                    {{ $movement->moved_at->format('D, M j, Y g:i A') }}
                                    @if ($movement->handled_by) · by <span class="text-ink">{{ $movement->handled_by }}</span>@endif
                                    · recorded by {{ $movement->creator?->name ?? '—' }}
                                </p>
                            </div>
                        </div>
                        @if ($canRecord && $movement->id === $latestId)
                            <form method="POST" action="{{ route('quotations.movements.destroy', [$quotation, $movement]) }}"
                                  onsubmit="return confirm('Undo this {{ strtolower($movement->label()) }}? Stock goes back to how it was before it.')">
                                @csrf @method('DELETE')
                                <button class="text-xs font-medium text-muted hover:text-coral">Undo</button>
                            </form>
                        @endif
                    </div>

                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                        @foreach ($movement->items as $item)
                            <span class="rounded-full bg-panel px-3 py-1">
                                <b>{{ $item->product_name }}</b> ×
                                @if ($movement->isDelivery())
                                    {{ number_format($item->quantity) }}
                                @else
                                    {{ number_format($item->quantity) }} good
                                    @if ($item->damaged)<span class="text-amber-600 dark:text-peach">· {{ $item->damaged }} damaged</span>@endif
                                    @if ($item->lost)<span class="text-coral">· {{ $item->lost }} lost</span>@endif
                                @endif
                            </span>
                        @endforeach
                    </div>

                    @if ($movement->notes)
                        <p class="mt-2 whitespace-pre-line text-sm text-muted">{{ $movement->notes }}</p>
                    @endif

                    @if ($movement->attachments->isNotEmpty())
                        <ul class="mt-3 grid gap-2 md:grid-cols-2">
                            @foreach ($movement->attachments as $file)
                                @include('quotations._attachment-row', ['file' => $file])
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
