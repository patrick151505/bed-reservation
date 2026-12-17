<x-layouts.app :title="$product->name" breadcrumb="Products">
    <x-page-header :title="$product->name" :subtitle="$product->sku">
        <x-slot:actions>
            <x-badge :color="$product->is_active ? 'green' : 'gray'">{{ $product->is_active ? 'Active' : 'Inactive' }}</x-badge>
            <a href="{{ route('products.edit', $product) }}" class="btn-secondary">Edit</a>
            <a href="{{ route('products.index') }}" class="btn-secondary">Back</a>
        </x-slot:actions>
    </x-page-header>

    @php
        $atClientTotal = $atClients->sum('beds');
        $inWarehouses = $stocks->sum('quantity');
    @endphp
    <section class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-5 xl:grid-cols-5">
        @foreach ([
            ['Daily rate', money($product->base_price), 'bg-lavender', 'tag'],
            ['Total owned', number_format($product->total_quantity), 'bg-indigo', 'clipboard'],
            ['In maintenance', number_format($product->maintenance_quantity), 'bg-peach', 'warning'],
            ['Rentable', number_format($product->rentableQuantity()), 'bg-coral', 'bed'],
            ['Out at clients', number_format($atClientTotal), 'bg-brand', 'truck'],
        ] as [$label, $value, $bg, $icon])
            <div class="{{ $bg }} flex min-w-0 items-center gap-4 rounded-2xl p-3.5 text-white shadow-[var(--shadow-soft)] sm:p-5 {{ $loop->last && $loop->count % 2 ? 'max-sm:col-span-2' : '' }}">
                <div class="hidden size-12 shrink-0 place-items-center rounded-xl bg-white/20 sm:grid"><x-icon :name="$icon" class="size-6" /></div>
                <div class="min-w-0">
                    <p class="text-lg font-semibold leading-tight [overflow-wrap:anywhere] sm:text-2xl">{{ $value }}</p>
                    <p class="text-[10px] font-medium uppercase tracking-wide opacity-90 sm:text-xs">{{ $label }}</p>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Where the beds are --}}
    <section class="card mb-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Where are the beds?</h2>
                <p class="text-xs text-muted">{{ number_format($inWarehouses) }} in warehouses + {{ number_format($atClientTotal) }} out at clients = {{ number_format($inWarehouses + $atClientTotal) }} owned</p>
            </div>
            <a href="{{ route('locations.index', ['product' => $product->id]) }}" class="text-sm font-medium text-brand-dark hover:underline">All bed locations →</a>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div>
                <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted">Warehouses</p>
                <ul class="space-y-2">
                    @forelse ($stocks->where('quantity', '>', 0) as $stock)
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-panel px-4 py-3">
                            <span class="font-medium">{{ $stock->warehouse->name }}</span>
                            <span class="text-sm">
                                <b>{{ number_format($stock->goodQuantity()) }}</b> good
                                @if ($stock->maintenance_quantity)<span class="text-amber-600 dark:text-peach"> · {{ number_format($stock->maintenance_quantity) }} in repair</span>@endif
                            </span>
                        </li>
                    @empty
                        <li class="rounded-xl bg-panel px-4 py-3 text-sm text-muted">No beds in any warehouse.</li>
                    @endforelse
                </ul>
            </div>
            <div>
                <p class="mb-2 text-xs font-medium uppercase tracking-wide text-muted">At clients</p>
                <ul class="space-y-2">
                    @forelse ($atClients as ['quotation' => $q, 'beds' => $beds])
                        @php $overdue = $q->end_date->lt(today()); @endphp
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-panel px-4 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('quotations.show', $q) }}" class="font-medium hover:text-brand-dark">{{ $q->client->name }}</a>
                                <p class="truncate text-xs text-muted">{{ $q->quote_no }} · due back {{ $q->end_date->format('M j') }}</p>
                            </div>
                            <span class="flex shrink-0 items-center gap-2 text-sm">
                                @if ($overdue)<x-badge color="red">Overdue</x-badge>@endif
                                <b>{{ number_format($beds) }}</b>
                            </span>
                        </li>
                    @empty
                        <li class="rounded-xl bg-panel px-4 py-3 text-sm text-muted">None out right now.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Stock adjustment --}}
        <form method="POST" action="{{ route('products.stock', $product) }}" class="card space-y-5">
            @csrf
            <div>
                <h2 class="font-semibold">Stock Adjustment</h2>
                <p class="mt-1 text-xs text-muted">Every change is recorded in the history.</p>
            </div>

            <div>
                <label for="type" class="mb-1.5 block text-sm font-medium">Action</label>
                <select id="type" name="type" class="input" data-adjust-type>
                    @foreach (\App\Models\Product::ADJUSTMENT_TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="warehouse_id" class="mb-1.5 block text-sm font-medium" data-from-label>Warehouse</label>
                <select id="warehouse_id" name="warehouse_id" class="input">
                    @foreach ($warehouses as $w)
                        @php $st = $stocks->get($w->id); @endphp
                        <option value="{{ $w->id }}" @selected((int) old('warehouse_id') === $w->id)>
                            {{ $w->name }} ({{ number_format($st?->goodQuantity() ?? 0) }} good{{ $st?->maintenance_quantity ? ', '.$st->maintenance_quantity.' in repair' : '' }})
                        </option>
                    @endforeach
                </select>
                @error('warehouse_id')<p class="mt-1.5 text-xs text-coral">{{ $message }}</p>@enderror
            </div>

            <div data-transfer-only @class(['hidden' => old('type') !== 'transfer'])>
                <label for="to_warehouse_id" class="mb-1.5 block text-sm font-medium">Move to</label>
                <select id="to_warehouse_id" name="to_warehouse_id" class="input" @disabled(old('type') !== 'transfer')>
                    @foreach ($warehouses as $w)
                        <option value="{{ $w->id }}" @selected((int) old('to_warehouse_id') === $w->id)>{{ $w->name }}</option>
                    @endforeach
                </select>
                @error('to_warehouse_id')<p class="mt-1.5 text-xs text-coral">{{ $message }}</p>@enderror
            </div>

            <x-form.input name="quantity" label="Quantity" type="number" min="1" required />
            <x-form.input name="reason" label="Reason / note" placeholder="e.g. New delivery from supplier" />

            <button type="submit" class="btn-primary w-full">Apply</button>
        </form>

        {{-- History --}}
        <div class="card xl:col-span-2">
            <h2 class="mb-4 font-semibold">Stock History</h2>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Action</th>
                            <th>Change</th>
                            <th>Where</th>
                            <th class="text-right">Total after</th>
                            <th class="text-right">Maint. after</th>
                            <th>Reason</th>
                            <th>By</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $adj)
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $adj->created_at->format('M d, Y g:i A') }}</td>
                                <td>{{ $adj->label() }}</td>
                                <td>
                                    <x-badge :color="str_starts_with($adj->display(), '+') ? 'cyan' : 'red'">{{ $adj->display() }}</x-badge>
                                </td>
                                <td class="whitespace-nowrap text-sm">
                                    @if ($adj->toWarehouse){{ $adj->warehouse?->name }} → {{ $adj->toWarehouse->name }}
                                    @elseif ($adj->quotation)<a href="{{ route('quotations.show', $adj->quotation_id) }}" class="hover:text-brand-dark">{{ $adj->warehouse?->name ?? 'Client' }} · {{ $adj->quotation->quote_no }}</a>
                                    @else{{ $adj->warehouse?->name ?? '—' }}@endif
                                </td>
                                <td class="text-right">{{ number_format($adj->total_after) }}</td>
                                <td class="text-right">{{ number_format($adj->maintenance_after) }}</td>
                                <td class="text-muted">{{ $adj->reason ?: '—' }}</td>
                                <td class="text-muted">{{ $adj->user?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-10 text-center text-muted">No stock changes yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$history" label="changes" />
        </div>
    </div>

    @if ($product->description)
        <div class="card mt-6">
            <h2 class="mb-2 font-semibold">Description</h2>
            <p class="whitespace-pre-line text-sm text-muted">{{ $product->description }}</p>
        </div>
    @endif
</x-layouts.app>
