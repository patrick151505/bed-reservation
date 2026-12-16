@csrf

<div class="grid gap-5 md:grid-cols-2">
    <div class="md:col-span-2">
        <x-form.input name="name" label="Name" :value="$addon->name" required maxlength="100" placeholder="e.g. Delivery Fee" />
    </div>

    <div>
        <label for="charge_type" class="mb-1.5 block text-sm font-medium">Charged</label>
        <select id="charge_type" name="charge_type" class="input">
            @foreach (\App\Models\Addon::CHARGE_TYPES as $value => $label)
                <option value="{{ $value }}" @selected(old('charge_type', $addon->charge_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p class="mt-1.5 text-xs text-muted">Per day multiplies by the number of rental days.</p>
    </div>

    <x-form.input name="price" label="Default price" type="number" step="0.01" min="0" :value="$addon->price" required
                  :prefix="config('app.currency_symbol')" hint="Can be changed on each quotation." />

    <div class="md:col-span-2">
        <x-form.input name="description" label="Description" :value="$addon->description" />
    </div>

    <div class="md:col-span-2">
        <x-form.toggle name="is_active" label="Active" :checked="$addon->is_active" hint="Inactive add-ons are hidden from new quotations." />
    </div>
</div>
