@csrf

<div class="grid gap-5 md:grid-cols-2">
    <div class="md:col-span-2">
        <x-form.input name="name" label="Client / Hotel name" :value="$client->name" required placeholder="e.g. Grand Bay Hotel" />
    </div>
    <x-form.input name="contact_person" label="Contact person" :value="$client->contact_person" />
    <x-form.input name="phone" label="Phone" :value="$client->phone" />
    <x-form.input name="email" label="Email" type="email" :value="$client->email" />

    <div>
        <label for="pricing_tier_id" class="mb-1.5 block text-sm font-medium">Pricing tier</label>
        <select id="pricing_tier_id" name="pricing_tier_id" class="input">
            <option value="">— None (base price) —</option>
            @foreach ($tiers as $tier)
                <option value="{{ $tier->id }}" @selected((string) old('pricing_tier_id', $client->pricing_tier_id) === (string) $tier->id)>
                    {{ $tier->name }} · {{ $tier->ruleLabel() }}{{ $tier->is_active ? '' : ' (inactive)' }}
                </option>
            @endforeach
        </select>
        <p class="mt-1.5 text-xs text-muted">
            @if ($tiers->isEmpty())
                No tiers yet. <a href="{{ route('pricing-tiers.create') }}" class="font-medium text-brand-dark">Create one</a>.
            @else
                Applies to every product unless a special price is set below.
            @endif
        </p>
        @error('pricing_tier_id')<p class="mt-1 text-xs text-coral">{{ $message }}</p>@enderror
    </div>
    <div class="md:col-span-2">
        <x-form.textarea name="notes" label="Notes" :value="$client->notes" />
    </div>
    <div class="md:col-span-2">
        <x-form.toggle name="is_active" label="Active" :checked="$client->is_active"
                       hint="Inactive clients cannot be selected for new quotations." />
    </div>
</div>

<div class="mt-8 border-t border-line pt-6">
    <h2 class="font-semibold">Terms</h2>
    <p class="mt-0.5 text-xs text-muted">Copied into every new quotation for this client (can still be changed per quotation).</p>

    <div class="mt-4 grid gap-5">
        <div class="grid gap-5 md:grid-cols-[minmax(0,14rem)_1fr]">
            <x-form.input name="term_days" type="number" label="Credit term (days)" :value="$client->term_days ?? \App\Models\Client::DEFAULT_TERM_DAYS"
                          min="0" max="365" step="1" required
                          hint="Payment is due this many days after the rental start date. Default 30; 0 = due on the start date." />
        </div>
        <x-payment-terms-options />
        <x-form.input name="payment_terms" label="Payment terms" :value="$client->payment_terms" maxlength="255"
                      list="payment-terms-options" placeholder="Pick or type, e.g. 50% downpayment, balance on delivery" />
        <x-form.textarea name="terms" label="Terms & conditions" :value="$client->terms" rows="4"
                         placeholder="e.g. Client is liable for lost or damaged beds. Cancellation less than 3 days before delivery is charged 20%." />
    </div>
</div>

<div class="mt-8 border-t border-line pt-6">
    @include('clients._addresses')
</div>
