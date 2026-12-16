<x-layouts.app title="Add-ons & Fees" breadcrumb="Add-ons">
    <x-page-header title="Add-ons & Fees" subtitle="Extra charges you can add to quotations (delivery, pickup, setup, linen…)">
        <x-slot:actions>
            <a href="{{ route('addons.create') }}" class="btn-primary">+ New Add-on</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr><th>Name</th><th>Charged</th><th class="text-right">Price</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($addons as $addon)
                        <tr>
                            <td>
                                <p class="font-medium">{{ $addon->name }}</p>
                                @if ($addon->description)<p class="text-xs text-muted">{{ $addon->description }}</p>@endif
                            </td>
                            <td><x-badge :color="$addon->charge_type === 'per_day' ? 'purple' : 'cyan'">{{ $addon->chargeLabel() }}</x-badge></td>
                            <td class="text-right font-semibold">{{ money($addon->price) }}</td>
                            <td><x-badge :color="$addon->is_active ? 'green' : 'gray'">{{ $addon->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="text-right"><a href="{{ route('addons.edit', $addon) }}" class="text-sm text-muted hover:text-brand-dark">Edit</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-muted">
                                No add-ons yet. <a href="{{ route('addons.create') }}" class="font-medium text-brand-dark">Create "Delivery Fee"</a> to get started.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$addons" label="add-ons" />
    </div>
</x-layouts.app>
