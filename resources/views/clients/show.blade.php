<x-layouts.app :title="$client->name" breadcrumb="Clients">
    <x-page-header :title="$client->name" :subtitle="$client->contact_person">
        <x-slot:actions>
            <x-tier-badge :tier="$client->pricingTier" />
            <x-badge :color="$client->is_active ? 'green' : 'gray'">{{ $client->is_active ? 'Active' : 'Inactive' }}</x-badge>
            <a href="{{ route('quotations.create', ['client' => $client->id]) }}" class="btn-primary">+ Quotation</a>
            <a href="{{ route('clients.edit', $client) }}" class="btn-secondary">Edit</a>
            <a href="{{ route('clients.index') }}" class="btn-secondary">Back</a>
        </x-slot:actions>
    </x-page-header>

    {{-- Balance --}}
    <div class="card mb-6">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold">Balance</h2>
                <p class="mt-0.5 text-xs text-muted">Accepted bookings minus payments received. Credit term: <b class="text-ink">{{ $client->termLabel() }}</b> after the rental start date.</p>
            </div>
            @if ($owing->isNotEmpty())
                <button type="button" data-toggle="#payment-panel" class="btn-primary py-2.5">+ Record Payment</button>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ([
                ['Remaining balance', money($balance->balance), (float) $balance->balance > 0 ? 'text-ink' : 'text-emerald-600 dark:text-emerald-300', $owing->count().' '.\Illuminate\Support\Str::plural('booking', $owing->count()).' open'],
                ['Overdue', money($balance->overdue), (float) $balance->overdue > 0 ? 'text-coral' : 'text-muted', (float) $balance->overdue > 0 ? 'Past the due date' : 'Nothing past due'],
                ['Total paid', money($balance->paid), 'text-ink', 'All payments received'],
                ['Total billed', money($balance->billed), 'text-ink', 'Accepted bookings'],
            ] as [$label, $value, $tone, $hint])
                <div class="min-w-0 rounded-2xl bg-panel px-3.5 py-3 sm:px-5 sm:py-4">
                    <p class="text-[11px] uppercase tracking-wide text-muted sm:text-xs">{{ $label }}</p>
                    <p class="mt-1 text-lg font-semibold [overflow-wrap:anywhere] sm:text-2xl {{ $tone }}">{{ $value }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        @if ($owing->isNotEmpty())
            <div class="mt-5">
                @include('payments._form', ['bookings' => $owing])
            </div>

            <h3 class="mb-2 mt-6 text-sm font-semibold">Open bookings</h3>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Booking</th><th>Rental dates</th><th>Due date</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($owing as $q)
                            @php [, $payLabel, $payColor] = $q->paymentStatus(); @endphp
                            <tr>
                                <td><a href="{{ route('quotations.show', $q) }}" class="font-mono text-sm hover:text-brand-dark">{{ $q->quote_no }}</a></td>
                                <td class="whitespace-nowrap">{{ $q->start_date->format('M d') }} – {{ $q->end_date->format('M d, Y') }}</td>
                                <td @class(['whitespace-nowrap', 'font-medium text-coral' => $q->isOverdue()])>
                                    {{ $q->due_date?->format('M d, Y') ?? '—' }}
                                    @if ($q->isOverdue())<span class="block text-xs">{{ (int) $q->due_date->diffInDays(today()) }} days late</span>@endif
                                </td>
                                <td class="whitespace-nowrap text-right">{{ money($q->total) }}</td>
                                <td class="whitespace-nowrap text-right text-muted">{{ money($q->amount_paid) }}</td>
                                <td class="whitespace-nowrap text-right font-semibold">{{ money($q->balance()) }}</td>
                                <td><x-badge :color="$payColor">{{ $payLabel }}</x-badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <h3 class="mb-2 mt-6 text-sm font-semibold">Payments received <span class="font-normal text-muted">({{ number_format($payments->total()) }})</span></h3>
        @include('payments._table', ['payments' => $payments, 'showBooking' => true])
        <x-pagination :paginator="$payments" label="payments" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Details --}}
        <div class="card space-y-4 text-sm">
            <h2 class="font-semibold">Details</h2>
            @foreach ([
                'Contact person' => $client->contact_person,
                'Phone' => $client->phone,
                'Email' => $client->email,
                'Notes' => $client->notes,
            ] as $label => $value)
                <div>
                    <p class="text-xs uppercase tracking-wide text-muted">{{ $label }}</p>
                    <p class="mt-0.5 whitespace-pre-line">{{ $value ?: '—' }}</p>
                </div>
            @endforeach
        </div>

        {{-- Pricing --}}
        <form method="POST" action="{{ route('clients.prices', $client) }}" class="card xl:col-span-2">
            @csrf @method('PUT')

            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="flex flex-wrap items-center gap-2 font-semibold">
                        Pricing per day
                        @if ($client->pricingTier)
                            <x-tier-badge :tier="$client->pricingTier" />
                            <span class="text-xs font-normal text-muted">{{ $client->pricingTier->ruleLabel() }}@unless ($client->pricingTier->is_active) · tier inactive @endunless</span>
                        @else
                            <a href="{{ route('clients.edit', $client) }}" class="text-xs font-normal text-brand-dark hover:underline">+ Tag a pricing tier</a>
                        @endif
                    </h2>
                    <p class="mt-1 text-xs text-muted">Special price overrides the tier for that product. Leave blank to use the tier / base price.</p>
                </div>
                <button type="submit" class="btn-primary py-2.5">Save Special Prices</button>
            </div>

            @error('prices.*')
                <p class="mb-3 text-xs text-coral">{{ $message }}</p>
            @enderror

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="text-right">Base</th>
                            <th class="text-right">Tier</th>
                            <th class="w-40">Special price</th>
                            <th class="text-right">Final</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            @php
                                $special = $client->productPrices->firstWhere('product_id', $product->id)?->price;
                                $calc = $client->priceBreakdown($product);
                            @endphp
                            <tr>
                                <td>
                                    <p class="font-medium">{{ $product->name }}</p>
                                    <p class="font-mono text-xs text-muted">{{ $product->sku }}@unless ($product->is_active) · inactive @endunless</p>
                                </td>
                                <td class="text-right text-muted">{{ money($product->base_price) }}</td>
                                <td @class(['text-right', 'text-muted line-through' => $calc['source'] === 'special', 'text-muted' => $calc['tier_price'] === null])>
                                    {{ $calc['tier_price'] !== null ? money($calc['tier_price']) : '—' }}
                                </td>
                                <td>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted">{{ config('app.currency_symbol') }}</span>
                                        <input type="number" step="0.01" min="0" name="prices[{{ $product->id }}]"
                                               value="{{ old('prices.'.$product->id, $special) }}" placeholder="—"
                                               class="w-full rounded-lg border border-line bg-surface py-2 pl-8 pr-3 text-sm outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
                                    </div>
                                </td>
                                <td class="text-right">
                                    <p class="font-semibold">{{ money($calc['price']) }}</p>
                                    <p class="text-[11px] uppercase tracking-wide {{ ['special' => 'text-indigo', 'tier' => 'text-brand-dark', 'base' => 'text-muted'][$calc['source']] }}">
                                        {{ ['special' => 'Special', 'tier' => 'Tier', 'base' => 'Base'][$calc['source']] }}
                                    </p>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-muted">
                                    No products yet. <a href="{{ route('products.create') }}" class="font-medium text-brand-dark">Add products first</a>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
    </div>

    {{-- Terms --}}
    <div class="card mt-6">
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="font-semibold">Terms</h2>
            <a href="{{ route('clients.edit', $client) }}" class="text-sm font-medium text-brand-dark hover:underline">Edit</a>
        </div>
        <div class="grid gap-6 md:grid-cols-3">
            <div class="space-y-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-muted">Credit term</p>
                    <p class="mt-1 font-medium">{{ $client->termLabel() }}</p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-muted">Payment terms</p>
                    <p class="mt-1 font-medium">{{ $client->payment_terms ?: '—' }}</p>
                </div>
            </div>
            <div class="md:col-span-2">
                <p class="text-xs uppercase tracking-wide text-muted">Terms &amp; conditions</p>
                <p class="mt-1 whitespace-pre-line text-sm text-muted">{{ $client->terms ?: 'None set. Quotations for this client start with empty terms.' }}</p>
            </div>
        </div>
    </div>

    {{-- Addresses --}}
    <div class="card mt-6">
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="font-semibold">Addresses / Locations <span class="ml-1 text-sm font-normal text-muted">({{ $client->addresses->count() }})</span></h2>
            <a href="{{ route('clients.edit', $client) }}" class="text-sm font-medium text-brand-dark hover:underline">Manage</a>
        </div>

        @if ($client->addresses->isEmpty())
            <p class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">No addresses yet.</p>
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($client->addresses as $address)
                    <div @class(['rounded-2xl border p-4', 'border-brand/40 bg-brand/5' => $address->is_default, 'border-line bg-panel/60' => ! $address->is_default])>
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <p class="font-medium">{{ $address->label }}</p>
                            @if ($address->is_default)<x-badge color="cyan">Default</x-badge>@endif
                        </div>
                        <p class="whitespace-pre-line text-sm text-muted">{{ $address->address }}</p>
                        @if ($address->contact_person || $address->phone)
                            <p class="mt-2 text-xs text-muted">
                                {{ $address->contact_person }}@if ($address->contact_person && $address->phone) · @endif{{ $address->phone }}
                            </p>
                        @endif
                        <a href="{{ $address->mapUrl() }}" target="_blank" rel="noopener"
                           class="mt-3 inline-flex items-center gap-1 text-xs font-medium text-brand-dark hover:underline">
                            <x-icon name="map-pin" class="size-4" /> View on map
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card mt-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">Quotations &amp; Bookings <span class="ml-1 text-sm font-normal text-muted">({{ $quotationCount }})</span></h2>
            <div class="flex items-center gap-3">
                @if ($quotationCount > $quotations->perPage())
                    <a href="{{ route('quotations.index', ['search' => $client->name]) }}" class="text-sm font-medium text-brand-dark hover:underline">View all</a>
                @endif
                <a href="{{ route('quotations.create', ['client' => $client->id]) }}" class="btn-primary py-2">+ Quotation</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Quote No</th><th>Rental dates</th><th class="text-right">Beds</th><th class="text-right">Total</th><th class="text-right">Balance</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($quotations as $q)
                        <tr>
                            <td class="font-mono text-sm">{{ $q->quote_no }}</td>
                            <td class="whitespace-nowrap">{{ $q->start_date->format('M d') }} – {{ $q->end_date->format('M d, Y') }}</td>
                            <td class="text-right">{{ number_format($q->beds ?? 0) }}</td>
                            <td class="text-right font-semibold">{{ money($q->total) }}</td>
                            <td class="whitespace-nowrap text-right">
                                @if ($pay = $q->paymentStatus())
                                    {{ $q->balance() > 0 ? money($q->balance()) : '' }}
                                    <x-badge :color="$pay[2]" class="ml-1">{{ $pay[1] }}</x-badge>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td><x-badge :color="$q->statusColor()">{{ $q->statusLabel() }}</x-badge></td>
                            <td class="text-right">
                                <a href="{{ route('quotations.show', $q) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-3 py-1.5 text-xs font-medium text-brand-dark transition hover:bg-brand hover:text-white dark:text-brand dark:hover:text-white">
                                    <x-icon name="eye" class="size-4" /> View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-muted">No quotations for this client yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$quotations" label="quotations" />
    </div>
</x-layouts.app>
