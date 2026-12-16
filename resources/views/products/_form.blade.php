@csrf

<div class="grid gap-5 md:grid-cols-2">
    <x-form.input name="sku" label="SKU / Code" :value="$product->sku" required maxlength="30" placeholder="e.g. BED-SGL"
                  hint="Short unique code. Saved in capital letters." />
    <x-form.input name="name" label="Product name" :value="$product->name" required placeholder="e.g. Single Bed" />

    <x-form.input name="base_price" label="Base price per day" type="number" step="0.01" min="0" :value="$product->base_price"
                  :prefix="config('app.currency_symbol')" required hint="Default daily rate. Clients can have their own special price." />
    <x-form.input name="buffer_days" label="Buffer days" type="number" min="0" max="30" :value="$product->buffer_days" required
                  hint="Days a bed stays unavailable after a rental (cleaning, delivery)." />

    @unless ($product->exists)
        <x-form.input name="initial_quantity" label="Starting stock" type="number" min="0" value="0"
                      hint="How many of these beds you own now. Later changes go through Stock Adjustment." />
        <div>
            <label for="initial_warehouse_id" class="mb-1.5 block text-sm font-medium">Kept in</label>
            <select id="initial_warehouse_id" name="initial_warehouse_id" class="input">
                @foreach ($warehouses ?? [] as $w)
                    <option value="{{ $w->id }}" @selected((int) old('initial_warehouse_id') === $w->id)>{{ $w->name }}</option>
                @endforeach
            </select>
            <p class="mt-1.5 text-xs text-muted">Warehouse that holds the starting stock.</p>
        </div>
    @endunless

    <div class="md:col-span-2">
        <x-form.textarea name="description" label="Description" :value="$product->description" />
    </div>

    <div class="md:col-span-2">
        <x-form.toggle name="is_active" label="Active" :checked="$product->is_active"
                       hint="Inactive products cannot be added to new quotations." />
    </div>
</div>
