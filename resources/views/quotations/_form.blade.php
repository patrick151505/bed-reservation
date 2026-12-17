@csrf

@php
    $initialItems = old('items', $quotation->exists
        ? $quotation->items->map(fn ($i) => [
            'product_id' => $i->product_id, 'quantity' => $i->quantity,
            'unit_price' => $i->unit_price, 'manual' => $i->price_source === 'manual',
        ])->values()->all()
        : []);

    $initialAddons = old('addons', $quotation->exists
        ? $quotation->addons->map->only(['addon_id', 'name', 'charge_type', 'quantity', 'unit_price'])->values()->all()
        : []);

    $config = [
        'currency' => config('app.currency_symbol'),
        'exclude' => $quotation->exists ? $quotation->availabilityExclusions() : [],
        'products' => $products->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku,
            'base_price' => (float) $p->base_price, 'rentable' => $p->rentableQuantity(),
        ])->values(),
        'catalog' => $addonCatalog->map(fn ($a) => [
            'id' => $a->id, 'name' => $a->name, 'charge_type' => $a->charge_type, 'price' => (float) $a->price,
        ])->values(),
        'items' => array_values($initialItems),
        'addons' => array_values($initialAddons),
        'addressId' => old('client_address_id', $quotation->client_address_id),
        'urls' => [
            'availability' => route('quotations.availability'),
            'clientData' => route('quotations.client-data', ['client' => '__ID__']),
        ],
    ];
@endphp

<script type="application/json" id="quote-config">@json($config)</script>

@if ($errors->any())
    <div class="mb-6 rounded-2xl border border-coral/20 bg-coral/10 px-5 py-4 text-sm text-coral">
        <p class="font-medium">Please fix the following:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach (collect($errors->all())->unique() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div data-quote-form class="grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        {{-- Client & dates --}}
        <div class="card">
            <h2 class="mb-5 font-semibold">Client &amp; Rental Dates</h2>

            <div class="grid gap-5 md:grid-cols-2">
                <div class="md:col-span-2">
                    <label for="client_id" class="mb-1.5 block text-sm font-medium">Client <span class="text-coral">*</span></label>
                    <select id="client_id" name="client_id" required data-client data-searchable
                            data-placeholder="Type to search clients…" class="input">
                        <option value="">Type to search clients…</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected((string) old('client_id', $quotation->client_id) === (string) $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                    <p data-client-tier class="mt-1.5 hidden text-xs text-brand-dark"></p>
                </div>

                {{-- Delivery location: the client's saved addresses as cards, plus "New address". --}}
                <div class="md:col-span-2">
                    <p class="mb-1.5 text-sm font-medium">Delivery location</p>
                    <p data-address-hint class="mb-2 text-xs text-muted">Select a client to see their saved addresses, or type a new one below.</p>
                    <div data-address-cards class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"></div>

                    <div data-new-address class="mt-3 space-y-3 rounded-xl border border-dashed border-line p-4">
                        <div>
                            <label for="delivery_address" class="mb-1.5 block text-sm font-medium">New delivery address</label>
                            <textarea id="delivery_address" name="delivery_address" rows="2" data-address-text
                                      placeholder="Street, building, barangay, city"
                                      class="input resize-y @error('delivery_address') border-coral @enderror">{{ old('delivery_address', $quotation->delivery_address) }}</textarea>
                            @error('delivery_address')<p class="mt-1.5 text-xs text-coral">{{ $message }}</p>@enderror
                        </div>

                        <label data-save-address-toggle class="flex cursor-pointer items-center gap-2 text-sm">
                            <input type="checkbox" name="save_address" value="1" data-save-address class="size-4 rounded border-line accent-brand" @checked(old('save_address'))>
                            Save this address to the client for future quotes
                        </label>

                        <div data-save-address-fields class="hidden">
                            <div class="grid gap-3 sm:grid-cols-3">
                                <x-form.input name="new_address_label" label="Label" placeholder="e.g. Annex Building" />
                                <x-form.input name="new_address_contact" label="Contact person" />
                                <x-form.input name="new_address_phone" label="Phone" />
                            </div>
                        </div>
                    </div>
                </div>

                <x-form.input name="start_date" label="Start date" type="date" :value="$quotation->start_date?->toDateString()" required data-start />
                <x-form.input name="end_date" label="End date" type="date" :value="$quotation->end_date?->toDateString()" required data-end />
            </div>

            <p class="mt-4 rounded-xl bg-panel px-4 py-3 text-sm">
                Rental period: <span data-days class="font-semibold">—</span>
                <span class="text-muted">(start and end dates both count)</span>
            </p>
        </div>

        {{-- Bed lines --}}
        <div class="card">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Beds</h2>
                    <p class="text-xs text-muted">Price per bed per day. Filled from the client's pricing; you can override it.</p>
                </div>
                <button type="button" data-add-item class="btn-secondary py-2.5">+ Add bed</button>
            </div>

            <div data-short-banner class="mb-4 hidden items-center gap-2 rounded-xl bg-coral/10 px-4 py-3 text-sm text-coral">
                <x-icon name="warning" /> Some lines need more beds than are available for these dates.
            </div>

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="min-w-52">Product</th>
                            <th class="w-28">Qty</th>
                            <th class="w-40">Price / day</th>
                            <th class="min-w-40">Availability</th>
                            <th class="text-right">Line total</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody data-items></tbody>
                </table>
            </div>
            <p data-items-empty class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">No beds yet. Click <b>+ Add bed</b>.</p>
        </div>

        {{-- Add-ons --}}
        <div class="card">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Add-ons &amp; Fees</h2>
                    <p class="text-xs text-muted">Delivery fee, pickup, setup, extras… Pick from the list or type a custom fee.</p>
                </div>
                <button type="button" data-add-addon class="btn-secondary py-2.5">+ Add fee</button>
            </div>

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="min-w-56">Add-on</th>
                            <th class="w-36">Charged</th>
                            <th class="w-24">Qty</th>
                            <th class="w-36">Price</th>
                            <th class="text-right">Line total</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody data-addons></tbody>
                </table>
            </div>
            <p data-addons-empty class="rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted">
                No add-ons.
                @if ($addonCatalog->isEmpty())
                    <a href="{{ route('addons.create') }}" class="font-medium text-brand-dark">Set up your fees list</a> or add a custom fee.
                @endif
            </p>
        </div>

        <div class="card space-y-5">
            <div>
                <h2 class="font-semibold">Terms &amp; Notes</h2>
                <p class="text-xs text-muted">Filled from the client's saved terms when available. You can always change them for this quotation only; the client's saved terms stay the same. All are printed.</p>
            </div>
            <x-payment-terms-options />
            <x-form.input name="payment_terms" label="Payment terms" :value="$quotation->payment_terms" maxlength="255"
                          list="payment-terms-options" placeholder="Pick or type, e.g. 50% downpayment, balance on delivery" data-payment-terms />
            <p data-terms-hint="payment_terms" class="-mt-3 text-xs text-muted"></p>
            <x-form.textarea name="terms" label="Terms & conditions" :value="$quotation->terms" rows="4" data-terms
                             placeholder="Type terms for this quotation…" />
            <p data-terms-hint="terms" class="-mt-3 text-xs text-muted"></p>
            <x-form.textarea name="notes" label="Notes" :value="$quotation->notes" rows="2" />
        </div>
    </div>

    {{-- Summary --}}
    <div>
        <div class="card space-y-4 xl:sticky xl:top-6">
            <h2 class="font-semibold">Summary</h2>

            <x-form.input name="valid_until" label="Valid until" type="date" :value="$quotation->valid_until?->toDateString()" />

            <dl class="space-y-2.5 border-t border-line pt-4 text-sm">
                <div class="flex justify-between"><dt class="text-muted">Beds</dt><dd data-sum-items>—</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Add-ons</dt><dd data-sum-addons>—</dd></div>
            </dl>

            <div class="grid grid-cols-2 gap-3">
                <x-form.input name="discount" label="Discount" type="number" step="0.01" min="0" :value="$quotation->discount" :prefix="config('app.currency_symbol')" data-discount />
                <x-form.input name="tax_rate" label="VAT %" type="number" step="0.01" min="0" max="100" :value="$quotation->tax_rate" data-tax />
            </div>

            <dl class="space-y-2.5 border-t border-line pt-4 text-sm">
                <div class="flex justify-between"><dt class="text-muted">Discount</dt><dd data-sum-discount>—</dd></div>
                <div class="flex justify-between"><dt class="text-muted">VAT</dt><dd data-sum-tax>—</dd></div>
                <div class="flex items-baseline justify-between border-t border-line pt-3">
                    <dt class="font-semibold">Total</dt>
                    <dd data-sum-total class="text-2xl font-semibold text-brand-dark">—</dd>
                </div>
            </dl>

            <div class="flex flex-col gap-2 pt-2">
                <button type="submit" class="btn-primary">{{ $quotation->exists ? 'Save Changes' : 'Save as Draft' }}</button>
                <a href="{{ $quotation->exists ? route('quotations.show', $quotation) : route('quotations.index') }}" class="btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</div>
