@csrf

<div data-tier-form class="grid gap-6 xl:grid-cols-5">
    <div class="card space-y-5 xl:col-span-3">
        <div class="grid gap-5 md:grid-cols-2">
            <x-form.input name="name" label="Tier name" :value="$tier->name" required maxlength="50" placeholder="e.g. Silver" />

            @php
                $isCustom = old('color') ? old('color') === 'custom' : $tier->hasCustomColor();
                $selected = $isCustom ? 'custom' : old('color', $tier->color ?: 'gray');
                $customHex = old('custom_color', $tier->hasCustomColor() ? $tier->color : '#6a4fd8');
            @endphp
            <div data-color-picker>
                <p class="mb-1.5 text-sm font-medium">Tag color</p>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (\App\Models\PricingTier::COLORS as $value => $label)
                        <label class="cursor-pointer" title="{{ $label }}">
                            <input type="radio" name="color" value="{{ $value }}" class="peer sr-only" @checked($selected === $value)>
                            <span class="block size-8 rounded-full ring-2 ring-transparent ring-offset-2 ring-offset-surface transition peer-checked:ring-ink peer-focus-visible:ring-brand"
                                  style="background: {{ \App\Models\PricingTier::PRESET_HEX[$value] }}"></span>
                        </label>
                    @endforeach
                    <label class="flex cursor-pointer items-center gap-2 rounded-full border border-line py-1 pl-1 pr-3 text-xs transition has-[:checked]:border-ink" title="Custom colour">
                        <input type="radio" name="color" value="custom" class="sr-only" @checked($isCustom) data-custom-radio>
                        <input type="color" name="custom_color" value="{{ $customHex }}" data-custom-color
                               class="size-7 cursor-pointer rounded-full border-0 bg-transparent p-0 [&::-webkit-color-swatch]:rounded-full [&::-webkit-color-swatch]:border-0 [&::-webkit-color-swatch-wrapper]:p-0">
                        Custom
                    </label>
                </div>
                @error('custom_color')<p class="mt-1.5 text-xs text-coral">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-muted">Preview:
                    <span data-color-preview class="ml-1 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium">
                        <x-icon name="tag" class="size-3.5" /> <span data-color-preview-name>{{ $tier->name ?: 'Tier name' }}</span>
                    </span>
                </p>
            </div>
        </div>

        {{-- Rule --}}
        <div>
            <p class="mb-2 text-sm font-medium">Price rule <span class="text-coral">*</span></p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['discount' => ['Discount', 'Lower than base price'], 'markup' => ['Markup', 'Higher than base price']] as $value => [$title, $hint])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3.5 transition has-[:checked]:border-brand has-[:checked]:bg-brand/5">
                        <input type="radio" name="direction" value="{{ $value }}" class="mt-1 accent-brand" @checked(old('direction', $tier->direction) === $value)>
                        <span><span class="block text-sm font-medium">{{ $title }}</span><span class="text-xs text-muted">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="grid gap-5 md:grid-cols-2">
            <div>
                <label for="adjustment_type" class="mb-1.5 block text-sm font-medium">Type</label>
                <select id="adjustment_type" name="adjustment_type" class="input">
                    <option value="fixed" @selected(old('adjustment_type', $tier->adjustment_type) === 'fixed')>Fixed amount ({{ config('app.currency_symbol') }}) per day</option>
                    <option value="percent" @selected(old('adjustment_type', $tier->adjustment_type) === 'percent')>Percentage (%)</option>
                </select>
            </div>
            <x-form.input name="value" label="Amount" type="number" step="0.01" min="0" :value="$tier->value" required placeholder="e.g. 10" />
        </div>

        <x-form.input name="description" label="Description" :value="$tier->description" placeholder="e.g. For partner hotels with yearly contract" />

        <x-form.toggle name="is_active" label="Active" :checked="$tier->is_active"
                       hint="When inactive, tagged clients pay the base price (special prices still apply)." />
    </div>

    {{-- Live preview --}}
    <div class="card xl:col-span-2">
        <h2 class="font-semibold">Preview</h2>
        <p class="mt-0.5 text-xs text-muted">Daily price per product with this rule.</p>

        <div class="mt-4 max-h-[420px] overflow-y-auto">
            <table class="table">
                <thead><tr><th>Product</th><th class="text-right">Base</th><th class="text-right">Tier</th></tr></thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr data-preview-row data-base="{{ $product->base_price }}">
                            <td class="font-medium">{{ $product->name }}</td>
                            <td class="text-right text-muted">{{ money($product->base_price) }}</td>
                            <td class="text-right font-semibold" data-preview-price>—</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-8 text-center text-muted">No active products yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    (() => {
        const form = document.currentScript.previousElementSibling;
        const symbol = @js(config('app.currency_symbol'));
        const fmt = (n) => symbol + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        const update = () => {
            const type = form.querySelector('[name="adjustment_type"]').value;
            const markup = form.querySelector('[name="direction"]:checked')?.value === 'markup';
            const value = parseFloat(form.querySelector('[name="value"]').value) || 0;

            form.querySelectorAll('[data-preview-row]').forEach((row) => {
                const base = parseFloat(row.dataset.base);
                const change = type === 'percent' ? base * value / 100 : value;
                const price = Math.max(0, Math.round((markup ? base + change : base - change) * 100) / 100);
                const cell = row.querySelector('[data-preview-price]');
                cell.textContent = fmt(price);
                cell.className = 'text-right font-semibold ' + (price < base ? 'text-brand-dark' : price > base ? 'text-coral' : '');
            });
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    })();
</script>
