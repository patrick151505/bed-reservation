<x-layouts.app title="Warehouses" breadcrumb="Warehouses">
    <x-page-header title="Warehouses" subtitle="Where beds are kept when they're not with a client">
        <x-slot:actions>
            <a href="{{ route('locations.index') }}" class="btn-secondary">Bed Locations</a>
            <a href="{{ route('warehouses.create') }}" class="btn-primary">+ New Warehouse</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr><th>Code</th><th>Warehouse</th><th>Contact</th><th class="text-right">Beds here</th><th class="text-right">In maintenance</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($warehouses as $warehouse)
                        <tr>
                            <td class="font-mono text-sm">{{ $warehouse->code }}</td>
                            <td>
                                <p class="font-medium">{{ $warehouse->name }} @if ($warehouse->is_default)<x-badge color="cyan" class="ml-1">Default</x-badge>@endif</p>
                                @if ($warehouse->address)
                                    <a href="{{ $warehouse->mapUrl() }}" target="_blank" rel="noopener" class="flex items-center gap-1 text-xs text-muted hover:text-brand-dark">
                                        <x-icon name="map-pin" class="size-3.5" /> {{ Str::limit($warehouse->address, 60) }}
                                    </a>
                                @endif
                            </td>
                            <td class="text-sm">{{ $warehouse->contact_person ?: '—' }}@if ($warehouse->phone)<p class="text-xs text-muted">{{ $warehouse->phone }}</p>@endif</td>
                            <td class="text-right font-semibold">{{ number_format($warehouse->beds ?? 0) }}</td>
                            <td class="text-right">{{ number_format($warehouse->in_maintenance ?? 0) }}</td>
                            <td><x-badge :color="$warehouse->is_active ? 'green' : 'gray'">{{ $warehouse->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="text-right"><a href="{{ route('warehouses.edit', $warehouse) }}" class="text-sm text-muted hover:text-brand-dark">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12 text-center text-muted">No warehouses yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$warehouses" label="warehouses" />
    </div>
</x-layouts.app>
