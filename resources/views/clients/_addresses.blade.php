@php
    // Rows to show: what the user just submitted (after a validation error), the saved addresses, or one blank row.
    $rows = old('addresses', $client->exists
        ? $client->addresses->map->only(['id', 'label', 'address', 'contact_person', 'phone'])->values()->all()
        : [['label' => 'Main', 'address' => '']]);

    $defaultKey = old('default_address',
        $client->exists ? $client->addresses->search(fn ($a) => $a->is_default) : 0);
@endphp

<div data-address-list>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-semibold">Addresses / Locations</h2>
            <p class="mt-0.5 text-xs text-muted">Delivery and pickup locations. The default is pre-selected on new reservations.</p>
        </div>
        <button type="button" data-add-address class="btn-secondary py-2.5">+ Add address</button>
    </div>

    <div data-address-rows class="space-y-4">
        @foreach ($rows as $key => $row)
            @include('clients._address-row', ['key' => $key, 'row' => $row, 'isDefault' => (string) $key === (string) $defaultKey])
        @endforeach
    </div>

    <p data-address-empty @class(['rounded-xl bg-panel px-4 py-6 text-center text-sm text-muted', 'hidden' => count($rows)])>
        No addresses yet. Click <span class="font-medium text-ink">+ Add address</span>.
    </p>

    <template data-address-template>
        @include('clients._address-row', ['key' => '__KEY__', 'row' => [], 'isDefault' => false])
    </template>
</div>
