<x-layouts.app title="New Warehouse" breadcrumb="Warehouses">
    <x-page-header title="New Warehouse" />

    <form method="POST" action="{{ route('warehouses.store') }}" class="card max-w-3xl">
        @include('warehouses._form')
        <div class="mt-8 flex gap-3">
            <button type="submit" class="btn-primary">Save Warehouse</button>
            <a href="{{ route('warehouses.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>
