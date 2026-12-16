@php
    $field = fn ($name) => "addresses[{$key}][{$name}]";
    $error = fn ($name) => $errors->first("addresses.{$key}.{$name}");
@endphp

<div data-address-row class="rounded-2xl border border-line bg-panel/60 p-4">
    <input type="hidden" name="{{ $field('id') }}" value="{{ $row['id'] ?? '' }}">

    <div class="mb-3 flex items-center justify-between gap-3">
        <label class="flex cursor-pointer items-center gap-2 text-sm">
            <input type="radio" name="default_address" value="{{ $key }}" class="size-4 accent-brand" @checked($isDefault)>
            <span class="text-muted">Default location</span>
        </label>
        <button type="button" data-remove-address class="text-xs font-medium text-coral hover:underline">Remove</button>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <label class="mb-1.5 block text-xs font-medium text-muted">Label <span class="text-coral">*</span></label>
            <input name="{{ $field('label') }}" value="{{ $row['label'] ?? '' }}" maxlength="100"
                   placeholder="e.g. Main Hotel, Annex, Warehouse"
                   @class(['input py-2.5', 'border-coral' => $error('label')])>
            @if ($error('label'))<p class="mt-1 text-xs text-coral">{{ $error('label') }}</p>@endif
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="mb-1.5 block text-xs font-medium text-muted">Contact person</label>
                <input name="{{ $field('contact_person') }}" value="{{ $row['contact_person'] ?? '' }}" class="input py-2.5">
            </div>
            <div>
                <label class="mb-1.5 block text-xs font-medium text-muted">Phone</label>
                <input name="{{ $field('phone') }}" value="{{ $row['phone'] ?? '' }}" class="input py-2.5">
            </div>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1.5 block text-xs font-medium text-muted">Full address <span class="text-coral">*</span></label>
            <textarea name="{{ $field('address') }}" rows="2" placeholder="Street, barangay / district, city, province"
                      @class(['input resize-y py-2.5', 'border-coral' => $error('address')])>{{ $row['address'] ?? '' }}</textarea>
            @if ($error('address'))<p class="mt-1 text-xs text-coral">{{ $error('address') }}</p>@endif
        </div>
    </div>
</div>
